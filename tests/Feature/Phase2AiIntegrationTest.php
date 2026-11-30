<?php

namespace Tests\Feature;

use App\Modules\Admin\Services\Settings\AiSettingsManager;
use App\Modules\Shared\AI\AiManager;
use App\Modules\Shared\AI\Providers\NativeRestLlmProvider;
use App\Modules\Shared\AI\Providers\OpenAiCompatibleProvider;
use App\Modules\Shared\Livewire\AiChatWidget;
use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class Phase2AiIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        AiManager::reset();
    }

    public function test_connection_probe_requires_model_content_for_each_engine(): void
    {
        Http::fake(['*' => Http::sequence()->push([])->push([])]);
        $settings = app(AiSettingsManager::class);
        $this->assertFalse($settings->testConnection(['provider' => 'custom',
            'custom_ai_base_url' => 'http://audit.test', 'custom_ai_api_key' => 'testing'])['success']);
        $this->assertFalse($settings->testConnection(['provider' => 'gemini',
            'gemini_api_key' => 'testing'])['success']);
    }

    public function test_web_and_whatsapp_report_gemini_fallback_and_both_provider_failure(): void
    {
        config([
            'ai.default' => 'custom',
            'ai.providers.custom.base_url' => 'https://openai-compatible.example.test/v1',
            'ai.providers.custom.api_key' => 'fixture-custom-key',
            'ai.providers.custom.model' => 'fixture-custom-model',
            'ai.providers.rest_llm.api_key' => 'fixture-gemini-key',
        ]);
        AiManager::reset();
        Queue::fake();
        Http::fake([
            'https://openai-compatible.example.test/v1/chat/completions' => Http::sequence()
                ->push([])->push([])->push(['error' => 'upstream private details'], 503)->push([]),
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['candidates' => [['content' => ['parts' => [['text' => 'Gemini fixture answer']]]]]])
                ->push(['candidates' => [['content' => ['parts' => [['text' => 'Gemini fixture answer']]]]]])
                ->push([])->push([], 503),
        ]);
        Http::preventStrayRequests();
        $customer = User::where('email', 'customer@example.com')->sole();
        $web = Livewire::actingAs($customer, 'customer')->test(AiChatWidget::class);
        $web->set('userMessage', 'Explain packing materials')->call('sendMessage')
            ->assertSee('Answered by Gemini API (fallback)')->assertSee('Gemini fixture answer');
        $wa = fn (string $message) => $this->postJson('http://fastcargo.local/api/internal/wag/webhook', [
            'sender' => $customer->phone, 'message' => $message,
        ], ['X-Gateway-Secret' => 'testing-wag-secret']);
        $wa('Explain packing materials')->assertOk()
            ->assertJsonPath('reply', "Answered by Gemini API (fallback)\nGemini fixture answer");
        $web->set('userMessage', 'Explain types of pallets')->call('sendMessage')
            ->assertSee('AI Assistant is temporarily unavailable')->assertDontSee('upstream private details');
        $wa('Explain types of pallets')->assertOk()
            ->assertJsonPath('intent', 'provider_unavailable')
            ->assertJsonPath('reply', 'AI Assistant is temporarily unavailable. Please try again in a moment.');
        Http::assertSentCount(8);
    }

    public function test_admin_can_switch_ai_provider_and_audit_trail_records_change(): void
    {
        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();
        foreach ([
            'rest_llm_api_key' => 'test-rest-key',
            'rest_llm_model' => 'test-rest-model',
            'custom_ai_api_key' => 'test-custom-key',
            'custom_ai_base_url' => 'https://custom-ai.test/v1',
            'custom_ai_model' => 'test-custom-model',
        ] as $key => $value) {
            AdmSystemSetting::updateOrCreate(['key' => $key], ['value' => $value, 'type' => 'string']);
        }

        $response = $this->actingAs($admin, 'admin')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://admin.fastcargo.local/settings/ai/switch', [
                'ai_provider' => 'rest_llm',
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertSame('rest_llm', AdmSystemSetting::where('key', 'ai_provider')->value('value'));
        $this->assertSame('rest_llm', AiManager::activeProviderKey());
        $this->assertInstanceOf(NativeRestLlmProvider::class, AiManager::provider());

        $audit = DB::table('adm_immutable_audit_trails')
            ->where('action', 'AI_PROVIDER_SWITCHED')
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertStringContainsString('rest_llm', (string) $audit->after);

        // Switching back to custom takes effect immediately without restart
        $this->actingAs($admin, 'admin')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://admin.fastcargo.local/settings/ai/switch', [
                'ai_provider' => 'custom',
            ])
            ->assertRedirect();

        $this->assertInstanceOf(OpenAiCompatibleProvider::class, AiManager::provider());
    }

    public function test_admin_switch_ai_provider_rejects_invalid_engine(): void
    {
        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();

        $response = $this->actingAs($admin, 'admin')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://admin.fastcargo.local/settings/ai/switch', [
                'ai_provider' => 'invalid-engine',
            ]);

        $response->assertSessionHasErrors('ai_provider');
        $this->assertSame('custom', AiManager::activeProviderKey());
    }

    public function test_admin_settings_masks_secrets_in_html_and_preserves_existing_keys_when_blank(): void
    {
        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();

        AdmSystemSetting::updateOrCreate(
            ['key' => 'custom_ai_api_key'],
            ['value' => 'secret-token-should-never-render', 'type' => 'string']
        );
        AiManager::reset();

        $page = $this->actingAs($admin, 'admin')
            ->get('http://admin.fastcargo.local/settings');

        $page->assertStatus(200);
        $page->assertDontSee('secret-token-should-never-render');
        $page->assertSee('••••••••••••••••');

        $update = $this->actingAs($admin, 'admin')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->put('http://admin.fastcargo.local/settings', [
                'custom_ai_base_url' => 'http://127.0.0.1:20128/v1',
                'custom_ai_api_key' => '',
                'custom_ai_model' => 'default-model-high',
                'rest_llm_model' => 'gemini-2.5-flash',
            ]);

        $update->assertRedirect();
        $update->assertSessionHas('success');

        $this->assertSame(
            'secret-token-should-never-render',
            AdmSystemSetting::where('key', 'custom_ai_api_key')->value('value')
        );
        $this->assertSame(
            'http://127.0.0.1:20128/v1',
            AdmSystemSetting::where('key', 'custom_ai_base_url')->value('value')
        );
        $this->assertSame(
            'gemini-2.5-flash',
            AdmSystemSetting::where('key', 'rest_llm_model')->value('value')
        );
    }

    public function test_ai_manager_routes_to_custom_and_falls_back_to_rest_llm_on_error(): void
    {
        AdmSystemSetting::updateOrCreate(['key' => 'ai_provider'], ['value' => 'custom', 'type' => 'string']);
        AdmSystemSetting::updateOrCreate(['key' => 'custom_ai_base_url'], ['value' => 'http://custom-ai.test/v1', 'type' => 'string']);
        AdmSystemSetting::updateOrCreate(['key' => 'custom_ai_api_key'], ['value' => 'test-custom-key', 'type' => 'string']);
        AdmSystemSetting::updateOrCreate(['key' => 'rest_llm_api_key'], ['value' => 'test-rest-llm-key', 'type' => 'string']);
        AdmSystemSetting::updateOrCreate(['key' => 'rest_llm_model'], ['value' => 'gemini-2.0-flash', 'type' => 'string']);
        AiManager::reset();

        Http::fake([
            'custom-ai.test/v1/chat/completions' => Http::sequence()
                ->push(['choices' => [['message' => ['content' => 'Route IDJKT to SGSIN takes ~2 days via SEA.']]]], 200)
                ->push(['error' => 'upstream down'], 503),
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'Fallback Gemini summary ready.']]]]],
            ], 200),
        ]);

        $reply = AiManager::chat(
            'How long is Jakarta to Singapore?',
            ['active_shipments' => 1, 'history' => [['role' => 'user', 'content' => 'Hello']]],
            'You are FastCargo AI.'
        );

        $this->assertSame('Route IDJKT to SGSIN takes ~2 days via SEA.', $reply);

        $fallbackReply = AiManager::summarize(['active_shipments' => 3], 'Customer summary');
        $this->assertSame("Answered by Gemini API (fallback)\nFallback Gemini summary ready.", $fallbackReply);

        Http::assertSent(function ($request): bool {
            if (! str_contains($request->url(), 'generativelanguage.googleapis.com')) {
                return false;
            }

            return ! str_contains($request->url(), '?key=')
                && $request->hasHeader('x-goog-api-key', 'test-rest-llm-key');
        });
    }

    public function test_livewire_ai_chat_widget_renders_and_responds_cleanly_without_insight_card(): void
    {
        AdmSystemSetting::updateOrCreate(['key' => 'ai_provider'], ['value' => 'custom', 'type' => 'string']);
        AdmSystemSetting::updateOrCreate(['key' => 'custom_ai_base_url'], ['value' => 'http://custom-ai.test/v1', 'type' => 'string']);
        AdmSystemSetting::updateOrCreate(['key' => 'custom_ai_api_key'], ['value' => 'test-custom-key', 'type' => 'string']);
        AiManager::reset();

        Http::fake([
            'custom-ai.test/v1/chat/completions' => Http::sequence()

                ->push(['error' => 'failed'], 500),
        ]);

        $customer = User::where('email', 'customer@example.com')->firstOrFail();

        Livewire::actingAs($customer, 'customer')
            ->test(AiChatWidget::class, [
                'role' => 'customer',
                'pageContext' => ['active_shipments' => 1],
            ])
            ->assertSet('isOpen', false)
            ->call('toggleChat')
            ->assertSet('isOpen', true)
            ->assertSee('FastCargo AI Copilot')
            ->set('userMessage', 'Summarize my booking')
            ->call('sendMessage')
            ->assertSet('userMessage', '')
            ->assertSee('RPN-20261106-001');
        Http::assertNothingSent();

        // Dashboard overviews must no longer render the removed AI Insight card
        $this->actingAs($customer, 'customer')
            ->get('http://customer.fastcargo.local/')
            ->assertStatus(200)
            ->assertDontSee('AI Shipment &amp; Invoice Summary', false)
            ->assertDontSee('Refresh AI Insight');

        // Error case never leaks raw HTTP/exception strings to the user UI
        Livewire::actingAs($customer, 'customer')
            ->test(AiChatWidget::class, ['role' => 'customer'])
            ->set('userMessage', 'Trigger failure')
            ->call('sendMessage')
            ->assertSee('AI Assistant is temporarily unavailable')
            ->assertDontSee('HTTP 500');
    }

    public function test_ai_manager_channel_helpers_resolve_providers_and_disabled_state(): void
    {
        AdmSystemSetting::updateOrCreate(['key' => 'ai_provider'], ['value' => 'custom', 'type' => 'string']);
        AiManager::reset();

        // Default: follows active provider (custom)
        $this->assertTrue(AiManager::isWaAiEnabled());
        $this->assertTrue(AiManager::isMailAiEnabled());
        $this->assertInstanceOf(OpenAiCompatibleProvider::class, AiManager::forWhatsApp());
        $this->assertInstanceOf(OpenAiCompatibleProvider::class, AiManager::forEmail());

        // Explicit Primary REST LLM
        AdmSystemSetting::updateOrCreate(['key' => 'wa_ai_provider'], ['value' => 'rest_llm', 'type' => 'string']);
        AiManager::reset();
        $this->assertTrue(AiManager::isWaAiEnabled());
        $this->assertInstanceOf(NativeRestLlmProvider::class, AiManager::forWhatsApp());

        // Explicit Custom
        AdmSystemSetting::updateOrCreate(['key' => 'mail_ai_provider'], ['value' => 'custom', 'type' => 'string']);
        AiManager::reset();
        $this->assertTrue(AiManager::isMailAiEnabled());
        $this->assertInstanceOf(OpenAiCompatibleProvider::class, AiManager::forEmail());

        // Disabled
        AdmSystemSetting::updateOrCreate(['key' => 'wa_ai_provider'], ['value' => 'disabled', 'type' => 'string']);
        AdmSystemSetting::updateOrCreate(['key' => 'mail_ai_provider'], ['value' => 'disabled', 'type' => 'string']);
        AiManager::reset();

        $this->assertFalse(AiManager::isWaAiEnabled());
        $this->assertFalse(AiManager::isMailAiEnabled());
        $this->assertNull(AiManager::forWhatsApp());
        $this->assertNull(AiManager::forEmail());

        // Case insensitivity & whitespace normalization
        AdmSystemSetting::updateOrCreate(['key' => 'wa_ai_provider'], ['value' => ' DISABLED ', 'type' => 'string']);
        AdmSystemSetting::updateOrCreate(['key' => 'mail_ai_provider'], ['value' => ' Rest_Llm ', 'type' => 'string']);
        AiManager::reset();

        $this->assertFalse(AiManager::isWaAiEnabled());
        $this->assertNull(AiManager::forWhatsApp());
        $this->assertTrue(AiManager::isMailAiEnabled());
        $this->assertInstanceOf(NativeRestLlmProvider::class, AiManager::forEmail());
    }

    public function test_admin_settings_updates_wa_and_mail_ai_providers(): void
    {
        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();

        $update = $this->actingAs($admin, 'admin')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->put('http://admin.fastcargo.local/settings', [
                'wa_ai_provider' => 'rest_llm',
                'mail_ai_provider' => 'disabled',
            ]);

        $update->assertRedirect();
        $update->assertSessionHas('success');

        $this->assertSame('rest_llm', AdmSystemSetting::where('key', 'wa_ai_provider')->value('value'));
        $this->assertSame('disabled', AdmSystemSetting::where('key', 'mail_ai_provider')->value('value'));

        $page = $this->actingAs($admin, 'admin')
            ->get('http://admin.fastcargo.local/settings');

        $page->assertStatus(200);
        $page->assertSee('name="wa_ai_provider"', false);
        $page->assertSee('name="mail_ai_provider"', false);
        $page->assertSee('id="formWaAiSettings"', false);

        // Submitting only wa_ai_provider preserves other settings
        $waOnly = $this->actingAs($admin, 'admin')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->put('http://admin.fastcargo.local/settings', [
                'wa_ai_provider' => 'default',
            ]);
        $waOnly->assertRedirect();
        $this->assertSame('default', AdmSystemSetting::where('key', 'wa_ai_provider')->value('value'));
        $this->assertSame('disabled', AdmSystemSetting::where('key', 'mail_ai_provider')->value('value'));

        // Validation rejects invalid provider values
        $invalid = $this->actingAs($admin, 'admin')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->put('http://admin.fastcargo.local/settings', [
                'wa_ai_provider' => 'invalid-provider',
            ]);

        $invalid->assertSessionHasErrors('wa_ai_provider');
    }

    public function test_ai_model_registry_crud_endpoints_and_validation(): void
    {
        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();

        // 1. Add model to openai_compatible
        $response = $this->actingAs($admin, 'admin')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->postJson('http://admin.fastcargo.local/settings/ai/models', [
                'engine' => 'openai_compatible',
                'model' => 'gpt-4o-mini',
                'completion_tokens' => 2048,
                'output_tokens' => 1024,
                'max_tokens' => 4096,
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('model.model', 'gpt-4o-mini');

        $registry = AiManager::getAiModelsRegistry();
        $this->assertCount(2, $registry['openai_compatible']);

        // 2. Cannot add duplicate model
        $duplicate = $this->actingAs($admin, 'admin')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->postJson('http://admin.fastcargo.local/settings/ai/models', [
                'engine' => 'openai_compatible',
                'model' => 'gpt-4o-mini',
            ]);
        $duplicate->assertStatus(422);

        // 3. Delete model
        $delete = $this->actingAs($admin, 'admin')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->deleteJson('http://admin.fastcargo.local/settings/ai/models', [
                'engine' => 'openai_compatible',
                'model' => 'gpt-4o-mini',
            ]);
        $delete->assertStatus(200)->assertJsonPath('success', true);

        $registryAfter = AiManager::getAiModelsRegistry();
        $this->assertCount(1, $registryAfter['openai_compatible']);

        // 4. Cannot delete the last remaining model
        $lastModel = $registryAfter['openai_compatible'][0]['model'];
        $deleteLast = $this->actingAs($admin, 'admin')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->deleteJson('http://admin.fastcargo.local/settings/ai/models', [
                'engine' => 'openai_compatible',
                'model' => $lastModel,
            ]);
        $deleteLast->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_channel_ai_resolves_multi_model_selection_with_token_limits(): void
    {
        AdmSystemSetting::updateOrCreate(
            ['key' => 'wa_ai_provider'],
            ['value' => 'native_rest_llm::gemini-1.5-flash', 'type' => 'string']
        );
        AdmSystemSetting::updateOrCreate(
            ['key' => 'mail_ai_provider'],
            ['value' => 'openai_compatible::default-model', 'type' => 'string']
        );
        AiManager::reset();

        $this->assertTrue(AiManager::isWaAiEnabled());
        $this->assertTrue(AiManager::isMailAiEnabled());

        $waProvider = AiManager::forWhatsApp();
        $mailProvider = AiManager::forEmail();

        $this->assertInstanceOf(NativeRestLlmProvider::class, $waProvider);
        $this->assertInstanceOf(OpenAiCompatibleProvider::class, $mailProvider);
    }

    public function test_admin_settings_renders_model_registry_selects_and_modal(): void
    {
        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();

        $page = $this->actingAs($admin, 'admin')
            ->get('http://admin.fastcargo.local/settings');

        $page->assertStatus(200);
        $page->assertSee('id="aiSectionPrimaryLlm"', false);
        $page->assertSee('id="rest_llm_model"', false);
        $page->assertSee('id="custom_ai_model"', false);
        $page->assertSee('id="dropdownPrimaryModelBtn"', false);
        $page->assertSee('id="dropdownCustomModelBtn"', false);
        $page->assertSee('id="dropdownPrimaryModelList"', false);
        $page->assertSee('id="dropdownCustomModelList"', false);
        $page->assertSee('id="btnAddPrimaryModel"', false);
        $page->assertSee('id="btnAddCustomModel"', false);
        $page->assertSee('id="btnDeletePrimaryModel"', false);
        $page->assertSee('id="btnDeleteCustomModel"', false);
        $page->assertSee('id="btn-apply-mail-defaults"', false);
        $page->assertSee('id="modalAddAiModel"', false);
        $page->assertSee('id="add_model_target_engine"', false);
        $page->assertSee('id="modalAddAiTitleText"', false);
        $page->assertDontSee('id="add_model_engine"', false);
        $page->assertSee('id="wa_ai_provider"', false);
        $page->assertSee('id="mail_ai_provider"', false);
    }

    public function test_admin_can_save_channel_ai_with_engine_prefixed_model(): void
    {
        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();

        $update = $this->actingAs($admin, 'admin')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->put('http://admin.fastcargo.local/settings', [
                'wa_ai_provider' => 'native_rest_llm::gemini-flash-lite-latest',
                'mail_ai_provider' => 'openai_compatible::default-model',
            ]);

        $update->assertRedirect();
        $update->assertSessionHas('success');

        $this->assertSame(
            'native_rest_llm::gemini-flash-lite-latest',
            AdmSystemSetting::where('key', 'wa_ai_provider')->value('value')
        );
        $this->assertSame(
            'openai_compatible::default-model',
            AdmSystemSetting::where('key', 'mail_ai_provider')->value('value')
        );
    }

    public function test_deleting_active_model_cascades_to_settings_and_channel_providers(): void
    {
        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();

        AdmSystemSetting::updateOrCreate(
            ['key' => 'custom_ai_model'],
            ['value' => 'default-model', 'type' => 'string']
        );
        AiManager::reset();

        // Ensure we have two models
        $this->actingAs($admin, 'admin')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->postJson('http://admin.fastcargo.local/settings/ai/models', [
                'engine' => 'openai_compatible',
                'model' => 'gpt-4o-mini',
                'completion_tokens' => 2048,
                'output_tokens' => 1024,
                'max_tokens' => 4096,
            ])
            ->assertStatus(200);

        AdmSystemSetting::updateOrCreate(
            ['key' => 'wa_ai_provider'],
            ['value' => 'openai_compatible::default-model', 'type' => 'string']
        );
        AdmSystemSetting::updateOrCreate(
            ['key' => 'mail_ai_provider'],
            ['value' => 'openai_compatible::default-model', 'type' => 'string']
        );
        AiManager::reset();

        // Delete the active model
        $response = $this->actingAs($admin, 'admin')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->deleteJson('http://admin.fastcargo.local/settings/ai/models', [
                'engine' => 'openai_compatible',
                'model' => 'default-model',
            ]);

        $response->assertStatus(200)->assertJsonPath('success', true);

        // custom_ai_model updated to remaining model
        $this->assertSame('gpt-4o-mini', AdmSystemSetting::where('key', 'custom_ai_model')->value('value'));
        // wa_ai_provider and mail_ai_provider reset to default
        $this->assertSame('default', AdmSystemSetting::where('key', 'wa_ai_provider')->value('value'));
        $this->assertSame('default', AdmSystemSetting::where('key', 'mail_ai_provider')->value('value'));
    }

    public function test_admin_settings_update_syncs_model_tokens_to_registry(): void
    {
        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();

        $update = $this->actingAs($admin, 'admin')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->put('http://admin.fastcargo.local/settings', [
                'custom_ai_model' => 'default-model',
                'custom_ai_max_completion_tokens' => 2000,
                'custom_ai_max_output_tokens' => 1000,
                'custom_ai_max_tokens' => 5000,
            ]);

        $update->assertRedirect();
        $update->assertSessionHas('success');

        $registry = AiManager::getAiModelsRegistry();
        $entry = collect($registry['openai_compatible'])->firstWhere('model', 'default-model');

        $this->assertNotNull($entry);
        $this->assertSame(2000, $entry['completion_tokens']);
        $this->assertSame(1000, $entry['output_tokens']);
        $this->assertSame(5000, $entry['max_tokens']);
    }

    public function test_case_insensitive_duplicate_model_rejection(): void
    {
        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();

        AdmSystemSetting::updateOrCreate(
            ['key' => 'custom_ai_model'],
            ['value' => 'default-model', 'type' => 'string']
        );
        AiManager::reset();

        $response = $this->actingAs($admin, 'admin')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->postJson('http://admin.fastcargo.local/settings/ai/models', [
                'engine' => 'openai_compatible',
                'model' => 'DEFAULT-MODEL',
            ]);

        $response->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_legacy_openai_compatible_key_smoothly_falls_back_to_custom(): void
    {
        AdmSystemSetting::updateOrCreate(['key' => 'ai_provider'], ['value' => 'openai_compatible', 'type' => 'string']);
        AiManager::reset();

        $this->assertSame('custom', AiManager::activeProviderKey());
        $this->assertInstanceOf(OpenAiCompatibleProvider::class, AiManager::provider());

        AdmSystemSetting::updateOrCreate(['key' => 'ai_provider'], ['value' => 'gemini', 'type' => 'string']);
        AiManager::reset();

        $this->assertSame('rest_llm', AiManager::activeProviderKey());
        $this->assertInstanceOf(NativeRestLlmProvider::class, AiManager::provider());
    }
}
