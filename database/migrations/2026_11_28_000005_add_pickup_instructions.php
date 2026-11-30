<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ops_cargo_bookings', fn (Blueprint $table) => $table->string('pickup_instructions', 500)->nullable());
    }

    public function down(): void
    {
        Schema::table('ops_cargo_bookings', fn (Blueprint $table) => $table->dropColumn('pickup_instructions'));
    }
};
