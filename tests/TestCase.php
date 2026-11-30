<?php

namespace Tests;

use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\ShipmentPickup;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected const VALID_GOPAY_STATIC_QRIS = '00020101021126610014COM.GO-JEK.WWW01189360091400001234560210GOPAY123450303UMI51440014ID.CO.QRIS.WWW0215ID10200300400500303UMI5204541153033605802ID5914TOKO MAJU JAYA6015JAKARTA SELATAN6105121906304822D';

    protected function configureTestMerchant(): void
    {
        AdmSystemSetting::set('payg_qris_static_payload', self::VALID_GOPAY_STATIC_QRIS);
    }

    public function createApplication()
    {
        $app = parent::createApplication();

        // Prevent RefreshDatabase from ever touching the live database when config:cache overrides phpunit.xml.
        $defaultConnection = $app['config']->get('database.default');
        $activeDatabase = (string) $app['config']->get("database.connections.{$defaultConnection}.database");
        if ($defaultConnection === 'mysql' && $activeDatabase !== 'FastCargo_test') {
            throw new \RuntimeException(
                "Refusing to run tests against non-test MySQL database '{$activeDatabase}'. Clear config cache (php artisan optimize:clear) first."
            );
        }

        return $app;
    }

    protected function confirmTestPickup(OpsCargoBooking $booking, User $operator): void
    {
        $pickup = app(ShipmentPickup::class);
        $ready = $pickup->ready($booking->shipper, $booking->id, 0);
        $pickup->inspect($operator, $booking->id, $ready->pickup_cycle, 'accepted', null);
    }

    protected function drawnSignatureDataUri(): string
    {
        $image = imagecreatetruecolor(24, 12);
        $white = imagecolorallocate($image, 255, 255, 255);
        $ink = imagecolorallocate($image, 15, 23, 42);
        imagefill($image, 0, 0, $white);
        imageline($image, 2, 6, 20, 6, $ink);
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        return 'data:image/png;base64,'.base64_encode($png);
    }
}
