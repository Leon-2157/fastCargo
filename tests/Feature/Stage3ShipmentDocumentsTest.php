<?php

namespace Tests\Feature;

use App\Jobs\SendSettledShipmentDocumentsJob;
use App\Jobs\SendWhatsAppNotification;
use App\Mail\SettledShipmentDocumentsMail;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\Documents\ShipmentDocumentGenerator;
use App\Modules\Shared\Services\PayG\PaymentWebhookMatcher;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\Transport\ResendTransport;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Resend\Client;
use Resend\Transporters\HttpTransporter;
use Resend\ValueObjects\ApiKey;
use Resend\ValueObjects\Transporter\BaseUri;
use Resend\ValueObjects\Transporter\Headers;
use Tests\Support\CreatesPaidBookingWithLegs;
use Tests\TestCase;

class Stage3ShipmentDocumentsTest extends TestCase
{
    use CreatesPaidBookingWithLegs;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withHeaders(['Sec-Fetch-Site' => 'same-origin']);
    }

    public function test_dompdf_commercial_invoice_a6_qr_label_and_settled_dispatch(): void
    {
        Mail::fake();
        Queue::fake();

        [$booking, $invoice, $customer] = $this->createPaidBookingWithLegs('RPN-STG3-PDF', 'INV-STG3-PDF');
        $invoice->update(['payment_status' => AdmInvoice::STATUS_UNPAID, 'paid_at' => null]);
        PaymentTransaction::create([
            'invoice_id' => $invoice->id,
            'payer_user_id' => $customer->id,
            'payment_gateway' => 'DIRECT_QRIS',
            'payment_channel' => 'QRIS',
            'transaction_ref' => 'QRIS-STG3-PDF',
            'amount' => $invoice->total_invoice_amount,
            'payment_status' => PaymentTransaction::STATUS_PENDING,
        ]);
        app(PaymentWebhookMatcher::class)->processSettlement('QRIS-STG3-PDF');
        Queue::assertPushed(SendSettledShipmentDocumentsJob::class);

        $generator = app(ShipmentDocumentGenerator::class);

        $invoiceBinary = $generator->renderCommercialInvoicePdf($invoice->fresh());
        $labelBinary = $generator->renderShippingLabelPdf($booking);
        $this->assertStringStartsWith('%PDF-', $invoiceBinary);
        $this->assertStringStartsWith('%PDF-', $labelBinary);

        $this->actingAs($customer, 'customer')
            ->get("http://customer.fastcargo.local/bookings/{$booking->id}/label")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        (new SendSettledShipmentDocumentsJob($invoice->id))->handle($generator);
        Mail::assertSent(SettledShipmentDocumentsMail::class, fn (SettledShipmentDocumentsMail $mail): bool => count($mail->attachments()) === 2);
        Queue::assertPushed(SendWhatsAppNotification::class);
    }

    public function test_resend_sdk_verifies_https_url_and_retries_document_email_without_sending_whatsapp_twice(): void
    {
        config([
            'app.url' => 'https://fastcargo.local',
            'app.portal_urls.landing' => 'https://fastcargo.local',
            'app.portal_urls.customer' => 'https://customer.fastcargo.local',
            'mail.default' => 'resend',
            'mail.from.address' => 'sender@example.test',
            'services.resend.key' => 'resend-fixture-key',
            'queue.default' => 'database',
            'wagateway.enabled' => true,
            'wagateway.base_url' => 'http://wag.test',
        ]);
        URL::forceScheme('https');
        $this->assertInstanceOf(ResendTransport::class, Mail::mailer('resend')->getSymfonyTransport());
        Mail::purge('resend');

        $history = [];
        $httpHandler = HandlerStack::create(new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], '{"id":"fixture-verification"}'),
            new Response(503, ['Content-Type' => 'application/json'], '{"name":"application_error","message":"fixture failure","statusCode":503}'),
            new Response(200, ['Content-Type' => 'application/json'], '{"id":"fixture-documents"}'),
        ]));
        $httpHandler->push(Middleware::history($history));
        $client = new Client(new HttpTransporter(
            new \GuzzleHttp\Client(['handler' => $httpHandler]),
            BaseUri::from('api.resend.com'),
            Headers::withAuthorization(ApiKey::from('resend-fixture-key')),
        ));
        Mail::extend('resend', fn () => new ResendTransport($client));
        Http::fake([
            'wag.test/internal/status' => Http::response(['ready' => true]),
            'wag.test/send' => Http::response(['status' => true, 'messageId' => 'fixture-documents-wa']),
        ]);
        Http::preventStrayRequests();

        $this->post('https://customer.fastcargo.local/register', [
            'name' => 'Resend verification fixture',
            'email' => 'verified-recipient@example.test',
            'password' => 'FixturePassword123',
            'password_confirmation' => 'FixturePassword123',
            'phone' => '6281234567890',
            'privacy_consent' => '1',
        ])->assertRedirect();
        $verification = json_decode((string) $history[0]['request']->getBody(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(['verified-recipient@example.test'], $verification['to']);
        $matched = preg_match('~href="(https://customer\.fastcargo\.local/email/verify/[^"]+)"~', $verification['html'], $link);
        $this->assertSame(1, $matched);
        $this->get(html_entity_decode($link[1], ENT_QUOTES))->assertRedirect();
        $this->assertNotNull(User::where('email', 'verified-recipient@example.test')->sole()->email_verified_at);

        [$booking, $invoice, $customer] = $this->createPaidBookingWithLegs('FC-RESEND-FIXTURE', 'INV-RESEND-FIXTURE');
        SendSettledShipmentDocumentsJob::dispatchForInvoice($invoice);
        Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'notifications', '--once' => true]);
        $this->assertDatabaseMissing('jobs', ['queue' => 'notifications']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET' && $request->url() === 'http://wag.test/internal/status');
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && $request->url() === 'http://wag.test/send');

        Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'default', '--once' => true]);
        $this->assertDatabaseHas('jobs', ['queue' => 'default', 'attempts' => 1]);
        $this->assertCount(2, $history);
        Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'default', '--once' => true]);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
        Http::assertSentCount(2);

        $this->assertCount(3, $history);
        $this->assertSame(503, $history[1]['response']->getStatusCode());
        $this->assertSame(200, $history[2]['response']->getStatusCode());
        $request = $history[2]['request'];
        $this->assertSame('/emails', $request->getUri()->getPath());
        $documents = json_decode((string) $request->getBody(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([$customer->email], $documents['to']);
        $this->assertStringContainsString('https://fastcargo.local/track/'.$booking->tracking_number, $documents['html']);
        $this->assertSame(['FastCargo-Invoice-INV-RESEND-FIXTURE.pdf', 'FastCargo-Label-FC-RESEND-FIXTURE.pdf'], array_column($documents['attachments'], 'filename'));
        foreach ($documents['attachments'] as $attachment) {
            $this->assertSame('application/pdf', $attachment['content_type']);
            $this->assertStringStartsWith('%PDF-', base64_decode($attachment['content'], true));
        }
    }
}
