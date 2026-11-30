<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('carriers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 20)->unique();
            $table->string('name', 150);
            $table->timestamps();
        });
        Schema::table('ops_cargo_bookings', function (Blueprint $table) {
            $table->foreignUuid('carrier_id')->nullable()->constrained('carriers')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ops_cargo_bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('carrier_id');
        });
        Schema::dropIfExists('carriers');
    }
};
