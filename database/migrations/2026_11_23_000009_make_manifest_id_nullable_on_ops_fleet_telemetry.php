<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ops_fleet_telemetry', function (Blueprint $table) {
            $table->dropForeign(['manifest_id']);
            $table->uuid('manifest_id')->nullable()->change();
            $table->foreign('manifest_id')->references('id')->on('ops_manifests')->nullOnDelete();
        });
    }

    public function down(): void
    {
        DB::table('ops_fleet_telemetry')->whereNull('manifest_id')->delete();

        Schema::table('ops_fleet_telemetry', function (Blueprint $table) {
            $table->dropForeign(['manifest_id']);
            $table->uuid('manifest_id')->nullable(false)->change();
            $table->foreign('manifest_id')->references('id')->on('ops_manifests')->cascadeOnDelete();
        });
    }
};
