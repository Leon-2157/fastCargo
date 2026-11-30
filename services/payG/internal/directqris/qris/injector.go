package qris

import (
	"fmt"
	"strconv"
	"strings"

	"rsc.io/qr"

	"fastcargo/payg/internal/core"
)

// StaticToDynamicQRIS converts a static QRIS payload into a dynamic QRIS with Tag 54 nominal injection
func StaticToDynamicQRIS(staticPayload string, amount int64) (string, error) {
	staticPayload = strings.TrimSpace(strings.ReplaceAll(strings.ReplaceAll(staticPayload, "\r", ""), "\n", ""))
	if amount <= 0 {
		return "", core.NewAppError(core.CodeQRISParseError, "QRIS amount must be a positive integer")
	}

	if !IsValidQRISChecksum(staticPayload) {
		return "", core.NewAppError(core.CodeQRISParseError, "Static QRIS checksum invalid; cannot inject Tag 54")
	}

	m, err := ParseEmv(staticPayload)
	if err != nil {
		return "", err
	}

	if _, ok := m[TagPayloadFormat]; !ok {
		return "", core.NewAppError(core.CodeQRISParseError, "Missing Tag 00 in QRIS payload")
	}

	// Change Point-of-Initiation to dynamic (12)
	m[TagPointOfInitiation] = POIDynamic

	// Inject Tag 54 (Nominal)
	m[TagTransactionAmount] = strconv.FormatInt(amount, 10)

	// Ensure currency is IDR (360) and country is ID
	if _, ok := m[TagCurrencyCode]; !ok {
		m[TagCurrencyCode] = "360"
	}
	if _, ok := m[TagCountryCode]; !ok {
		m[TagCountryCode] = "ID"
	}

	return BuildEmv(m)
}

// BuildSyntheticQRIS builds an authentic EMVCo payload from scratch if merchant static QR is not provided
func BuildSyntheticQRIS(merchantName, city, ref string, amount int64) (string, error) {
	if merchantName == "" {
		merchantName = "FASTCARGO ASEAN LOGISTICS"
	}
	if city == "" {
		city = "JAKARTA"
	}

	m := EmvTlvMap{
		TagPayloadFormat:     "01",
		TagPointOfInitiation: POIDynamic,
		TagMerchantAccount26: "0014ID.DANA.WWW0118936009110022334455",
		TagMerchantAccount51: "0014ID.LINKAJA.WWW0118936009110022334455",
		TagMerchantCategory:  "5411",
		TagCurrencyCode:      "360",
		TagTransactionAmount: strconv.FormatInt(amount, 10),
		TagCountryCode:       "ID",
		TagMerchantName:      merchantName,
		TagMerchantCity:      city,
		TagAdditionalData62:  fmt.Sprintf("07%02d%s", len(ref), ref),
	}

	return BuildEmv(m)
}

// GenerateQRSvg converts a QRIS text payload into a scalable SVG string.
func GenerateQRSvg(content string, sizePx int) (string, error) {
	if sizePx <= 0 {
		sizePx = 280
	}

	code, err := qr.Encode(content, qr.M)
	if err != nil {
		return "", fmt.Errorf("failed to encode QR: %w", err)
	}

	dimension := code.Size
	margin := 2
	totalModules := dimension + (margin * 2)
	moduleSize := float64(sizePx) / float64(totalModules)

	var sb strings.Builder
	sb.WriteString(fmt.Sprintf(`<svg xmlns="http://www.w3.org/2000/svg" version="1.1" width="%d" height="%d" viewBox="0 0 %d %d">`+"\n",
		sizePx, sizePx, sizePx, sizePx))
	sb.WriteString(fmt.Sprintf(`  <rect width="%d" height="%d" fill="#FFFFFF"/>`+"\n", sizePx, sizePx))
	sb.WriteString(`  <path d="`)

	for y := 0; y < dimension; y++ {
		for x := 0; x < dimension; x++ {
			if code.Black(x, y) {
				mx := float64(x+margin) * moduleSize
				my := float64(y+margin) * moduleSize
				sb.WriteString(fmt.Sprintf("M%.2f,%.2fh%.2fv%.2fh-%.2fz ", mx, my, moduleSize, moduleSize, moduleSize))
			}
		}
	}

	sb.WriteString(`" fill="#111827"/>` + "\n")
	sb.WriteString(`</svg>`)

	return sb.String(), nil
}
