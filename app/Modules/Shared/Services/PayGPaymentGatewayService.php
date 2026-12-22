<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\PayG\PayGDaemonClient;
use App\Modules\Shared\Services\PayG\PaymentWebhookMatcher;
use App\Modules\Shared\Services\PayG\QrisCheckoutBuilder;
use Closure;

class PayGPaymentGatewayService
{
    public function __construct(
        protected EscrowSettlementService $escrowService,
        protected EmvcoQrisService $emvco,
        protected ?PayGDaemonClient $daemonClient = null,
        protected ?QrisCheckoutBuilder $checkoutBuilder = null,
        protected ?PaymentWebhookMatcher $webhookMatcher = null,
    ) {
        $this->daemonClient ??= new PayGDaemonClient;
        $this->checkoutBuilder ??= new QrisCheckoutBuilder($this->emvco, $this->daemonClient);
        $this->webhookMatcher ??= new PaymentWebhookMatcher($this->escrowService);
    }

    public function getServiceUrl(): string
    {
        return $this->daemonClient->getServiceUrl();
    }

    /**
     * @return array<string, mixed>
     */
    public function getGatewayStatus(): array
    {
        return $this->daemonClient->getGatewayStatus();
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function generateCheckout(AdmInvoice $invoice, User $customer, array $options = []): array
    {
        return $this->checkoutBuilder->generateCheckout($invoice, $customer, $options);
    }

    /**
     * @param  array<string, mixed>  $gatewayData
     * @return array{success: bool, message: string, invoice?: AdmInvoice, transaction?: PaymentTransaction}
     */
    public function processSettlement(string $transactionRef, array $gatewayData = [], bool $requireMerchantQr = false): array
    {
        return $this->webhookMatcher->processSettlement($transactionRef, $gatewayData, $requireMerchantQr);
    }

    /**
     * @return array<string, mixed>
     */
    public static function configuredMerchantQr(): string
    {
        if (! config('payg.enabled')) {
            return '';
        }

        if (SettingsMode::locked()) {
            return (string) config('payg.static_qris', '');
        }

        return (string) (AdmSystemSetting::get('payg_qris_static_payload')
            ?? AdmSystemSetting::get('payg_sgpay_static_qr', config('payg.static_qris', '')));
    }

    public static function configuredSharedSecret(): string
    {
        if (! config('payg.enabled')) {
            return '';
        }

        $secret = trim((string) config('payg.secret', ''));
        if (SettingsMode::locked()) {
            return $secret;
        }

        return trim((string) AdmSystemSetting::get('payg_secret')) ?: $secret;
    }

    public function configureStaticQr(string $staticQr): array
    {
        return $this->daemonClient->configureStaticQr($staticQr);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function updateDaemonConfig(array $params): array
    {
        return $this->daemonClient->updateDaemonConfig($params);
    }

    /**
     * @param  array<string, mixed>  $rawPayload
     */
    protected function recordPendingTransaction(
        AdmInvoice $invoice,
        User $customer,
        string $ref,
        float $payableAmount,
        string $engine,
        string $channel,
        array $rawPayload
    ): PaymentTransaction {
        return $this->checkoutBuilder->recordPendingTransaction(
            $invoice,
            $customer,
            $ref,
            $payableAmount,
            $engine,
            $channel,
            $rawPayload
        );
    }

    public function renderQrSvg(string $qrString): string
    {
        return $this->checkoutBuilder->renderQrSvg($qrString);
    }

    protected function buildEmvcoPayload(string $ref, float $amount, string $merchantName): string
    {
        return $this->checkoutBuilder->buildEmvcoPayload($ref, $amount, $merchantName);
    }

    public static function cleanQrisString(string $qris): string
    {
        return EmvcoQrisService::cleanQrisString($qris);
    }

    /**
     * @return array<string, string>
     */
    public function parseEmvcoTlv(string $payload): array
    {
        return $this->emvco->parseEmvcoTlv($payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function parseEmvcoMetadata(string $qris): array
    {
        return $this->emvco->parseEmvcoMetadata($qris);
    }

    public function isValidEmvcoQris(string $qris): bool
    {
        return $this->emvco->isValidEmvcoQris($qris);
    }

    public function injectDynamicAmountIntoStaticQris(string $staticQr, float $amount): string
    {
        return $this->emvco->injectDynamicAmountIntoStaticQris($staticQr, $amount);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>|null
     */
    public function resolveOrGenerateCheckout(AdmInvoice $invoice, User $customer, array $options = []): ?array
    {
        return $this->checkoutBuilder->resolveOrGenerateCheckout($invoice, $customer, $options);
    }

    /**
     * @param  Closure(): (AdmInvoice|null)  $prepareInvoice
     */
    public function checkoutWithPreparation(User $customer, bool $regenerate, Closure $prepareInvoice): ?array
    {
        return $this->checkoutBuilder->checkoutWithPreparation($customer, $regenerate, $prepareInvoice);
    }

    public function currentCheckout(AdmInvoice $invoice): ?array
    {
        return $this->checkoutBuilder->currentCheckout($invoice);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function regenerateCheckout(AdmInvoice $invoice, User $customer, array $options = []): array
    {
        return $this->checkoutBuilder->regenerateCheckout($invoice, $customer, $options);
    }

    public static function extractIdrAmount(string $text): ?int
    {
        return EmvcoQrisService::extractIdrAmount($text);
    }

    public static function resolveAcquirerLabel(?string $domain): ?string
    {
        return EmvcoQrisService::resolveAcquirerLabel($domain);
    }

    public static function calculateCrc16Ccitt(string $data): string
    {
        return EmvcoQrisService::calculateCrc16Ccitt($data);
    }
}
