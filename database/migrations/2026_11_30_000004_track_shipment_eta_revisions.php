<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ops_cargo_bookings', function (Blueprint $table): void {
            $table->string('eta_source', 24)->nullable();
            $table->dateTime('eta_revised_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ops_cargo_bookings', fn (Blueprint $table) => $table->dropColumn(['eta_source', 'eta_revised_at']));
    }
};
