<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ports', function (Blueprint $table): void {
            $table->string('hub_tier', 30)->default('LOCAL_HUB')->after('port_type');
            $table->string('parent_hub_id', 10)->nullable()->after('hub_tier');
            $table->string('parent_sea_gateway_id', 10)->nullable()->after('parent_hub_id');
            $table->string('parent_air_gateway_id', 10)->nullable()->after('parent_sea_gateway_id');
            $table->string('parent_land_gateway_id', 10)->nullable()->after('parent_air_gateway_id');
            $table->decimal('service_radius_km', 6, 2)->default(50.00)->after('longitude');
            $table->string('approval_status', 20)->default('APPROVED')->after('service_radius_km');
            $table->boolean('is_active')->default(true)->after('approval_status');
            $table->uuid('proposed_by_user_id')->nullable()->after('is_active');
            $table->uuid('approved_by_user_id')->nullable()->after('proposed_by_user_id');

            $table->index(['country_code', 'hub_tier', 'is_active'], 'idx_ports_country_tier_active');
            $table->index('approval_status', 'idx_ports_approval_status');

            $table->foreign('parent_hub_id')->references('id')->on('ports')->onDelete('set null');
            $table->foreign('parent_sea_gateway_id')->references('id')->on('ports')->onDelete('set null');
            $table->foreign('parent_air_gateway_id')->references('id')->on('ports')->onDelete('set null');
            $table->foreign('parent_land_gateway_id')->references('id')->on('ports')->onDelete('set null');
            $table->foreign('proposed_by_user_id')->references('id')->on('users')->onDelete('set null');
            $table->foreign('approved_by_user_id')->references('id')->on('users')->onDelete('set null');
        });

        // Classify existing ports into GATEWAY / PROVINCIAL_HUB / LOCAL_HUB topology.
        if (DB::table('ports')->exists()) {
            DB::table('ports')
                ->whereIn('port_type', ['SEAPORT', 'AIRPORT'])
                ->update(['hub_tier' => 'GATEWAY', 'service_radius_km' => 80.00]);

            DB::table('ports')
                ->where('port_type', 'LAND_HUB')
                ->where('id', 'like', 'LH%')
                ->update(['hub_tier' => 'PROVINCIAL_HUB', 'service_radius_km' => 60.00]);

            DB::table('ports')
                ->where('port_type', 'LAND_HUB')
                ->where('id', 'like', 'WH%')
                ->update(['hub_tier' => 'LOCAL_HUB', 'service_radius_km' => 35.00]);
        }

        Schema::table('ops_operator_profiles', function (Blueprint $table): void {
            $table->dropForeign(['assigned_hub_id']);
        });

        Schema::table('ops_operator_profiles', function (Blueprint $table): void {
            $table->string('scope_level', 30)->default('HUB_OPERATOR')->after('employee_id');
            $table->string('country_code', 5)->nullable()->after('scope_level');
            $table->string('assigned_hub_id', 10)->nullable()->change();

            $table->index(['scope_level', 'country_code'], 'idx_ops_operator_scope_country');
            $table->index('country_code', 'idx_ops_operator_country');
            $table->foreign('assigned_hub_id')->references('id')->on('ports')->onDelete('set null');
        });

        // Backfill existing hub operators with their assigned hub's country code.
        $profiles = DB::table('ops_operator_profiles')->get(['id', 'assigned_hub_id']);
        if ($profiles->isNotEmpty()) {
            $portCountries = DB::table('ports')->pluck('country_code', 'id');
            foreach ($profiles as $profile) {
                $cc = $profile->assigned_hub_id ? ($portCountries[$profile->assigned_hub_id] ?? 'ID') : 'ID';
                DB::table('ops_operator_profiles')
                    ->where('id', $profile->id)
                    ->update([
                        'scope_level' => 'HUB_OPERATOR',
                        'country_code' => strtoupper((string) $cc),
                    ]);
            }
        }

        Schema::table('adm_operator_invitations', function (Blueprint $table): void {
            $table->string('assigned_scope_level', 30)->default('HUB_OPERATOR')->after('status');
            $table->string('assigned_country_code', 5)->nullable()->after('assigned_scope_level');
            $table->uuid('proposed_by_user_id')->nullable()->after('invited_by_admin_id');

            $table->foreign('proposed_by_user_id')->references('id')->on('users')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::table('adm_operator_invitations', function (Blueprint $table): void {
            $table->dropForeign(['proposed_by_user_id']);
            $table->dropColumn(['assigned_scope_level', 'assigned_country_code', 'proposed_by_user_id']);
        });

        Schema::table('ops_operator_profiles', function (Blueprint $table): void {
            $table->dropForeign(['assigned_hub_id']);
            $table->dropIndex('idx_ops_operator_scope_country');
            $table->dropIndex('idx_ops_operator_country');
            $table->dropColumn(['scope_level', 'country_code']);
        });

        $fallbackHubId = DB::table('ports')->value('id');
        if ($fallbackHubId !== null) {
            DB::table('ops_operator_profiles')
                ->whereNull('assigned_hub_id')
                ->update(['assigned_hub_id' => $fallbackHubId]);
        }

        Schema::table('ops_operator_profiles', function (Blueprint $table): void {
            $table->string('assigned_hub_id', 10)->nullable(false)->change();
            $table->foreign('assigned_hub_id')->references('id')->on('ports');
        });

        Schema::table('ports', function (Blueprint $table): void {
            $table->dropForeign(['parent_hub_id']);
            $table->dropForeign(['parent_sea_gateway_id']);
            $table->dropForeign(['parent_air_gateway_id']);
            $table->dropForeign(['parent_land_gateway_id']);
            $table->dropForeign(['proposed_by_user_id']);
            $table->dropForeign(['approved_by_user_id']);
            $table->dropIndex('idx_ports_country_tier_active');
            $table->dropIndex('idx_ports_approval_status');
            $table->dropColumn([
                'hub_tier',
                'parent_hub_id',
                'parent_sea_gateway_id',
                'parent_air_gateway_id',
                'parent_land_gateway_id',
                'service_radius_km',
                'approval_status',
                'is_active',
                'proposed_by_user_id',
                'approved_by_user_id',
            ]);
        });
    }
};
