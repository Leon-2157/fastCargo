package server

import (
	"encoding/json"
	"net/http"

	"github.com/go-chi/chi/v5"

	"fastcargo/payg/internal/core"
	"fastcargo/payg/internal/manager"
)

type CheckoutHandler struct {
	mgr *manager.Manager
}

func NewCheckoutHandler(mgr *manager.Manager) *CheckoutHandler {
	return &CheckoutHandler{mgr: mgr}
}

func (h *CheckoutHandler) CreateCheckout(w http.ResponseWriter, r *http.Request) {
	var req core.CheckoutRequest
	if err := json.NewDecoder(r.Body).Decode(&req); err != nil {
		w.Header().Set("Content-Type", "application/json")
		w.WriteHeader(http.StatusBadRequest)
		_ = json.NewEncoder(w).Encode(map[string]any{
			"success": false,
			"error":   "Invalid request payload: " + err.Error(),
		})
		return
	}

	if req.Amount <= 0 {
		w.Header().Set("Content-Type", "application/json")
		w.WriteHeader(http.StatusBadRequest)
		_ = json.NewEncoder(w).Encode(map[string]any{
			"success": false,
			"error":   "Amount must be greater than zero",
		})
		return
	}

	resp, err := h.mgr.CreateCheckout(r.Context(), req)
	if err != nil {
		w.Header().Set("Content-Type", "application/json")
		w.WriteHeader(http.StatusInternalServerError)
		_ = json.NewEncoder(w).Encode(map[string]any{
			"success": false,
			"error":   err.Error(),
		})
		return
	}

	w.Header().Set("Content-Type", "application/json")
	w.WriteHeader(http.StatusOK)
	_ = json.NewEncoder(w).Encode(map[string]any{
		"success": true,
		"data":    resp,
	})
}

func (h *CheckoutHandler) GetTransactionStatus(w http.ResponseWriter, r *http.Request) {
	ref := chi.URLParam(r, "ref")
	if ref == "" {
		http.Error(w, `{"error":"missing reference"}`, http.StatusBadRequest)
		return
	}

	tx, ok := h.mgr.Store().GetTransaction(ref)
	if !ok {
		w.Header().Set("Content-Type", "application/json")
		w.WriteHeader(http.StatusNotFound)
		_ = json.NewEncoder(w).Encode(map[string]any{
			"success": false,
			"error":   "Transaction not found",
		})
		return
	}

	w.Header().Set("Content-Type", "application/json")
	_ = json.NewEncoder(w).Encode(map[string]any{
		"success": true,
		"data":    tx,
	})
}
