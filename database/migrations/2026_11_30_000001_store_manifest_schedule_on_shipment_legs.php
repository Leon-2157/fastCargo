<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ops_shipment_legs', function (Blueprint $table) {
            $table->dateTime('original_expected_departure_at')->nullable();
            $table->dateTime('expected_departure_at')->nullable();
            $table->dateTime('scheduled_arrival_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ops_shipment_legs', fn (Blueprint $table) => $table->dropColumn([
            'original_expected_departure_at', 'expected_departure_at', 'scheduled_arrival_at',
        ]));
    }
};
