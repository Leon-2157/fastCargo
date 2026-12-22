package manager

import (
	"context"
	"testing"
	"time"

	"fastcargo/payg/internal/config"
	"fastcargo/payg/internal/core"
	"fastcargo/payg/internal/directqris/qris"
	"fastcargo/payg/internal/store"
)

func TestSharedSecretPersistsAcrossStoreAndManagerRestarts(t *testing.T) {
	dir := t.TempDir()

	st1, err := store.NewStore(dir)
	if err != nil {
		t.Fatalf("NewStore failed: %v", err)
	}

	cfg := &config.Config{
		AppName:            "FastCargo PayG Test",
		SharedSecret:       "initial-default-secret",
		WebhookURL:         "http://localhost/webhook",
		PollIntervalSecond: 10,
	}

	mgr1 := NewManager(cfg, st1)
	initialSig := mgr1.Dispatcher().ComputeSignature([]byte(`{"ping":1}`))

	if err := st1.SetSharedSecret("rotated-secret-2026"); err != nil {
		t.Fatalf("SetSharedSecret failed: %v", err)
	}

	// Simulate daemon restart with a fresh Store and Manager from the same storage dir
	st2, err := store.NewStore(dir)
	if err != nil {
		t.Fatalf("NewStore reload failed: %v", err)
	}

	if got := st2.GetSharedSecret(); got != "rotated-secret-2026" {
		t.Fatalf("expected persisted shared secret 'rotated-secret-2026', got %q", got)
	}

	mgr2 := NewManager(cfg, st2)
	reloadedSig := mgr2.Dispatcher().ComputeSignature([]byte(`{"ping":1}`))
	expectedDispatcher := NewWebhookDispatcher("http://localhost/webhook", "rotated-secret-2026")
	expectedSig := expectedDispatcher.ComputeSignature([]byte(`{"ping":1}`))

	if reloadedSig == initialSig {
		t.Fatalf("expected signature after reload to differ from initial default secret")
	}
	if reloadedSig != expectedSig {
		t.Fatalf("expected signature %s using persisted secret, got %s", expectedSig, reloadedSig)
	}
}

func TestDirectQrisCheckoutPreservesRealMerchantNameFromStaticQR(t *testing.T) {
	dir := t.TempDir()
	st, err := store.NewStore(dir)
	if err != nil {
		t.Fatalf("NewStore failed: %v", err)
	}

	staticQR, err := qris.BuildEmv(qris.EmvTlvMap{
		qris.TagPayloadFormat:     "01",
		qris.TagPointOfInitiation: qris.POIStatic,
		qris.TagMerchantAccount26: "0014COM.GO-JEK.WWW01159360091400001230208G1234567",
		qris.TagMerchantAccount51: "0014ID.CO.QRIS.WWW0215ID1020012345678",
		qris.TagMerchantCategory:  "5411",
		qris.TagCurrencyCode:      "360",
		qris.TagCountryCode:       "ID",
		qris.TagMerchantName:      "TOKO MAJU JAYA",
		qris.TagMerchantCity:      "JAKARTA SELATAN",
	})
	if err != nil {
		t.Fatalf("BuildEmv failed: %v", err)
	}
	if err := st.SetQRISStaticPayload(staticQR); err != nil {
		t.Fatalf("SetQRISStaticPayload failed: %v", err)
	}

	cfg := &config.Config{
		AppName:            "FastCargo PayG Test",
		SharedSecret:       "secret",
		WebhookURL:         "http://localhost/webhook",
		PollIntervalSecond: 10,
	}
	mgr := NewManager(cfg, st)

	res, err := mgr.CreateCheckout(context.Background(), core.CheckoutRequest{
		InvoiceNumber:    "INV-TEST-01",
		Amount:           150000,
		Currency:         "IDR",
		EnginePreference: core.EngineDirectQRIS,
		MerchantName:     "FASTCARGO ASEAN LOGISTICS",
	})
	if err != nil {
		t.Fatalf("CreateCheckout failed: %v", err)
	}

	if res.MerchantName != "TOKO MAJU JAYA" {
		t.Fatalf("expected real MerchantName 'TOKO MAJU JAYA', got %q", res.MerchantName)
	}
	if !qris.IsValidQRISChecksum(res.QRString) {
		t.Fatalf("expected valid QRIS checksum on %s", res.QRString)
	}
}

