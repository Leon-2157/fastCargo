<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ops_incident_escalations', function (Blueprint $table) {
            $table->string('severity', 10)->nullable();
            $table->string('handling_status', 16)->default('OPEN')->index();
            $table->dateTime('detected_at')->nullable();
            $table->dateTime('resolved_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ops_incident_escalations', function (Blueprint $table) {
            $table->dropIndex(['handling_status']);
            $table->dropColumn(['severity', 'handling_status', 'detected_at', 'resolved_at']);
        });
    }
};
