<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('adm_leg_payouts', function (Blueprint $table): void {
            $table->uuid('shipment_leg_id')->nullable()->change();
            $table->foreignUuid('incident_id')->nullable()->unique()->constrained('ops_incident_escalations')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('adm_leg_payouts')->whereNull('shipment_leg_id')->exists()) {
            throw new RuntimeException('Cannot roll back while field cost payouts are recorded.');
        }

        Schema::table('adm_leg_payouts', function (Blueprint $table): void {
            $table->dropForeign(['incident_id']);
            $table->dropUnique(['incident_id']);
            $table->dropColumn('incident_id');
            $table->uuid('shipment_leg_id')->nullable(false)->change();
        });
    }
};
