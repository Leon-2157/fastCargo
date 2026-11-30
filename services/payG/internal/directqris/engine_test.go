package directqris

import (
	"context"
	"testing"
	"time"

	"fastcargo/payg/internal/core"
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

	// Verify unique amount slot is released
	engine.mu.RLock()
	isTaken := engine.takenAmounts[int64(checkout.PayableAmount)]
	engine.mu.RUnlock()

	if isTaken {
		t.Fatalf("expected payable amount %f to be released from takenAmounts", checkout.PayableAmount)
	}
}

func TestCheckoutExpiresInTenMinutesAndSkipsReservedAmounts(t *testing.T) {
	engine := NewEngine(testMerchantQR)
	before := time.Now()
	checkout, err := engine.CreateCheckout(context.Background(), core.CheckoutRequest{
		Amount:          100000,
		ExcludedAmounts: []int64{100001},
	})
	if err != nil {
		t.Fatal(err)
	}
	if checkout.PayableAmount != 100002 {
		t.Fatalf("payable amount = %v, want 100002", checkout.PayableAmount)
	}
	expiresAt, err := time.Parse(time.RFC3339, checkout.ExpiresAt)
	if err != nil {
		t.Fatal(err)
	}
	if duration := expiresAt.Sub(before); duration < 599*time.Second || duration > 601*time.Second {
		t.Fatalf("checkout expires in %v, want 10 minutes", duration)
	}
}

func TestMissingMerchantCannotIssueCheckout(t *testing.T) {
	engine := NewEngine("")
	if checkout, err := engine.CreateCheckout(context.Background(), core.CheckoutRequest{Amount: 100000}); err == nil || checkout != nil {
		t.Fatal("missing merchant issued a checkout")
	}
}
