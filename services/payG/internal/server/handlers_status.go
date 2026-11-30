package server

import (
	"encoding/json"
	"net/http"
	"strconv"
	"strings"

	"fastcargo/payg/internal/directqris/qris"
	"fastcargo/payg/internal/manager"
)

type StatusHandler struct {
	mgr *manager.Manager
}

func NewStatusHandler(mgr *manager.Manager) *StatusHandler {
	return &StatusHandler{mgr: mgr}
}

func (h *StatusHandler) Health(w http.ResponseWriter, r *http.Request) {
	w.Header().Set("Content-Type", "application/json")
	w.WriteHeader(http.StatusOK)
	_ = json.NewEncoder(w).Encode(map[string]any{
		"status": "ok",
		"app":    "FastCargo PayG Station",
	})
}

func (h *StatusHandler) GetStatus(w http.ResponseWriter, r *http.Request) {
	status := h.mgr.GetSystemStatus()
	w.Header().Set("Content-Type", "application/json")
	w.WriteHeader(http.StatusOK)
	_ = json.NewEncoder(w).Encode(status)
}

func (h *StatusHandler) GetTransactions(w http.ResponseWriter, r *http.Request) {
	limit := 20
	if l := r.URL.Query().Get("limit"); l != "" {
		if parsed, err := strconv.Atoi(l); err == nil && parsed > 0 {
			limit = parsed
		}
	}

	txs := h.mgr.Store().ListRecentTransactions(limit)
	w.Header().Set("Content-Type", "application/json")
	w.WriteHeader(http.StatusOK)
	_ = json.NewEncoder(w).Encode(map[string]any{
		"success":      true,
		"transactions": txs,
	})
}

func (h *StatusHandler) UpdateConfig(w http.ResponseWriter, r *http.Request) {
	var body struct {
		ActiveMode        string  `json:"active_mode"`
		QrisStaticPayload *string `json:"qris_static_payload"`
		LegacyStaticQR    *string `json:"sgpay_static_qr"`
		SharedSecret      string  `json:"shared_secret"`
	}

	if err := json.NewDecoder(r.Body).Decode(&body); err != nil {
		http.Error(w, `{"error":"invalid JSON"}`, http.StatusBadRequest)
		return
	}

	staticPayload := body.QrisStaticPayload
	if staticPayload == nil {
		staticPayload = body.LegacyStaticQR
	}
	if h.mgr.EnvironmentManaged() && (staticPayload != nil || body.SharedSecret != "") {
		http.Error(w, `{"error":"configure merchant QR and shared secret through the environment"}`, http.StatusForbidden)
		return
	}
	if body.ActiveMode != "" {
		_ = h.mgr.Store().SetActiveMode(body.ActiveMode)
	}
	if staticPayload != nil {
		cleanQR := strings.TrimSpace(strings.ReplaceAll(strings.ReplaceAll(*staticPayload, "\r", ""), "\n", ""))
		_ = h.mgr.Store().SetQRISStaticPayload(cleanQR)
		h.mgr.DirectQRIS().SetStaticQR(cleanQR)
	}
	if body.SharedSecret != "" {
		_ = h.mgr.Store().SetSharedSecret(body.SharedSecret)
		h.mgr.Dispatcher().SetSharedSecret(body.SharedSecret)
	}

	w.Header().Set("Content-Type", "application/json")
	_ = json.NewEncoder(w).Encode(map[string]any{
		"success": true,
		"message": "Configuration updated successfully",
		"status":  h.mgr.GetSystemStatus(),
	})
}

func (h *StatusHandler) ConfigureStaticQR(w http.ResponseWriter, r *http.Request) {
	if h.mgr.EnvironmentManaged() {
		http.Error(w, `{"error":"configure merchant QR through the environment"}`, http.StatusForbidden)
		return
	}

	var body struct {
		QrisStaticPayload *string `json:"qris_static_payload"`
		StaticQR          *string `json:"static_qris"`
		LegacyStaticQR    *string `json:"sgpay_static_qr"`
	}

	if err := json.NewDecoder(r.Body).Decode(&body); err != nil {
		http.Error(w, `{"error":"invalid JSON"}`, http.StatusBadRequest)
		return
	}

	rawQR := ""
	switch {
	case body.QrisStaticPayload != nil:
		rawQR = *body.QrisStaticPayload
	case body.StaticQR != nil:
		rawQR = *body.StaticQR
	case body.LegacyStaticQR != nil:
		rawQR = *body.LegacyStaticQR
	}

	cleanQR := strings.TrimSpace(strings.ReplaceAll(strings.ReplaceAll(rawQR, "\r", ""), "\n", ""))

	if cleanQR != "" && !qris.IsValidQRISChecksum(cleanQR) {
		w.Header().Set("Content-Type", "application/json")
		w.WriteHeader(http.StatusBadRequest)
		_ = json.NewEncoder(w).Encode(map[string]any{
			"success": false,
			"error":   "Invalid QRIS checksum (CRC-16 tag 63 mismatch)",
		})
		return
	}

	h.mgr.DirectQRIS().SetStaticQR(cleanQR)
	_ = h.mgr.Store().SetQRISStaticPayload(cleanQR)

	w.Header().Set("Content-Type", "application/json")
	_ = json.NewEncoder(w).Encode(map[string]any{
		"success": true,
		"message": "Static QRIS stored and validated successfully",
		"status":  h.mgr.DirectQRIS().Status(),
	})
}
