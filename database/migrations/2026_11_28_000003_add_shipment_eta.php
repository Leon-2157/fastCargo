<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ops_cargo_bookings', function (Blueprint $table) {
            $table->dateTime('original_eta_at')->nullable();
            $table->dateTime('current_eta_at')->nullable();
            $table->text('eta_reason')->nullable();
            $table->dateTime('last_known_eta_at')->nullable();
            $table->boolean('delay_notification_sent')->default(false);
        });
        Schema::table('ops_shipment_legs', function (Blueprint $table) {
            $table->unsignedInteger('estimated_duration_seconds')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ops_shipment_legs', fn (Blueprint $table) => $table->dropColumn('estimated_duration_seconds'));
        Schema::table('ops_cargo_bookings', fn (Blueprint $table) => $table->dropColumn(['original_eta_at', 'current_eta_at', 'eta_reason', 'last_known_eta_at', 'delay_notification_sent']));
    }
};
