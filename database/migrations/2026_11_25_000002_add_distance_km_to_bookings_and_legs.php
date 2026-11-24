<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = [
        'ops_cargo_bookings' => ['total_distance_km', 'total_volume_cbm'],
        'ops_shipment_legs' => ['distance_km', 'transport_mode'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => [$column, $after]) {
            if (! Schema::hasColumn($table, $column)) {
                Schema::table($table, fn (Blueprint $t) => $t->decimal($column, 10, 2)->nullable()->after($after));
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => [$column]) {
            if (Schema::hasColumn($table, $column)) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn($column));
            }
        }
    }
};
