<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ops_cargo_bookings', function (Blueprint $table) {
            $table->dropForeign(['route_id']);
            $table->uuid('route_id')->nullable()->change();
            $table->foreign('route_id')->references('id')->on('routes')->nullOnDelete();

            $table->string('service_tier', 20)->default('REGULAR')->after('booking_type');
            $table->text('origin_address')->nullable()->after('service_tier');
            $table->decimal('origin_lat', 10, 7)->nullable()->after('origin_address');
            $table->decimal('origin_lng', 10, 7)->nullable()->after('origin_lat');
            $table->string('origin_hub_id', 10)->nullable()->after('origin_lng');
            $table->text('destination_address')->nullable()->after('origin_hub_id');
            $table->decimal('destination_lat', 10, 7)->nullable()->after('destination_address');
            $table->decimal('destination_lng', 10, 7)->nullable()->after('destination_lat');
            $table->string('destination_hub_id', 10)->nullable()->after('destination_lat');
            $table->timestamp('pre_alert_sent_at')->nullable()->after('assigned_operator_id');

            $table->foreign('origin_hub_id')->references('id')->on('ports')->nullOnDelete();
            $table->foreign('destination_hub_id')->references('id')->on('ports')->nullOnDelete();
            $table->index('service_tier', 'idx_ops_cargo_service_tier');
            $table->index('origin_hub_id', 'idx_ops_cargo_origin_hub');
            $table->index('destination_hub_id', 'idx_ops_cargo_dest_hub');
        });

        // Backfill origin_hub_id & destination_hub_id from legacy routes where available.
        DB::statement('
            UPDATE ops_cargo_bookings b
            INNER JOIN routes r ON r.id = b.route_id
            SET b.origin_hub_id = r.origin_port_id,
                b.destination_hub_id = r.destination_port_id
            WHERE b.origin_hub_id IS NULL OR b.destination_hub_id IS NULL
        ');

        Schema::create('ops_shipment_legs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('cargo_booking_id');
            $table->unsignedTinyInteger('sequence_order');
            $table->string('leg_type', 35);
            $table->string('from_hub_id', 10)->nullable();
            $table->string('to_hub_id', 10)->nullable();
            $table->string('transport_mode', 20);
            $table->uuid('manifest_id')->nullable();
            $table->uuid('assigned_operator_id')->nullable();
            $table->decimal('leg_fee_idr', 14, 2)->default(0);
            $table->string('customs_type', 25)->nullable();
            $table->timestamp('customs_cleared_at')->nullable();
            $table->string('status', 30)->default('PENDING');
            $table->timestamp('departed_at')->nullable();
            $table->timestamp('arrived_at')->nullable();
            $table->timestamp('handed_over_at')->nullable();
            $table->timestamps();

            $table->foreign('cargo_booking_id')->references('id')->on('ops_cargo_bookings')->onDelete('cascade');
            $table->foreign('from_hub_id')->references('id')->on('ports')->nullOnDelete();
            $table->foreign('to_hub_id')->references('id')->on('ports')->nullOnDelete();
            $table->foreign('manifest_id')->references('id')->on('ops_manifests')->nullOnDelete();
            $table->foreign('assigned_operator_id')->references('id')->on('ops_operator_profiles')->nullOnDelete();

            $table->index(['cargo_booking_id', 'sequence_order'], 'idx_ops_legs_booking_seq');
            $table->index(['from_hub_id', 'to_hub_id', 'status'], 'idx_ops_legs_corridor_status');
            $table->index(['assigned_operator_id', 'status'], 'idx_ops_legs_operator_status');
        });

        Schema::table('ops_manifest_items', function (Blueprint $table) {
            $table->uuid('shipment_leg_id')->nullable()->after('cargo_booking_id');
            $table->foreign('shipment_leg_id')->references('id')->on('ops_shipment_legs')->nullOnDelete();
            $table->index('shipment_leg_id', 'idx_ops_manifest_items_leg');
        });

        Schema::create('adm_leg_payouts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('cargo_booking_id');
            $table->uuid('shipment_leg_id')->unique();
            $table->uuid('operator_profile_id')->nullable();
            $table->decimal('payout_amount_idr', 14, 2);
            $table->decimal('weight_ratio', 8, 6)->default(0);
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();

            $table->foreign('cargo_booking_id')->references('id')->on('ops_cargo_bookings')->onDelete('cascade');
            $table->foreign('shipment_leg_id')->references('id')->on('ops_shipment_legs')->onDelete('cascade');
            $table->foreign('operator_profile_id')->references('id')->on('ops_operator_profiles')->nullOnDelete();
            $table->index('cargo_booking_id', 'idx_adm_leg_payouts_booking');
            $table->index('operator_profile_id', 'idx_adm_leg_payouts_operator');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('adm_leg_payouts');

        Schema::table('ops_manifest_items', function (Blueprint $table) {
            $table->dropForeign(['shipment_leg_id']);
            $table->dropIndex('idx_ops_manifest_items_leg');
            $table->dropColumn('shipment_leg_id');
        });

        Schema::dropIfExists('ops_shipment_legs');

        Schema::table('ops_cargo_bookings', function (Blueprint $table) {
            $table->dropForeign(['origin_hub_id']);
            $table->dropForeign(['destination_hub_id']);
            $table->dropIndex('idx_ops_cargo_service_tier');
            $table->dropIndex('idx_ops_cargo_origin_hub');
            $table->dropIndex('idx_ops_cargo_dest_hub');
            $table->dropColumn([
                'service_tier',
                'origin_address',
                'origin_lat',
                'origin_lng',
                'origin_hub_id',
                'destination_address',
                'destination_lat',
                'destination_lng',
                'destination_hub_id',
                'pre_alert_sent_at',
            ]);
        });
    }
};
