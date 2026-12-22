package directqris

import (
	"context"
	"crypto/rand"
	"fmt"
	"math"
	"strings"
	"sync"
	"time"

	"fastcargo/payg/internal/core"
	"fastcargo/payg/internal/directqris/qris"
)

type Engine struct {
	mu           sync.RWMutex
	staticQRIS   string
	activeOrders map[string]*core.Transaction // ref -> tx
}

func NewEngine(staticQR string) *Engine {
	return &Engine{
		staticQRIS:   staticQR,
		activeOrders: make(map[string]*core.Transaction),
	}
}

func (e *Engine) SetStaticQR(qr string) {
	e.mu.Lock()
	defer e.mu.Unlock()
	e.staticQRIS = strings.TrimSpace(strings.ReplaceAll(strings.ReplaceAll(qr, "\r", ""), "\n", ""))
}

func (e *Engine) GetStaticQR() string {
	e.mu.RLock()
	defer e.mu.RUnlock()
	return e.staticQRIS
}

func (e *Engine) Status() core.EngineStatus {
	e.mu.RLock()
	defer e.mu.RUnlock()

	_, connected := merchantQR(e.staticQRIS)
	details := "Offline (Awaiting Static QRIS Configuration)"
	if connected {
		details = "Static QRIS Injected Mode"
	}

	return core.EngineStatus{
		Engine:    core.EngineDirectQRIS,
		Active:    true,
		Connected: connected,
		Details:   details,
	}
}

func merchantQR(payload string) (qris.EmvTlvMap, bool) {
	tags, err := qris.ParseEmv(payload)
	if err != nil || !qris.IsValidQRISChecksum(payload) || tags["01"] != "11" || tags["53"] != "360" || tags["58"] != "ID" || tags["59"] == "" {
		return nil, false
	}
	for _, tag := range []string{"55", "56", "57"} {
		if _, present := tags[tag]; present {
			return nil, false
		}
	}
	for i := 26; i <= 50; i++ {
		account, err := qris.ParseEmv(tags[fmt.Sprint(i)])
		if err == nil && account["01"] != "" && (strings.Contains(strings.ToUpper(account["00"]), "GO-JEK") || strings.Contains(strings.ToUpper(account["00"]), "GOPAY")) {
			return tags, true
		}
	}
	return nil, false
}

// CreateCheckout generates an EMVCo dynamic QRIS for the exact invoice amount.
func (e *Engine) CreateCheckout(ctx context.Context, req core.CheckoutRequest) (*core.CheckoutResponse, error) {
	e.mu.Lock()
	defer e.mu.Unlock()

	if req.Amount < 1 || req.Amount > 9_999_999_999_999 || req.Amount != math.Trunc(req.Amount) ||
		(req.Currency != "" && req.Currency != "IDR") {
		return nil, core.NewAppError(core.CodeInvalidRequest, "QRIS requires a positive whole-rupiah invoice total")
	}
	payableAmount := int64(req.Amount)
	ref := fmt.Sprintf("QRIS-%s-%s", time.Now().Format("20060102150405"), rand.Text())
	merchant, ok := merchantQR(e.staticQRIS)
	if !ok {
		return nil, core.NewAppError(core.CodeQRISParseError, "GoPay merchant QRIS is unavailable")
	}
	merchantName := merchant[qris.TagMerchantName]
	qrPayload, err := qris.StaticToDynamicQRIS(e.staticQRIS, payableAmount)
	if err != nil {
		return nil, err
	}

	now := time.Now()
	expiresAt := now.Add(10 * time.Minute)
	if req.ExpiresAt != "" {
		requestedExpiry, err := time.Parse(time.RFC3339, req.ExpiresAt)
		if err != nil || !requestedExpiry.After(now) {
			return nil, core.NewAppErrorf(core.CodeInvalidRequest, "Invalid checkout expiration")
		}
		if requestedExpiry.Before(expiresAt) {
			expiresAt = requestedExpiry
		}
	}

	tx := &core.Transaction{
		ID:             ref,
		TransactionRef: ref,
		InvoiceNumber:  req.InvoiceNumber,
		Engine:         core.EngineDirectQRIS,
		Channel:        "QRIS_DYNAMIC",
		BaseAmount:     req.Amount,
		PayableAmount:  float64(payableAmount),
		Currency:       "IDR",
		QRString:       qrPayload,
		Status:         core.StatusPending,
		MerchantName:   merchantName,
		CustomerName:   req.CustomerName,
		CustomerEmail:  req.CustomerEmail,
		CustomerPhone:  req.CustomerPhone,
		CreatedAt:      now,
		ExpiresAt:      expiresAt,
	}

	e.activeOrders[ref] = tx

	instructions := []string{
		"Scan the dynamic QRIS with a supported e-wallet or banking app.",
		fmt.Sprintf("Pay the exact invoice total of Rp %s.", formatNumber(payableAmount)),
	}

	return &core.CheckoutResponse{
		TransactionRef: ref,
		InvoiceNumber:  req.InvoiceNumber,
		Engine:         core.EngineDirectQRIS,
		Channel:        "QRIS",
		Amount:         req.Amount,
		PayableAmount:  float64(payableAmount),
		Currency:       "IDR",
		QRString:       qrPayload,
		ExpiresAt:      expiresAt.Format(time.RFC3339),
		MerchantName:   merchantName,
		Instructions:   instructions,
		IsMock:         false,
	}, nil
}

func (e *Engine) RemoveActiveOrder(ref string) {
	e.mu.Lock()
	defer e.mu.Unlock()
	delete(e.activeOrders, ref)
}

// RestorePendingOrder restores a non-expired pending order after restart.
func (e *Engine) RestorePendingOrder(tx *core.Transaction) {
	if tx == nil || tx.Status != core.StatusPending || time.Now().After(tx.ExpiresAt) {
		return
	}
	e.mu.Lock()
	defer e.mu.Unlock()
	order := *tx
	e.activeOrders[tx.TransactionRef] = &order
}

// CleanExpiredOrders removes pending orders past their expiration.
func (e *Engine) CleanExpiredOrders() []string {
	e.mu.Lock()
	defer e.mu.Unlock()

	now := time.Now()
	var expiredRefs []string
	for ref, tx := range e.activeOrders {
		if tx.Status == core.StatusPending && now.After(tx.ExpiresAt) {
			tx.Status = core.StatusExpired

			delete(e.activeOrders, ref)
			expiredRefs = append(expiredRefs, ref)
		}
	}
	return expiredRefs
}

func formatNumber(n int64) string {
	in := fmt.Sprintf("%d", n)
	out := ""
	for i, c := range in {
		if i > 0 && (len(in)-i)%3 == 0 {
			out += "."
		}
		out += string(c)
	}
	return out
}
