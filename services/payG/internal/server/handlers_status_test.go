package server

import (
	"bytes"
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"testing"

	"fastcargo/payg/internal/config"
	"fastcargo/payg/internal/directqris/qris"
	"fastcargo/payg/internal/manager"
	"fastcargo/payg/internal/store"
)

func buildTestStaticQR(t *testing.T) string {
	t.Helper()
	payload, err := qris.BuildEmv(qris.EmvTlvMap{
		qris.TagPayloadFormat:     "01",
		qris.TagPointOfInitiation: qris.POIStatic,
		qris.TagMerchantAccount26: "0014COM.GO-JEK.WWW01159360091400001230208G1234567",
		qris.TagMerchantCategory:  "5411",
		qris.TagCurrencyCode:      "360",
		qris.TagCountryCode:       "ID",
		qris.TagMerchantName:      "FASTCARGO TEST",
		qris.TagMerchantCity:      "JAKARTA",
	})
	if err != nil {
		t.Fatalf("BuildEmv failed: %v", err)
	}
	return payload
}

func TestUpdateConfigSupportsPrimaryAndLegacyPayloadKeys(t *testing.T) {
	st, err := store.NewStore(t.TempDir())
	if err != nil {
		t.Fatalf("NewStore failed: %v", err)
	}
	mgr := manager.NewManager(&config.Config{AppName: "Test"}, st)
	router := NewRouter(mgr)

	qr1 := buildTestStaticQR(t)
	body1, _ := json.Marshal(map[string]string{"qris_static_payload": qr1})
	req1 := httptest.NewRequest(http.MethodPost, "/api/config", bytes.NewReader(body1))
	rec1 := httptest.NewRecorder()
	router.ServeHTTP(rec1, req1)

	if rec1.Code != http.StatusOK {
		t.Fatalf("expected 200 for qris_static_payload, got %d", rec1.Code)
	}
	if got := st.GetQRISStaticPayload(); got != qr1 {
		t.Fatalf("expected stored payload %q, got %q", qr1, got)
	}

	// Backward compatibility fallback for legacy key
	body2, _ := json.Marshal(map[string]string{"sgpay_static_qr": ""})
	req2 := httptest.NewRequest(http.MethodPost, "/api/directqris/static-qr", bytes.NewReader(body2))
	rec2 := httptest.NewRecorder()
	router.ServeHTTP(rec2, req2)

	if rec2.Code != http.StatusOK {
		t.Fatalf("expected 200 for /api/directqris/static-qr, got %d", rec2.Code)
	}
	if got := st.GetQRISStaticPayload(); got != "" {
		t.Fatalf("expected cleared payload, got %q", got)
	}
}

