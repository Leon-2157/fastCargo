<?php

namespace App\Modules\Shared\Controllers;

use App\Jobs\SendWhatsAppNotification;
use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Services\PilotAudience;
use App\Modules\Shared\WhatsApp\WaGatewayClient;
use App\Modules\Shared\WhatsApp\WhatsAppAiAgentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Throwable;

class WaGatewayWebhookController extends Controller
{
    public function __construct(private readonly WhatsAppAiAgentService $agent) {}

    public function handle(Request $request): JsonResponse
    {
        if ($request->filled('message') && ($request->filled('sender') || $request->filled('from'))) {
            return $this->handleIncoming($request);
        }

        if ($request->hasAny(['ready', 'connected', 'paired'])) {
            $connected = $request->boolean('ready', $request->boolean('connected', $request->boolean('paired')));

            AdmSystemSetting::updateOrCreate(
                ['key' => 'wag_connected'],
                [
                    'value' => $connected ? '1' : '0',
                    'type' => 'boolean',
                    'description' => 'WhatsApp gateway connection status',
                ]
            );

            return response()->json([
                'status' => 'ok',
                'connected' => $connected,
            ]);
        }

        return response()->json(['status' => 'ok']);
    }

    // Answer incoming customer WhatsApp messages and tracking queries with idempotency protection.
    public function handleIncoming(Request $request): JsonResponse
    {
        $rawSender = (string) ($request->input('sender') ?? $request->input('from') ?? '');
        $sender = WaGatewayClient::normalizePhone($rawSender);
        $message = trim((string) ($request->input('message') ?? $request->input('text') ?? ''));
        $eventId = trim((string) ($request->header('Idempotency-Key') ?? $request->input('event_id') ?? ''));

        if (strlen($sender) < 8 || strlen($sender) > 15) {
            return response()->json(['status' => 'error', 'error' => __('Invalid sender phone number.')], 422);
        }

        if (! PilotAudience::allowsPhone($sender)) {
            return response()->json(['status' => 'ignored']);
        }

        if ($message === '') {
            return response()->json(['status' => 'ignored']);
        }

        if ($eventId !== '' && ! Cache::add("wag_webhook_event:{$eventId}", true, now()->addHours(24))) {
            return response()->json([
                'status' => 'duplicate',
                'event_id' => $eventId,
            ]);
        }

        try {
            $botResult = $this->agent->reply($sender, $message);
            SendWhatsAppNotification::dispatch($sender, $botResult['reply'], 'wa_bot_reply');
        } catch (Throwable $error) {
            if ($eventId !== '') {
                Cache::forget("wag_webhook_event:{$eventId}");
            }
            throw $error;
        }

        return response()->json([
            'status' => 'ok',
            'intent' => $botResult['intent'],
            'reply' => $botResult['reply'],
        ]);
    }
}
