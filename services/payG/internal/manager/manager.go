package manager

import (
	"context"
	"log"
	"sync"
	"time"

	"fastcargo/payg/internal/config"
	"fastcargo/payg/internal/core"
	"fastcargo/payg/internal/directqris"
	"fastcargo/payg/internal/directqris/qris"
	"fastcargo/payg/internal/store"
)

type Manager struct {
	mu         sync.RWMutex
	cfg        *config.Config
	store      *store.Store
	directqris *directqris.Engine
	dispatcher *WebhookDispatcher
	stopChan   chan struct{}
}

func NewManager(cfg *config.Config, s *store.Store) *Manager {
	staticQR := s.GetQRISStaticPayload()
	if staticQR == "" || cfg.EnvironmentManaged() {
		staticQR = cfg.QRISStaticPayload
	}
	dq := directqris.NewEngine(staticQR)
	for _, tx := range s.ListRecentTransactions(150) {
		if tx != nil && (tx.Engine == core.EngineDirectQRIS || tx.Engine == "sgpay") && tx.Status == core.StatusPending {
			dq.RestorePendingOrder(tx)
		}
	}

	sharedSecret := s.GetSharedSecret()
	if sharedSecret == "" || cfg.EnvironmentManaged() {
		sharedSecret = cfg.SharedSecret
	}
	disp := NewWebhookDispatcher(cfg.WebhookURL, sharedSecret)

	return &Manager{
		cfg:        cfg,
		store:      s,
		directqris: dq,
		dispatcher: disp,
		stopChan:   make(chan struct{}),
	}
}

func (m *Manager) EnvironmentManaged() bool {
	return m.cfg.EnvironmentManaged()
}

func (m *Manager) Store() *store.Store {
	return m.store
}

func (m *Manager) DirectQRIS() *directqris.Engine {
	return m.directqris
}

func (m *Manager) Dispatcher() *WebhookDispatcher {
	return m.dispatcher
}

// GetSystemStatus gathers engine statuses and metrics
func (m *Manager) GetSystemStatus() core.SystemStatus {
	m.mu.RLock()
	defer m.mu.RUnlock()

	activeMode := m.store.GetActiveMode()
	engines := map[string]core.EngineStatus{
		core.EngineDirectQRIS: m.directqris.Status(),
	}

	txs := m.store.ListRecentTransactions(150)
	pending := 0
	settled := 0
	for _, tx := range txs {
		if tx.Status == core.StatusPending {
			pending++
		} else if tx.Status == core.StatusSettlement {
			settled++
		}
	}

	return core.SystemStatus{
		App:           m.cfg.AppName,
		Version:       "2.0.0",
		ActiveMode:    activeMode,
		Engines:       engines,
		ActivePending: pending,
		TotalSettled:  settled,
	}
}

// CreateCheckout routes payment creation to the directqris engine
func (m *Manager) CreateCheckout(ctx context.Context, req core.CheckoutRequest) (*core.CheckoutResponse, error) {
	res, err := m.directqris.CreateCheckout(ctx, req)
	if err != nil {
		return nil, err
	}

	if res.QRString != "" && res.QRSvg == "" {
		res.QRSvg, _ = qris.GenerateQRSvg(res.QRString, 280)
	}

	now := time.Now()
	expiresAt, _ := time.Parse(time.RFC3339, res.ExpiresAt)
	tx := &core.Transaction{
		ID:             res.TransactionRef,
		TransactionRef: res.TransactionRef,
		InvoiceNumber:  res.InvoiceNumber,
		Engine:         res.Engine,
		Channel:        res.Channel,
		BaseAmount:     res.Amount,
		UniqueCode:     res.UniqueCode,
		PayableAmount:  res.PayableAmount,
		Currency:       res.Currency,
		QRString:       res.QRString,
		QRSvg:          res.QRSvg,
		PaymentURL:     res.PaymentURL,
		Status:         core.StatusPending,
		MerchantName:   res.MerchantName,
		CustomerName:   req.CustomerName,
		CustomerEmail:  req.CustomerEmail,
		CustomerPhone:  req.CustomerPhone,
		CreatedAt:      now,
		ExpiresAt:      expiresAt,
	}

	_ = m.store.RecordTransaction(tx)
	return res, nil
}

