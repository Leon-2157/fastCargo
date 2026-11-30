<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exchange_rates', function (Blueprint $table): void {
            if (! Schema::hasColumn('exchange_rates', 'currency_code')) {
                $table->string('currency_code', 3)->nullable()->unique()->after('id');
            }
            if (! Schema::hasColumn('exchange_rates', 'rate_to_idr')) {
                $table->decimal('rate_to_idr', 16, 6)->nullable()->after('rate');
            }
            if (! Schema::hasColumn('exchange_rates', 'source')) {
                $table->string('source', 64)->default('seed')->after('rate_to_idr');
            }
            if (! Schema::hasColumn('exchange_rates', 'is_manual_override')) {
                $table->boolean('is_manual_override')->default(false)->after('source');
            }
            if (! Schema::hasColumn('exchange_rates', 'synced_at')) {
                $table->timestamp('synced_at')->nullable()->after('is_manual_override');
            }
        });

        // Backfill legacy currency_pair rows so currency_code & rate_to_idr are immediately usable.
        $defaults = [
            'IDR_USD' => ['code' => 'USD', 'rate_to_idr' => 15900.000000],
            'IDR_SGD' => ['code' => 'SGD', 'rate_to_idr' => 11850.000000],
            'IDR_MYR' => ['code' => 'MYR', 'rate_to_idr' => 3600.000000],
            'IDR_THB' => ['code' => 'THB', 'rate_to_idr' => 465.000000],
        ];
        foreach ($defaults as $pair => $meta) {
            $row = DB::table('exchange_rates')->where('currency_pair', $pair)->first();
            if ($row && empty($row->currency_code)) {
                $computed = ((float) $row->rate > 0) ? round(1 / (float) $row->rate, 6) : $meta['rate_to_idr'];
                DB::table('exchange_rates')->where('id', $row->id)->update([
                    'currency_code' => $meta['code'],
                    'rate_to_idr' => $computed,
                    'source' => 'seed',
                    'synced_at' => now(),
                ]);
            }
        }

        if (! DB::table('exchange_rates')->where('currency_code', 'IDR')->exists()) {
            DB::table('exchange_rates')->insert([
                'currency_code' => 'IDR',
                'currency_pair' => 'IDR_IDR',
                'rate' => 1.0000,
                'rate_to_idr' => 1.000000,
                'source' => 'base',
                'is_manual_override' => false,
                'synced_at' => now(),
                'locked_at' => now(),
                'expires_at' => now()->addYears(10),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::table('adm_invoices', function (Blueprint $table): void {
            if (! Schema::hasColumn('adm_invoices', 'currency_code')) {
                $table->string('currency_code', 3)->default('IDR')->after('currency');
            }
            if (! Schema::hasColumn('adm_invoices', 'exchange_rate_snapshot')) {
                $table->decimal('exchange_rate_snapshot', 16, 6)->default(1.000000)->after('exchange_rate_locked');
            }
            if (! Schema::hasColumn('adm_invoices', 'display_amount')) {
                $table->decimal('display_amount', 14, 2)->nullable()->after('total_invoice_amount');
            }
        });

        Schema::table('payment_transactions', function (Blueprint $table): void {
            if (! Schema::hasColumn('payment_transactions', 'currency_code')) {
                $table->string('currency_code', 3)->default('IDR')->after('amount');
            }
            if (! Schema::hasColumn('payment_transactions', 'exchange_rate_snapshot')) {
                $table->decimal('exchange_rate_snapshot', 16, 6)->default(1.000000)->after('currency_code');
            }
            if (! Schema::hasColumn('payment_transactions', 'display_amount')) {
                $table->decimal('display_amount', 14, 2)->nullable()->after('exchange_rate_snapshot');
            }
        });
    }

    public function down(): void
    {
        Schema::table('payment_transactions', function (Blueprint $table): void {
            $cols = array_values(array_filter(['currency_code', 'exchange_rate_snapshot', 'display_amount'], fn ($c) => Schema::hasColumn('payment_transactions', $c)));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('adm_invoices', function (Blueprint $table): void {
            $cols = array_values(array_filter(['currency_code', 'exchange_rate_snapshot', 'display_amount'], fn ($c) => Schema::hasColumn('adm_invoices', $c)));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('exchange_rates', function (Blueprint $table): void {
            if (Schema::hasColumn('exchange_rates', 'currency_code')) {
                $table->dropUnique(['currency_code']);
            }
            $cols = array_values(array_filter(['currency_code', 'rate_to_idr', 'source', 'is_manual_override', 'synced_at'], fn ($c) => Schema::hasColumn('exchange_rates', $c)));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
