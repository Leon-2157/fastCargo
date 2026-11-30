<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ops_cargo_bookings', function (Blueprint $table): void {
            $table->string('delivery_slot_preference', 24)->nullable();
            $table->timestamp('delivery_slot_confirmed_at')->nullable();
            $table->string('delivery_slot_notes', 255)->nullable();
            $table->string('recipient_email', 255)->nullable();
            $table->string('recipient_phone', 50)->nullable();
            $table->timestamp('delivery_preference_sent_at')->nullable();
        });

        Schema::create('shipment_ratings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('cargo_booking_id')->unique()->constrained('ops_cargo_bookings')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users');
            $table->string('origin_hub_id', 12)->index();
            $table->string('destination_hub_id', 12)->index();
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            $table->timestamps();
        });

        Schema::create('hub_shift_handovers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('hub_id', 10);
            $table->foreign('hub_id')->references('id')->on('ports');
            $table->foreignUuid('user_id')->constrained('users');
            $table->timestamp('shift_ended_at');
            $table->unsignedInteger('pending_legs_count');
            $table->unsignedInteger('open_manifests_count');
            $table->unsignedInteger('customs_hold_count');
            $table->text('handover_notes')->nullable();
            $table->timestamps();
            $table->index(['hub_id', 'shift_ended_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hub_shift_handovers');
        Schema::dropIfExists('shipment_ratings');
        Schema::table('ops_cargo_bookings', fn (Blueprint $table) => $table->dropColumn([
            'delivery_slot_preference', 'delivery_slot_confirmed_at', 'delivery_slot_notes',
            'recipient_email', 'recipient_phone', 'delivery_preference_sent_at',
        ]));
    }
};
