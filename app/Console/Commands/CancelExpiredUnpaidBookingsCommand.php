<?php

namespace App\Console\Commands;

use App\Modules\Shared\Services\UnpaidBookingExpirationService;
use Illuminate\Console\Command;

class CancelExpiredUnpaidBookingsCommand extends Command
{
    protected $signature = 'bookings:cancel-expired-unpaid';

    protected $description = 'Cancel bookings and invoices left unpaid beyond the 24-hour settlement window';

    public function handle(UnpaidBookingExpirationService $expirationService): int
    {
        $cancelled = $expirationService->cancelAllExpired();

        $this->info("Auto-cancelled {$cancelled} expired unpaid booking(s).");

        return self::SUCCESS;
    }
}
