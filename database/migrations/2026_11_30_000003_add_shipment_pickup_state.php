<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ops_cargo_bookings', function (Blueprint $table): void {
            $table->unsignedInteger('pickup_cycle')->default(0);
            $table->timestamp('ready_for_pickup_at')->nullable();
            $table->timestamp('actual_pickup_at')->nullable();
            $table->string('packing_rejection_reason', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ops_cargo_bookings', fn (Blueprint $table) => $table->dropColumn([
            'pickup_cycle', 'ready_for_pickup_at', 'actual_pickup_at', 'packing_rejection_reason',
        ]));
    }
};
