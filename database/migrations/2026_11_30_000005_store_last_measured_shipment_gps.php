<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ops_cargo_bookings', function (Blueprint $table): void {
            $table->unsignedBigInteger('last_gps_measured_at_ms')->nullable();
            $table->decimal('last_gps_latitude', 10, 7)->nullable();
            $table->decimal('last_gps_longitude', 10, 7)->nullable();
        });

        Schema::table('ops_fleet_telemetry', function (Blueprint $table): void {
            $table->unsignedBigInteger('measured_at_ms')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ops_fleet_telemetry', fn (Blueprint $table) => $table->dropColumn('measured_at_ms'));
        Schema::table('ops_cargo_bookings', fn (Blueprint $table) => $table->dropColumn([
            'last_gps_measured_at_ms', 'last_gps_latitude', 'last_gps_longitude',
        ]));
    }
};
