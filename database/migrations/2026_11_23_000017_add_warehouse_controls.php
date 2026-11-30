<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ops_manifests', function (Blueprint $table): void {
            $table->decimal('max_weight_kg', 10, 2)->default(10000);
            $table->decimal('max_volume_cbm', 10, 2)->default(33);
            $table->string('segregation_type', 24)->default('GENERAL');
            $table->string('transport_mode', 16)->nullable();
            $table->timestamp('cut_off_at')->nullable();
            $table->timestamp('scheduled_etd')->nullable();
            $table->timestamp('scheduled_eta')->nullable();
            $table->string('iso_container_number', 24)->nullable();
            $table->string('origin_seal_number', 48)->nullable();
            $table->string('arrival_seal_number', 48)->nullable();
            $table->string('seal_status', 24)->default('UNSEALED');
        });

        Schema::table('ops_shipment_legs', fn (Blueprint $table) => $table->timestamp('arrived_at_hub_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('ops_shipment_legs', fn (Blueprint $table) => $table->dropColumn('arrived_at_hub_at'));
        Schema::table('ops_manifests', fn (Blueprint $table) => $table->dropColumn([
            'max_weight_kg', 'max_volume_cbm', 'segregation_type', 'transport_mode', 'cut_off_at',
            'scheduled_etd', 'scheduled_eta', 'iso_container_number', 'origin_seal_number',
            'arrival_seal_number', 'seal_status',
        ]));
    }
};
