<?php

namespace Tests\Feature;

use App\Modules\Shared\AI\AiManager;
use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\PayGPaymentGatewayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProductionSettingsParityTest extends TestCase
{
    use RefreshDatabase;

    public function test_enabled_production_panel_uses_development_forms_and_isolates_new_overrides(): void
    {
        AdmSystemSetting::set('payg_secret', 'obsolete-secret');
        AdmSystemSetting::set('custom_ai_api_key', 'obsolete-ai');
        AdmSystemSetting::set('mail_mailer', 'log');
        $this->app->instance('env', 'production');
        config([
            'app.admin_settings_editable' => true,
            'ai.default' => 'gemini',
            'mail.default' => 'smtp',
            'payg.enabled' => true,
            'payg.secret' => str_repeat('a', 40),
            'payg.static_qris' => self::VALID_GOPAY_STATIC_QRIS,
        ]);
        Http::fake(['*' => Http::response([], 503)]);

        $admin = User::factory()->create([
            'admin_role' => 'SUPER_ADMIN',
            'user_type' => 'ADMIN_USER',
            'status' => 'ACTIVE',
        ]);
        $this->actingAs($admin, 'admin')->withHeader('Sec-Fetch-Site', 'same-origin');
        $url = 'http://admin.fastcargo.local/settings';
        $this->get($url)->assertOk()
            ->assertSee('AI / LLM Engine')->assertSee('Multi Channel Payment')->assertSee('name="mail_mailer"', false)
            ->assertDontSee('obsolete-secret')->assertDontSee('obsolete-ai');
        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('rest_llm', AiManager::activeProviderKey());
        $this->assertSame(str_repeat('a', 40), PayGPaymentGatewayService::configuredSharedSecret());
        $this->assertSame(self::VALID_GOPAY_STATIC_QRIS, PayGPaymentGatewayService::configuredMerchantQr());

        $newSecret = str_repeat('b', 40);
        $this->putJson($url, [
            'custom_ai_base_url' => 'https://custom.example.test/v1',
            'custom_ai_api_key' => 'new-ai-secret',
            'custom_ai_model' => 'fixture-model',
            'mail_mailer' => 'resend',
            'mail_resend_key' => 'new-resend-secret',
            'payg_secret' => $newSecret,
            'payg_qris_static_payload' => self::VALID_GOPAY_STATIC_QRIS,
        ])->assertOk();

        $this->assertSame('new-ai-secret', AiManager::settingValue('custom_ai_api_key'));
        $this->assertSame('resend', config('mail.default'));
        $this->assertSame('new-resend-secret', config('services.resend.key'));
        $this->assertSame($newSecret, PayGPaymentGatewayService::configuredSharedSecret());
        $this->post('http://admin.fastcargo.local/settings/ai/switch', ['ai_provider' => 'custom'])->assertRedirect();
        $this->assertSame('custom', AiManager::activeProviderKey());
        $this->assertDatabaseHas('adm_system_settings', ['key' => 'payg_secret', 'value' => 'obsolete-secret']);
        $this->assertNotSame($newSecret, DB::table('adm_system_settings')->where('key', 'production:payg_secret')->value('value'));

        $payload = '{"status":"PENDING"}';
        $webhook = rtrim(config('app.url'), '/').'/api/internal/payg/webhook';
        $this->call('POST', $webhook, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYG_SECRET' => $newSecret], content: $payload)
            ->assertStatus(400);
        $signature = hash_hmac('sha256', $payload, config('payg.secret'));
        $this->call('POST', $webhook, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYG_SIGNATURE' => 'sha256='.$signature], content: $payload)
            ->assertStatus(400);
        $this->call('POST', $webhook, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYG_SECRET' => config('payg.secret')], content: $payload)
            ->assertUnauthorized();

        $admin->update(['admin_role' => 'FINANCE_ADMIN']);
        $this->putJson($url, ['mail_mailer' => 'log'])->assertForbidden();
    }
}
