<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cargo_inspection_photos')) {
            Schema::create('cargo_inspection_photos', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('cargo_booking_id');
                $table->uuid('shipment_leg_id')->nullable();
                $table->uuid('uploaded_by');
                $table->enum('stage', ['RECEIVE_HUB', 'INCIDENT', 'EPOD'])->default('RECEIVE_HUB');
                $table->string('storage_path');
                $table->string('mime_type', 64);
                $table->unsignedInteger('size_bytes');
                $table->string('caption')->nullable();
                $table->timestamps();

                $table->foreign('cargo_booking_id')->references('id')->on('ops_cargo_bookings')->cascadeOnDelete();
                $table->foreign('shipment_leg_id')->references('id')->on('ops_shipment_legs')->nullOnDelete();
                $table->foreign('uploaded_by')->references('id')->on('users')->cascadeOnDelete();
                $table->index(['cargo_booking_id', 'stage'], 'idx_cargo_photos_booking_stage');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cargo_inspection_photos');
    }
};
