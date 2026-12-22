<?php

namespace App\Jobs;

use App\Modules\Shared\Services\PilotAudience;
use App\Modules\Shared\WhatsApp\WaGatewayClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SendWhatsAppNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function __construct(
        public string $phone,
        public string $message,
        public ?string $contextTag = null,
    ) {
        $this->onQueue('notifications');
    }

    public function handle(WaGatewayClient $client): void
    {
        if (! config('wagateway.enabled')) {
            Log::info('WhatsApp notification skipped: gateway disabled', ['tag' => $this->contextTag]);

            return;
        }

        $normalized = WaGatewayClient::normalizePhone($this->phone);
        if (strlen($normalized) < 8 || trim($this->message) === '' || ! PilotAudience::allowsPhone($normalized)) {
            return;
        }

        if (! $client->status()['connected']) {
            if (config('queue.default') === 'sync' || $this->attempts() >= $this->tries) {
                $this->fail('WhatsApp gateway was not ready; no send was attempted.');
            } else {
                $this->release($this->backoff[max(0, $this->attempts() - 1)] ?? 30);
            }

            return;
        }

        if (! $client->sendText($normalized, $this->message)) {
            // After dispatch, a lost response is indistinguishable from a failed send.
            $this->fail('WhatsApp send was not confirmed. Check delivery before retrying.');
        }
    }
}