func TestDirectQrisLegacyPendingOrderSurvivesRestartWithoutChangingNewAmounts(t *testing.T) {
	dir := t.TempDir()
	st1, err := store.NewStore(dir)
	if err != nil {
		t.Fatalf("NewStore failed: %v", err)
	}

	cfg := &config.Config{
		AppName:            "FastCargo PayG Test",
		SharedSecret:       "secret",
		WebhookURL:         "http://localhost/webhook",
		PollIntervalSecond: 10,
	}

	if err := st1.SetQRISStaticPayload("00020101021126610014COM.GO-JEK.WWW01189360091400001234560210GOPAY123450303UMI51440014ID.CO.QRIS.WWW0215ID10200300400500303UMI5204541153033605802ID5914TOKO MAJU JAYA6015JAKARTA SELATAN6105121906304822D"); err != nil {
		t.Fatal(err)
	}
	legacy := &core.Transaction{
		ID: "QRIS-LEGACY-RESTART", TransactionRef: "QRIS-LEGACY-RESTART", InvoiceNumber: "INV-RESTART-01",
		Engine: core.EngineDirectQRIS, Status: core.StatusPending, Currency: "IDR",
		BaseAmount: 99999, UniqueCode: 1, PayableAmount: 100000,
		CreatedAt: time.Now(), ExpiresAt: time.Now().Add(5 * time.Minute),
	}
	if err := st1.RecordTransaction(legacy); err != nil {
		t.Fatal(err)
	}

	// Simulate daemon restart from same storage directory
	st2, err := store.NewStore(dir)
	if err != nil {
		t.Fatalf("NewStore reload failed: %v", err)
	}
	mgr2 := NewManager(cfg, st2)

	res2, err := mgr2.CreateCheckout(context.Background(), core.CheckoutRequest{
		InvoiceNumber:    "INV-RESTART-02",
		Amount:           100000,
		Currency:         "IDR",
		EnginePreference: core.EngineDirectQRIS,
	})
	if err != nil {
		t.Fatalf("CreateCheckout 2 after restart failed: %v", err)
	}

	if res2.Amount != 100000 || res2.PayableAmount != 100000 || res2.UniqueCode != 0 || res2.TransactionRef == legacy.TransactionRef {
		t.Fatalf("legacy payable amount changed the new checkout: %+v", res2)
	}
	old, ok := st2.GetTransaction(legacy.TransactionRef)
	if !ok || old.BaseAmount != legacy.BaseAmount || old.PayableAmount != legacy.PayableAmount || old.UniqueCode != legacy.UniqueCode || old.Status != core.StatusPending {
		t.Fatalf("legacy checkout changed after restart: %+v", old)
	}
}

func TestStoreCanClearDirectQrisStaticQR(t *testing.T) {
	dir := t.TempDir()
	st, err := store.NewStore(dir)
	if err != nil {
		t.Fatalf("NewStore failed: %v", err)
	}

	if err := st.SetQRISStaticPayload("0002010102116304ABCD"); err != nil {
		t.Fatalf("SetQRISStaticPayload set failed: %v", err)
	}
	if err := st.SetQRISStaticPayload(""); err != nil {
		t.Fatalf("SetQRISStaticPayload clear failed: %v", err)
	}

	stReload, err := store.NewStore(dir)
	if err != nil {
		t.Fatalf("NewStore reload failed: %v", err)
	}
	if got := stReload.GetQRISStaticPayload(); got != "" {
		t.Fatalf("expected cleared static QR '', got %q", got)
	}
}
