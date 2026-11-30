<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('routes', function (Blueprint $table): void {
            $table->decimal('base_rate_per_kg', 12, 2)->nullable();
            $table->unsignedInteger('estimated_transit_hours')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('routes', function (Blueprint $table): void {
            $table->dropColumn(['base_rate_per_kg', 'estimated_transit_hours']);
        });
    }
};
