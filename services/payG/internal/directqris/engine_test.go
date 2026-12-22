package directqris

import (
	"context"
	"math"
	"testing"
	"time"

	"fastcargo/payg/internal/core"
	"fastcargo/payg/internal/directqris/qris"
)

const testMerchantQR = "00020101021126610014COM.GO-JEK.WWW01189360091400001234560210GOPAY123450303UMI51440014ID.CO.QRIS.WWW0215ID10200300400500303UMI5204541153033605802ID5914TOKO MAJU JAYA6015JAKARTA SELATAN6105121906304822D"

func TestCleanExpiredOrders(t *testing.T) {
	engine := NewEngine(testMerchantQR)

	req := core.CheckoutRequest{
		InvoiceNumber: "INV-EXP-001",
		Amount:        100000,
		CustomerName:  "Test Shipper",
	}

	checkout, err := engine.CreateCheckout(context.Background(), req)
	if err != nil {
		t.Fatalf("CreateCheckout failed: %v", err)
	}

	engine.mu.Lock()
	tx := engine.activeOrders[checkout.TransactionRef]
	// Manually set expiration to the past
	tx.ExpiresAt = time.Now().Add(-5 * time.Minute)
	engine.mu.Unlock()

	cleaned := engine.CleanExpiredOrders()
	if len(cleaned) != 1 || cleaned[0] != checkout.TransactionRef {
		t.Fatalf("expected 1 cleaned ref %s, got %v", checkout.TransactionRef, cleaned)
	}

	if _, tracked := engine.activeOrders[checkout.TransactionRef]; tracked {
		t.Fatal("expired reference is still tracked")
	}
}

func TestCheckoutUsesExactTotalWithIndependentReferencesAndTenMinuteExpiry(t *testing.T) {
	engine := NewEngine(testMerchantQR)
	legacy := &core.Transaction{
		TransactionRef: "legacy", BaseAmount: 99999, UniqueCode: 1, PayableAmount: 100000,
		Status: core.StatusPending, ExpiresAt: time.Now().Add(5 * time.Minute),
	}
	engine.RestorePendingOrder(legacy)
	before := time.Now()
	req := core.CheckoutRequest{Amount: 100000, Currency: "IDR", ExcludedAmounts: []int64{100000}}
	checkout, err := engine.CreateCheckout(context.Background(), req)
	if err != nil {
		t.Fatal(err)
	}
	if checkout.PayableAmount != req.Amount || checkout.Amount != req.Amount || checkout.UniqueCode != 0 {
		t.Fatalf("unexpected checkout amounts: %+v", checkout)
	}
	tags, err := qris.ParseEmv(checkout.QRString)
	if err != nil || tags[qris.TagTransactionAmount] != "100000" || !qris.IsValidQRISChecksum(checkout.QRString) {
		t.Fatalf("invalid exact QR: tag 54 = %q, error = %v", tags[qris.TagTransactionAmount], err)
	}
	other, err := engine.CreateCheckout(context.Background(), req)
	if err != nil || other.PayableAmount != req.Amount || other.TransactionRef == checkout.TransactionRef {
		t.Fatalf("same-amount checkout did not get an independent reference: %+v, %v", other, err)
	}
	engine.RemoveActiveOrder(checkout.TransactionRef)
	if engine.activeOrders[legacy.TransactionRef].UniqueCode != 1 || engine.activeOrders[other.TransactionRef] == nil {
		t.Fatal("removing a reference changed a different order with the same amount")
	}
	expiresAt, err := time.Parse(time.RFC3339, checkout.ExpiresAt)
	if err != nil {
		t.Fatal(err)
	}
	if duration := expiresAt.Sub(before); duration < 599*time.Second || duration > 601*time.Second {
		t.Fatalf("checkout expires in %v, want 10 minutes", duration)
	}
}

func TestCheckoutRejectsUnsupportedAmounts(t *testing.T) {
	engine := NewEngine(testMerchantQR)
	for _, req := range []core.CheckoutRequest{
		{Amount: 100000.25}, {Amount: 0}, {Amount: -1}, {Amount: 10_000_000_000_000},
		{Amount: math.NaN()}, {Amount: math.Inf(1)}, {Amount: 100, Currency: "USD"},
	} {
		if checkout, err := engine.CreateCheckout(context.Background(), req); err == nil || checkout != nil {
			t.Errorf("unsupported request issued checkout: %+v", req)
		}
	}
}

func TestMerchantWithConvenienceFeeCannotIssueExactCheckout(t *testing.T) {
	tags, err := qris.ParseEmv(testMerchantQR)
	if err != nil {
		t.Fatal(err)
	}
	tags["55"], tags["56"] = "02", "10"
	staticQR, err := qris.BuildEmv(tags)
	if err != nil {
		t.Fatal(err)
	}
	if checkout, err := NewEngine(staticQR).CreateCheckout(context.Background(), core.CheckoutRequest{Amount: 100000}); err == nil || checkout != nil {
		t.Fatal("merchant QR with convenience fee issued a checkout")
	}
}

func TestMissingMerchantCannotIssueCheckout(t *testing.T) {
	engine := NewEngine("")
	if checkout, err := engine.CreateCheckout(context.Background(), core.CheckoutRequest{Amount: 100000}); err == nil || checkout != nil {
		t.Fatal("missing merchant issued a checkout")
	}
}
