<?php

namespace App\Modules\Admin\Controllers;

use App\Modules\Admin\Services\Settings\AiSettingsManager;
use App\Modules\Admin\Services\Settings\MailSettingsManager;
use App\Modules\Admin\Services\Settings\PaymentSettingsManager;
use App\Modules\Shared\AI\AiQuotaGuard;
use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\WhatsApp\WaGatewayClient;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;

class SystemSettingsController extends Controller
{
    private const SECRET_KEYS = ['custom_ai_api_key', 'rest_llm_api_key', 'gemini_api_key', 'mail_password', 'payg_secret'];

    public function __construct(
        private readonly WaGatewayClient $waClient,
        private readonly AiSettingsManager $aiSettings,
        private readonly PaymentSettingsManager $paymentSettings,
        private readonly MailSettingsManager $mailSettings,
    ) {}

    public function index(AiQuotaGuard $quota): View
    {
        $ai = $this->aiSettings->buildConfig();
        $payg = $this->paymentSettings->buildConfig();

        return view('admin.system_settings.index', [
            'role' => 'admin',
            'aiQuotaLimits' => $quota->limits(),
            'settings' => AdmSystemSetting::all()->keyBy('key'),
            'aiConfig' => $ai['aiConfig'],
            'aiModelsRegistry' => $ai['aiModelsRegistry'],
            'mailConfig' => $this->mailSettings->getSummary(),
            'waConfig' => WaGatewayController::resolveSnapshot($this->waClient),
            'paygConfig' => $payg['paygConfig'],
            'merchantPreview' => $payg['merchantPreview'],
            'staticQrSvg' => $payg['staticQrSvg'],
            'waAiProvider' => $ai['waAiProvider'],
            'mailAiProvider' => $ai['mailAiProvider'],
            'wa_ai_provider' => $ai['waAiProvider'],
            'mail_ai_provider' => $ai['mailAiProvider'],
        ]);
    }

