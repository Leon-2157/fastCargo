<?php

namespace App\Modules\Admin\Controllers;

use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\UserTimezoneService;
use App\Modules\Shared\WhatsApp\WaGatewayClient;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;

class WaGatewayController extends Controller
{
    public function __construct(private readonly WaGatewayClient $waClient) {}

    public function status(): JsonResponse
    {
        $snapshot = self::resolveSnapshot($this->waClient);
        $gatewayStatus = $snapshot['gatewayStatus'];

        return response()->json([
            'reachable' => (bool) ($gatewayStatus['reachable'] ?? false),
            'connected' => $snapshot['isConnected'],
            'status' => (string) ($gatewayStatus['status'] ?? 'DISCONNECTED'),
            'service' => (string) ($gatewayStatus['service'] ?? 'waG'),
            'user' => $gatewayStatus['user'] ?? null,
            'qr_svg' => $snapshot['qrSvg'],
            'qr_available' => $snapshot['qrSvg'] !== null,
            'last_seen' => $snapshot['lastSeen'],
            'paired_at' => $snapshot['pairedAt'] ?? __('Awaiting scan'),
            'error' => $gatewayStatus['error'] ?? null,
        ])->header('Cache-Control', 'no-store');
    }

    public function getQr(): Response|JsonResponse
    {
        $qrPayload = $this->waClient->getQrCode();
        if ($qrPayload === null) {
            return response()->json([
                'available' => false,
                'message' => __('Pairing QR is currently unavailable from waG. Check gateway dashboard or session status.'),
            ], 404);
        }

        return response(self::renderQrSvg($qrPayload, 250))
            ->header('Content-Type', 'image/svg+xml')
            ->header('Cache-Control', 'no-store');
    }

    public function resetSession(Request $request): RedirectResponse
    {
        if (! $this->waClient->logout()) {
            return back()->with('error', __('Failed to reset waG session. Verify wa-gateway service health and WAG_SECRET.'));
        }

        AdmSystemSetting::updateOrCreate(
            ['key' => 'wag_connected'],
            [
                'value' => '0',
                'type' => 'boolean',
                'description' => 'WhatsApp gateway connection status',
            ]
        );

        AuditLogService::record(
            'WA_SESSION_RESET',
            'adm_system_settings',
            'wag_connected',
            ['wag_connected' => true],
            ['wag_connected' => false],
            $request
        );

        return back()->with('success', __('WhatsApp disconnected. A new pairing code will appear when it is ready.'));
    }

    private static function renderQrSvg(string $payload, int $size): string
    {
        $renderer = new ImageRenderer(new RendererStyle($size), new SvgImageBackEnd);

        return (new Writer($renderer))->writeString($payload);
    }

    /**
     * @return array{gatewayStatus: array<string, mixed>, isConnected: bool, qrSvg: ?string, gatewayBaseUrl: string, pairedAt: string}
     */
    public static function resolveSnapshot(WaGatewayClient $waClient): array
    {
        $gatewayStatus = $waClient->status();
        $wagSetting = AdmSystemSetting::where('key', 'wag_connected')->first();

        if ($gatewayStatus['reachable']) {
            $wasConnected = (bool) ($wagSetting?->value ?? false);
            $nowConnected = (bool) ($gatewayStatus['connected'] ?? false);

            if ($nowConnected && ! $wasConnected) {
                AdmSystemSetting::updateOrCreate(
                    ['key' => 'wag_paired_at'],
                    [
                        'value' => now()->toIso8601String(),
                        'type' => 'string',
                        'description' => 'WhatsApp pairing timestamp',
                    ]
                );
            } elseif (! $nowConnected) {
                AdmSystemSetting::where('key', 'wag_paired_at')->delete();
            }

            if (! $wagSetting || $nowConnected !== $wasConnected) {
                AdmSystemSetting::updateOrCreate(
                    ['key' => 'wag_connected'],
                    [
                        'value' => $nowConnected ? '1' : '0',
                        'type' => 'boolean',
                        'description' => 'WhatsApp gateway connection status',
                    ]
                );
            }
        }

        $isConnected = $gatewayStatus['reachable'] && ($gatewayStatus['connected'] ?? false);
        if ($isConnected) {
            Cache::forever('wag:last_seen', now()->toIso8601String());
        }
        $lastSeen = app(UserTimezoneService::class)->format(
            Cache::get('wag:last_seen'), format: 'd M Y, H:i T'
        );

        $pairedAtRaw = AdmSystemSetting::where('key', 'wag_paired_at')->value('value');
        $pairedAtFormatted = app(UserTimezoneService::class)->format(
            $pairedAtRaw ?? ($isConnected ? $wagSetting?->updated_at : null), format: 'd M Y, H:i T'
        ) ?: __('Awaiting scan');

        $qrSvg = null;
        if (($gatewayStatus['reachable'] ?? false) && ! $isConnected) {
            $qrPayload = $waClient->getQrCode();
            if ($qrPayload !== null) {
                $qrSvg = self::renderQrSvg($qrPayload, 120);
            }
        }

        return [
            'gatewayStatus' => $gatewayStatus,
            'isConnected' => $isConnected,
            'qrSvg' => $qrSvg,
            'gatewayBaseUrl' => (string) config('wagateway.base_url', 'http://wag:8080'),
            'pairedAt' => $pairedAtFormatted,
            'lastSeen' => $lastSeen,
        ];
    }
}
