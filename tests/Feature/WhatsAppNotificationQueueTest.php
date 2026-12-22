<?php

namespace Tests\Feature;

use App\Jobs\SendWhatsAppNotification;
use App\Modules\Shared\WhatsApp\WaGatewayClient;
use Mockery;
use Tests\TestCase;

class WhatsAppNotificationQueueTest extends TestCase
{
    public function test_disabled_gateway_does_not_send_or_retry_an_existing_notification(): void
    {
        config(['wagateway.enabled' => false, 'queue.default' => 'database']);
        $client = Mockery::mock(WaGatewayClient::class);
        $client->shouldNotReceive('sendText');
        $job = (new SendWhatsAppNotification('6281234100111', 'Synthetic notification'))->withFakeQueueInteractions();

        $job->handle($client);

        $job->assertNotReleased()->assertNotFailed();
    }

    public function test_unavailable_gateway_retries_without_attempting_a_send(): void
    {
        config(['wagateway.enabled' => true, 'queue.default' => 'database']);
        $client = Mockery::mock(WaGatewayClient::class);
        $client->shouldReceive('status')->once()->andReturn(['connected' => false]);
        $client->shouldNotReceive('sendText');
        $job = (new SendWhatsAppNotification('6281234100111', 'Synthetic notification'))->withFakeQueueInteractions();

        $job->handle($client);

        $job->assertReleased(10)->assertNotFailed();
    }

    public function test_unconfirmed_send_is_not_retried_automatically(): void
    {
        config(['wagateway.enabled' => true, 'queue.default' => 'database']);
        $client = Mockery::mock(WaGatewayClient::class);
        $client->shouldReceive('status')->once()->andReturn(['connected' => true]);
        $client->shouldReceive('sendText')->once()->andReturnFalse();
        $job = (new SendWhatsAppNotification('6281234100111', 'Synthetic notification'))->withFakeQueueInteractions();

        $job->handle($client);

        $job->assertFailed()->assertNotReleased();
    }

    public function test_enabled_gateway_success_does_not_retry_the_job(): void
    {
        config(['wagateway.enabled' => true, 'queue.default' => 'database']);
        $client = Mockery::mock(WaGatewayClient::class);
        $client->shouldReceive('status')->once()->andReturn(['connected' => true]);
        $client->shouldReceive('sendText')->once()->with('6281234100111', 'Synthetic notification')->andReturnTrue();
        $job = (new SendWhatsAppNotification('6281234100111', 'Synthetic notification'))->withFakeQueueInteractions();

        $job->handle($client);

        $job->assertNotReleased()->assertNotFailed();
    }
}
