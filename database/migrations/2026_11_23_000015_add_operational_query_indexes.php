<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ops_cargo_bookings', fn (Blueprint $table) => $table->index(['cargo_status', 'created_at'], 'ops_bookings_status_created_idx'));
        Schema::table('ops_shipment_legs', function (Blueprint $table): void {
            // Assignment is anchored to the dispatch hub, including national fallback.
            $table->string('assigned_hub_id', 10)->virtualAs('from_hub_id')->nullable();
            $table->index(['assigned_hub_id', 'status'], 'ops_legs_hub_status_idx');
        });
        Schema::table('ops_fleet_telemetry', fn (Blueprint $table) => $table->index(['manifest_id', 'recorded_at'], 'ops_telemetry_manifest_time_idx'));
        Schema::table('adm_invoices', fn (Blueprint $table) => $table->index(['payment_status', 'created_at'], 'adm_invoices_status_created_idx'));
    }

    public function down(): void
    {
        Schema::table('adm_invoices', fn (Blueprint $table) => $table->dropIndex('adm_invoices_status_created_idx'));
        Schema::table('ops_fleet_telemetry', fn (Blueprint $table) => $table->dropIndex('ops_telemetry_manifest_time_idx'));
        Schema::table('ops_shipment_legs', function (Blueprint $table): void {
            $table->dropIndex('ops_legs_hub_status_idx');
            $table->dropColumn('assigned_hub_id');
        });
        Schema::table('ops_cargo_bookings', fn (Blueprint $table) => $table->dropIndex('ops_bookings_status_created_idx'));
    }
};
