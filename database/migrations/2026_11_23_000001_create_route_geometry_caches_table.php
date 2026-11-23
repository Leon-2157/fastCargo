<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('route_geometry_caches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('cache_key', 128)->unique();
            $table->string('transport_mode', 16);
            $table->string('provider', 24);
            $table->longText('coordinates_json');
            $table->decimal('distance_km', 10, 2)->nullable();
            $table->timestamps();

            $table->index('transport_mode', 'idx_route_geom_mode');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('route_geometry_caches');
    }
};
