<?php

namespace App\Console\Commands;

use App\Modules\Shared\Services\ExchangeRateService;
use Illuminate\Console\Command;

class SyncExchangeRatesCommand extends Command
{
    protected $signature = 'fx:sync-rates';

    protected $description = 'Synchronize live ASEAN & USD exchange rates against IDR with manual-override protection.';

    public function handle(ExchangeRateService $fx): int
    {
        $result = $fx->syncRates();

        if ($result['fallback']) {
            $this->warn('FX endpoint unavailable; retaining last saved exchange rates.');

            return self::SUCCESS;
        }

        $this->info('FX rates synced: '.implode(', ', $result['synced']));
        if ($result['skipped'] !== []) {
            $this->line('Skipped (manual override or missing): '.implode(', ', $result['skipped']));
        }

        return self::SUCCESS;
    }
}
