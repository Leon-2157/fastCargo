<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ops_shipment_legs', function (Blueprint $table) {
            $table->timestamp('telemetry_started_at')->nullable()->after('departed_at');
            $table->unsignedInteger('telemetry_duration_ms')->nullable()->after('telemetry_started_at');
        });
    }

    public function down(): void
    {
        Schema::table('ops_shipment_legs', function (Blueprint $table) {
            $table->dropColumn(['telemetry_started_at', 'telemetry_duration_ms']);
        });
    }
};