// SettleTransaction completes a transaction and dispatches signed webhook
func (m *Manager) SettleTransaction(ctx context.Context, ref string, rawDetails map[string]any) error {
	tx, ok := m.store.GetTransaction(ref)
	if !ok {
		return core.NewAppErrorf(core.CodeTransactionNotFound, "Transaction %s not found", ref)
	}

	if tx.Status == core.StatusSettlement {
		return nil
	}

	now := time.Now()
	if tx.Status == core.StatusExpired || (!tx.ExpiresAt.IsZero() && !now.Before(tx.ExpiresAt)) {
		if tx.RawDetails == nil {
			tx.RawDetails = make(map[string]any)
		}
		tx.RawDetails["reconciliation_required_at"] = now.UTC().Format(time.RFC3339)
		tx.Status = core.StatusExpired
		if err := m.store.RecordTransaction(tx); err != nil {
			return err
		}
		return core.NewAppErrorf(core.CodeInvalidRequest, "QRIS %s has expired. Manual reconciliation is required.", ref)
	}

	tx.Status = core.StatusSettlement
	tx.SettledAt = &now
	if rawDetails != nil {
		if tx.RawDetails == nil {
			tx.RawDetails = make(map[string]any)
		}
		for k, v := range rawDetails {
			tx.RawDetails[k] = v
		}
	}

	if tx.Engine == core.EngineDirectQRIS || tx.Engine == "sgpay" {
		m.directqris.ReleaseUniqueAmount(tx.PayableAmount)
	}

	_ = m.store.RecordTransaction(tx)

	// Send signed webhook callback to FastCargo
	payload := core.SettlementWebhookPayload{
		Event:          "payment.settled",
		TransactionRef: tx.TransactionRef,
		InvoiceNumber:  tx.InvoiceNumber,
		Engine:         tx.Engine,
		Channel:        tx.Channel,
		Amount:         tx.BaseAmount,
		UniqueCode:     tx.UniqueCode,
		PayableAmount:  tx.PayableAmount,
		Currency:       tx.Currency,
		Status:         core.StatusSettlement,
		SettledAt:      now.UTC().Format(time.RFC3339),
		RawDetails:     tx.RawDetails,
	}

	go func() {
		dispCtx, cancel := context.WithTimeout(context.Background(), 10*time.Second)
		defer cancel()
		if err := m.dispatcher.DispatchSettlement(dispCtx, payload); err != nil {
			log.Printf("[PayG] Failed to dispatch webhook for %s: %v", ref, err)
		} else {
			log.Printf("[PayG] Webhook successfully delivered for %s", ref)
		}
	}()

	return nil
}

// FailTransaction marks a transaction with a failure/expired status and dispatches signed webhook
func (m *Manager) FailTransaction(ctx context.Context, ref string, status string, rawDetails map[string]any) error {
	tx, ok := m.store.GetTransaction(ref)
	if !ok {
		return core.NewAppErrorf(core.CodeTransactionNotFound, "Transaction %s not found", ref)
	}

	if tx.Status == core.StatusSettlement {
		return core.NewAppErrorf(core.CodeInvalidRequest, "Cannot fail an already settled transaction %s", ref)
	}

	tx.Status = status
	if rawDetails != nil {
		if tx.RawDetails == nil {
			tx.RawDetails = make(map[string]any)
		}
		for k, v := range rawDetails {
			tx.RawDetails[k] = v
		}
	}

	if tx.Engine == core.EngineDirectQRIS || tx.Engine == "sgpay" {
		m.directqris.ReleaseUniqueAmount(tx.PayableAmount)
	}

	_ = m.store.RecordTransaction(tx)

	event := "payment.failed"
	if status == core.StatusExpired {
		event = "payment.expired"
	} else if status == "CANCELLED" {
		event = "payment.cancelled"
	}

	payload := core.SettlementWebhookPayload{
		Event:          event,
		TransactionRef: tx.TransactionRef,
		InvoiceNumber:  tx.InvoiceNumber,
		Engine:         tx.Engine,
		Channel:        tx.Channel,
		Amount:         tx.BaseAmount,
		UniqueCode:     tx.UniqueCode,
		PayableAmount:  tx.PayableAmount,
		Currency:       tx.Currency,
		Status:         status,
		RawDetails:     tx.RawDetails,
	}

	go func() {
		dispCtx, cancel := context.WithTimeout(context.Background(), 10*time.Second)
		defer cancel()
		if err := m.dispatcher.DispatchSettlement(dispCtx, payload); err != nil {
			log.Printf("[PayG] Failed to dispatch failure webhook for %s: %v", ref, err)
		} else {
			log.Printf("[PayG] Failure webhook successfully delivered for %s (%s)", ref, status)
		}
	}()

	return nil
}

// StartBackgroundPoller starts the mutation polling ticker
func (m *Manager) StartBackgroundPoller() {
	interval := time.Duration(m.cfg.PollIntervalSecond) * time.Second
	if interval < 5*time.Second {
		interval = 10 * time.Second
	}

	ticker := time.NewTicker(interval)
	go func() {
		for {
			select {
			case <-ticker.C:
				m.pollTick()
			case <-m.stopChan:
				ticker.Stop()
				return
			}
		}
	}()
}

func (m *Manager) pollTick() {
	_ = m.directqris.CleanExpiredOrders()
}

func (m *Manager) Stop() {
	close(m.stopChan)
}