    public function update(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'ai_rate_limit_per_min' => ['sometimes', 'required', 'integer', 'between:1,1000'],
            'ai_quota_customer_daily' => ['sometimes', 'required', 'integer', 'between:1,100000'],
            'ai_quota_operator_daily' => ['sometimes', 'required', 'integer', 'between:1,100000'],
            'wa_ai_provider' => ['nullable', 'string', 'regex:/^(default|rest_llm|gemini|custom|disabled|(native_rest_llm|google_gemini_api|openai_compatible)::.+)$/'],
            'mail_ai_provider' => ['nullable', 'string', 'regex:/^(default|rest_llm|gemini|custom|disabled|(native_rest_llm|google_gemini_api|openai_compatible)::.+)$/'],
            'custom_ai_provider_name' => ['nullable', 'string', 'max:120'],
            'custom_ai_base_url' => ['nullable', 'url', 'max:255'],
            'custom_ai_api_key' => ['nullable', 'string', 'max:255'],
            'custom_ai_model' => ['nullable', 'string', 'max:120'],
            'custom_ai_max_completion_tokens' => ['nullable', 'integer', 'min:1'],
            'custom_ai_max_output_tokens' => ['nullable', 'integer', 'min:1'],
            'custom_ai_max_tokens' => ['nullable', 'integer', 'min:1'],
            'rest_llm_api_key' => ['nullable', 'string', 'max:255'],
            'rest_llm_model' => ['nullable', 'string', 'max:120'],
            'gemini_api_key' => ['nullable', 'string', 'max:255'],
            'gemini_model' => ['nullable', 'string', 'max:120'],
            'operator_vpn_whitelist' => ['nullable', 'string', 'max:2000'],
            'platform_fee_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'escrow_milestone_1_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'escrow_milestone_2_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'escrow_milestone_3_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'mail_mailer' => ['nullable', 'string', 'in:smtp,log,resend'],
            'mail_host' => ['nullable', 'string', 'max:255'],
            'mail_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'mail_username' => ['nullable', 'string', 'max:255'],
            'mail_password' => ['nullable', 'string', 'max:255'],
            'mail_encryption' => ['nullable', 'string', 'in:tls,ssl,none'],
            'mail_from_address' => ['nullable', 'email', 'max:255'],
            'mail_from_name' => ['nullable', 'string', 'max:255'],
            'payg_active_mode' => ['nullable', 'string', 'in:auto,direct_qris,sgpay'],
            'payg_qris_static_payload' => ['nullable', 'string'],
            'payg_sgpay_static_qr' => ['nullable', 'string'],
            'payg_secret' => ['nullable', 'string', 'max:255'],
        ]);

        if (isset($validated['operator_vpn_whitelist'])) {
            $normalizedWhitelist = $this->mailSettings->normalizeVpnWhitelist((string) $validated['operator_vpn_whitelist']);
            if ($normalizedWhitelist === null) {
                return back()->withErrors(['operator_vpn_whitelist' => 'VPN whitelist must be a valid JSON CIDR array.'])->withInput();
            }
            $validated['operator_vpn_whitelist'] = $normalizedWhitelist;
        }

        $validated = $this->paymentSettings->validateAndNormalizeStaticQr($validated);
        $auditChanges = $this->mailSettings->persistValidatedSettings($validated, self::SECRET_KEYS);
        $this->aiSettings->syncModelRegistryFromUpdate($validated);
        $this->mailSettings->clearSettingsCaches($validated);
        $this->paymentSettings->syncDaemonSettings($validated);
        if (array_intersect_key($validated, AiQuotaGuard::SETTINGS)) {
            Cache::forget('ai_quota:settings');
        }
        AuditLogService::record('SYSTEM_SETTINGS_UPDATED', 'adm_system_settings', 'platform_config', null, $auditChanges, $request);

        return $request->wantsJson()
            ? response()->json(['success' => true, 'message' => 'AI configuration settings saved successfully.'])
            : back()->with('success', 'System settings have been updated successfully.');
    }

    public function revealPaymentSecret(): JsonResponse
    {
        return response()->json(['success' => true, 'secret' => $this->paymentSettings->revealSecret()]);
    }

    public function previewPaymentQr(Request $request): JsonResponse
    {
        $validated = $request->validate(['qris' => ['nullable', 'string', 'max:2048']]);

        return response()->json($this->paymentSettings->previewQr((string) ($validated['qris'] ?? '')));
    }

    public function testWebhookExtraction(Request $request): JsonResponse
    {
        $validated = $request->validate(['notification_text' => ['required', 'string', 'max:1000']]);
        $result = $this->paymentSettings->testWebhookExtraction((string) $validated['notification_text']);

        return response()->json($result['body'], $result['status']);
    }

    public function switchAiProvider(Request $request): RedirectResponse
    {
        $validated = $request->validate(['ai_provider' => ['required', 'in:custom,rest_llm,gemini']]);
        $this->aiSettings->switchProvider($validated['ai_provider'], $request);

        return back()->with('success', "Active AI intelligence engine switched to {$validated['ai_provider']}.");
    }

    public function testAiConnection(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'provider' => ['required', 'string', 'in:rest_llm,gemini,custom'],
            'rest_llm_api_key' => ['nullable', 'string'],
            'rest_llm_model' => ['nullable', 'string'],
            'gemini_api_key' => ['nullable', 'string'],
            'gemini_model' => ['nullable', 'string'],
            'custom_ai_provider_name' => ['nullable', 'string', 'max:120'],
            'custom_ai_base_url' => ['nullable', 'string'],
            'custom_ai_api_key' => ['nullable', 'string'],
            'custom_ai_model' => ['nullable', 'string'],
        ]);

        return response()->json($this->aiSettings->testConnection($validated));
    }

    public function addAiModel(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'engine' => ['required', 'string', 'in:native_rest_llm,google_gemini_api,openai_compatible'],
            'model' => ['required', 'string', 'max:120', 'regex:/^[a-zA-Z0-9_\-\.\/]+$/'],
            'completion_tokens' => ['nullable', 'integer', 'min:1'],
            'output_tokens' => ['nullable', 'integer', 'min:1'],
            'max_tokens' => ['nullable', 'integer', 'min:1'],
        ]);
        $result = $this->aiSettings->addModel($validated, $request);

        return response()->json($result['body'], $result['status']);
    }

    public function deleteAiModel(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'engine' => ['required', 'string', 'in:native_rest_llm,google_gemini_api,openai_compatible'],
            'model' => ['required', 'string', 'max:120'],
        ]);
        $result = $this->aiSettings->deleteModel($validated, $request);

        return response()->json($result['body'], $result['status']);
    }
}
