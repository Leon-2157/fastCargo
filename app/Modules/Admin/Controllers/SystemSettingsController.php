<?php

namespace App\Modules\Admin\Controllers;

use App\Modules\Admin\Services\Settings\AiSettingsManager;
use App\Modules\Admin\Services\Settings\MailSettingsManager;
use App\Modules\Admin\Services\Settings\PaymentSettingsManager;
use App\Modules\Shared\AI\AiQuotaGuard;
use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\Escrow\EscrowPolicy;
use App\Modules\Shared\Services\SettingsMode;
use App\Modules\Shared\WhatsApp\WaGatewayClient;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SystemSettingsController extends Controller
{
    private const SECRET_KEYS = ['custom_ai_api_key', 'rest_llm_api_key', 'gemini_api_key', 'mail_password', 'mail_resend_key', 'payg_secret'];

    private const ENVIRONMENT_SETTINGS = [
        'custom_ai_base_url', 'rest_llm_base_url', 'gemini_base_url',
        'mail_mailer', 'mail_host', 'mail_port', 'mail_username', 'mail_encryption',
        'mail_from_address', 'mail_from_name', 'payg_qris_static_payload', 'payg_sgpay_static_qr',
    ];

    public function __construct(
        private readonly WaGatewayClient $waClient,
        private readonly AiSettingsManager $aiSettings,
        private readonly PaymentSettingsManager $paymentSettings,
        private readonly MailSettingsManager $mailSettings,
    ) {
        $this->middleware(function (Request $request, \Closure $next) {
            if (SettingsMode::productionOverrides()) {
                $admin = $request->user('admin');
                abort_unless($admin?->isActive() && $admin->admin_role === 'SUPER_ADMIN', 403);
            }

            return $next($request);
        });
    }

    public function index(AiQuotaGuard $quota): View
    {
        $ai = $this->aiSettings->buildConfig();
        $payg = $this->paymentSettings->buildConfig();
        $failedJobs = DB::table(config('queue.failed.table', 'failed_jobs'))
            ->latest('failed_at')
            ->paginate(15, ['uuid', 'connection', 'queue', 'failed_at', 'payload', 'exception'], 'health_page')
            ->through(function ($job) {
                $job->job_name = data_get(json_decode($job->payload, true), 'displayName');
                $job->exception_summary = app()->isProduction() ? null : Str::limit(strtok($job->exception, "\r\n") ?: '', 200);
                unset($job->payload, $job->exception);

                return $job;
            })
            ->appends(['tab' => 'health']);

        return view('admin.system_settings.index', [
            'role' => 'admin',
            'settings' => AdmSystemSetting::where('key', 'operator_vpn_whitelist')->get()->keyBy('key'),
            'aiQuotaLimits' => $quota->limits(),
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
            'failedJobs' => $failedJobs,
            'feePercentages' => EscrowPolicy::percentages(EscrowPolicy::FEES),
            'milestonePercentages' => EscrowPolicy::percentages(EscrowPolicy::MILESTONES),
        ]);
    }

    public function update(Request $request): RedirectResponse|JsonResponse
    {
        if (SettingsMode::locked()) {
            $managed = array_merge(self::SECRET_KEYS, self::ENVIRONMENT_SETTINGS);
            abort_if(array_intersect(array_keys($request->all()), $managed) !== [], 403, __('Configure integrations through the server environment.'));
        }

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
            'platform_fee_percent' => ['sometimes', 'required', 'numeric', 'between:0,100'],
            'operator_pool_percent' => ['sometimes', 'required', 'numeric', 'between:0,100'],
            'port_dues_percent' => ['sometimes', 'required', 'numeric', 'between:0,100'],
            'escrow_milestone_1_percent' => ['sometimes', 'required', 'numeric', 'between:0,100'],
            'escrow_milestone_2_percent' => ['sometimes', 'required', 'numeric', 'between:0,100'],
            'escrow_milestone_3_percent' => ['sometimes', 'required', 'numeric', 'between:0,100'],
            'mail_mailer' => ['nullable', 'string', 'in:smtp,log,resend'],
            'mail_host' => ['nullable', 'string', 'max:255'],
            'mail_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'mail_username' => ['nullable', 'string', 'max:255'],
            'mail_password' => ['nullable', 'string', 'max:255'],
            'mail_resend_key' => ['nullable', 'string', 'max:255'],
            'mail_encryption' => ['nullable', 'string', 'in:tls,ssl,none'],
            'mail_from_address' => ['nullable', 'email', 'max:255'],
            'mail_from_name' => ['nullable', 'string', 'max:255'],
            'payg_active_mode' => ['nullable', 'string', 'in:auto,direct_qris,sgpay'],
            'payg_qris_static_payload' => ['nullable', 'string'],
            'payg_sgpay_static_qr' => ['nullable', 'string'],
            'payg_secret' => ['nullable', 'string', 'max:255'],
        ]);

        $paygSecret = trim((string) ($validated['payg_secret'] ?? ''));
        if (SettingsMode::productionOverrides() && $paygSecret !== '' && ! str_starts_with($paygSecret, '••••') && strlen($paygSecret) < 32) {
            throw ValidationException::withMessages(['payg_secret' => __('The PayG secret must contain at least 32 bytes.')]);
        }

        if (array_key_exists('operator_vpn_whitelist', $validated)) {
            $normalizedWhitelist = $this->mailSettings->normalizeVpnWhitelist($validated['operator_vpn_whitelist'] ?? '[]');
            if ($normalizedWhitelist === null) {
                throw ValidationException::withMessages(['operator_vpn_whitelist' => __('Enter a JSON array of valid IP addresses or CIDR ranges.')]);
            }
            $validated['operator_vpn_whitelist'] = $normalizedWhitelist;
        }

        $validated = $this->paymentSettings->validateAndNormalizeStaticQr($validated);
        DB::transaction(function () use ($validated, $request): void {
            EscrowPolicy::validateUpdate($validated);
            $auditChanges = $this->mailSettings->persistValidatedSettings($validated, self::SECRET_KEYS);
            $this->aiSettings->syncModelRegistryFromUpdate($validated);
            if ($auditChanges['after'] !== []) {
                AuditLogService::record('SYSTEM_SETTINGS_UPDATED', 'adm_system_settings', 'platform_config',
                    $auditChanges['before'], $auditChanges['after'], $request);
            }
        }, 3);
        $this->mailSettings->clearSettingsCaches($validated);
        $this->paymentSettings->syncDaemonSettings($validated);
        if (array_intersect_key($validated, AiQuotaGuard::SETTINGS)) {
            Cache::forget('ai_quota:settings');
        }

        return $request->wantsJson()
            ? response()->json(['success' => true, 'message' => __('System settings updated.')])
            : back()->with('success', __('System settings updated.'));
    }

    public function revealPaymentSecret(Request $request): JsonResponse
    {
        abort_if(SettingsMode::locked(), 403);

        $request->validate(['password' => ['required', 'string', 'current_password:admin']], [
            'password.current_password' => __('The admin password is incorrect.'),
        ]);
        AuditLogService::record('PAYG_SECRET_REVEALED', 'adm_system_settings', 'payg_secret', null, null, $request);

        return response()->json(['success' => true, 'secret' => $this->paymentSettings->revealSecret()])
            ->header('Cache-Control', 'private, no-store');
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
        abort_if(SettingsMode::locked(), 403);

        $validated = $request->validate(['ai_provider' => ['required', 'in:custom,rest_llm,gemini']]);
        $this->aiSettings->switchProvider($validated['ai_provider'], $request);

        return back()->with('success', __('Active AI engine updated.'));
    }

    public function testAiConnection(Request $request): JsonResponse|RedirectResponse
    {
        if (SettingsMode::locked()) {
            $validated = $request->validate(['provider' => ['required', 'in:rest_llm,gemini,custom']]);
            $result = $this->aiSettings->testConnection($validated);

            return $request->expectsJson()
                ? response()->json($result)
                : redirect()->route('admin.settings.index', ['tab' => 'ai'])
                    ->with($result['success'] ? 'success' : 'error', $result['message']);
        }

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
