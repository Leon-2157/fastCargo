<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Convert operator-history FKs to nullable + ON DELETE SET NULL so permanent operator deletion preserves all records.
        if (Schema::hasTable('ops_incident_escalations')) {
            Schema::table('ops_incident_escalations', function (Blueprint $table): void {
                $table->dropForeign(['reporter_operator_id']);
            });
            Schema::table('ops_incident_escalations', function (Blueprint $table): void {
                $table->uuid('reporter_operator_id')->nullable()->change();
                $table->foreign('reporter_operator_id')->references('id')->on('ops_operator_profiles')->nullOnDelete();
            });
        }

        if (Schema::hasTable('cargo_inspection_photos')) {
            Schema::table('cargo_inspection_photos', function (Blueprint $table): void {
                $table->dropForeign(['uploaded_by']);
            });
            Schema::table('cargo_inspection_photos', function (Blueprint $table): void {
                $table->uuid('uploaded_by')->nullable()->change();
                $table->foreign('uploaded_by')->references('id')->on('users')->nullOnDelete();
            });
        }

        if (Schema::hasTable('hub_shift_handovers')) {
            Schema::table('hub_shift_handovers', function (Blueprint $table): void {
                $table->dropForeign(['user_id']);
            });
            Schema::table('hub_shift_handovers', function (Blueprint $table): void {
                $table->uuid('user_id')->nullable()->change();
                $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            });
        }

        if (Schema::hasTable('booking_customs_documents')) {
            Schema::table('booking_customs_documents', function (Blueprint $table): void {
                $table->dropForeign(['uploaded_by']);
            });
            Schema::table('booking_customs_documents', function (Blueprint $table): void {
                $table->uuid('uploaded_by')->nullable()->change();
                $table->foreign('uploaded_by')->references('id')->on('users')->nullOnDelete();
            });
        }

        // 2. Migrate any existing HUB_OPERATOR references onto their country's COUNTRY_OPERATOR and remove HUB_OPERATOR accounts.
        if (Schema::hasTable('ops_operator_profiles')) {
            $countryOperators = DB::table('ops_operator_profiles')
                ->where('scope_level', 'COUNTRY_OPERATOR')
                ->whereNotNull('country_code')
                ->orderBy('created_at')
                ->get(['id', 'user_id', 'country_code']);

            $canonicalByCountry = [];
            $duplicateCountryProfileIds = [];
            foreach ($countryOperators as $row) {
                $cc = strtoupper(trim((string) $row->country_code));
                if ($cc === '') {
                    continue;
                }
                if (! isset($canonicalByCountry[$cc])) {
                    $canonicalByCountry[$cc] = $row;
                } else {
                    $duplicateCountryProfileIds[] = $row;
                }
            }

            $hubOperators = DB::table('ops_operator_profiles')
                ->where('scope_level', '!=', 'COUNTRY_OPERATOR')
                ->get(['id', 'user_id', 'country_code', 'assigned_hub_id']);

            $toRemove = $hubOperators->concat($duplicateCountryProfileIds);

            foreach ($toRemove as $legacy) {
                $cc = strtoupper(trim((string) ($legacy->country_code ?? '')));
                if ($cc === '' && ! empty($legacy->assigned_hub_id) && Schema::hasTable('ports')) {
                    $cc = strtoupper((string) DB::table('ports')->where('id', $legacy->assigned_hub_id)->value('country_code'));
                }
                $targetProfileId = $canonicalByCountry[$cc]->id ?? null;
                $targetUserId = $canonicalByCountry[$cc]->user_id ?? null;

                if (Schema::hasTable('ops_cargo_bookings')) {
                    DB::table('ops_cargo_bookings')
                        ->where('assigned_operator_id', $legacy->id)
                        ->update(['assigned_operator_id' => $targetProfileId]);
                }
                if (Schema::hasTable('ops_shipment_legs')) {
                    DB::table('ops_shipment_legs')
                        ->where('assigned_operator_id', $legacy->id)
                        ->update(['assigned_operator_id' => $targetProfileId]);
                }
                if (Schema::hasTable('ops_tracking_events')) {
                    DB::table('ops_tracking_events')
                        ->where('operator_id', $legacy->id)
                        ->update(['operator_id' => $targetProfileId]);
                }
                if (Schema::hasTable('ops_incident_escalations')) {
                    DB::table('ops_incident_escalations')
                        ->where('reporter_operator_id', $legacy->id)
                        ->update(['reporter_operator_id' => $targetProfileId]);
                }
                if (Schema::hasTable('adm_leg_payouts')) {
                    DB::table('adm_leg_payouts')
                        ->where('operator_profile_id', $legacy->id)
                        ->update(['operator_profile_id' => $targetProfileId]);
                }
                if ($legacy->user_id) {
                    if (Schema::hasTable('cargo_inspection_photos')) {
                        DB::table('cargo_inspection_photos')
                            ->where('uploaded_by', $legacy->user_id)
                            ->update(['uploaded_by' => $targetUserId]);
                    }
                    if (Schema::hasTable('hub_shift_handovers')) {
                        DB::table('hub_shift_handovers')
                            ->where('user_id', $legacy->user_id)
                            ->update(['user_id' => $targetUserId]);
                    }
                    if (Schema::hasTable('booking_customs_documents')) {
                        DB::table('booking_customs_documents')
                            ->where('uploaded_by', $legacy->user_id)
                            ->update(['uploaded_by' => $targetUserId]);
                    }
                }
            }

            $removeProfileIds = $toRemove->pluck('id')->filter()->values()->all();
            $removeUserIds = $toRemove->pluck('user_id')->filter()->unique()->values()->all();

            if ($removeProfileIds !== []) {
                DB::table('ops_operator_profiles')->whereIn('id', $removeProfileIds)->delete();
            }

            if ($removeUserIds !== []) {
                if (Schema::hasTable('model_has_roles')) {
                    DB::table('model_has_roles')->whereIn('model_id', $removeUserIds)->delete();
                }
                if (Schema::hasTable('model_has_permissions')) {
                    DB::table('model_has_permissions')->whereIn('model_id', $removeUserIds)->delete();
                }
                DB::table('users')
                    ->whereIn('id', $removeUserIds)
                    ->where('user_type', 'OPERATOR_USER')
                    ->delete();
            }

            // Normalize remaining operator profiles to unified Country Operator model.
            DB::table('ops_operator_profiles')->update([
                'scope_level' => 'COUNTRY_OPERATOR',
                'assigned_hub_id' => null,
                'role_tier' => 'OPERATOR_INTERNATIONAL',
            ]);

            $remaining = DB::table('ops_operator_profiles')->get(['id', 'country_code']);
            foreach ($remaining as $row) {
                $upper = strtoupper(trim((string) ($row->country_code ?? '')));
                if ($upper !== '' && $upper !== $row->country_code) {
                    DB::table('ops_operator_profiles')->where('id', $row->id)->update(['country_code' => $upper]);
                }
            }

            Schema::table('ops_operator_profiles', function (Blueprint $table): void {
                $table->unique('country_code', 'uq_ops_operator_profiles_country_code');
            });
        }

        if (Schema::hasTable('adm_operator_invitations')) {
            DB::table('adm_operator_invitations')->update([
                'assigned_scope_level' => 'COUNTRY_OPERATOR',
                'assigned_hub_id' => null,
                'assigned_role_tier' => 'OPERATOR_INTERNATIONAL',
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ops_operator_profiles')) {
            Schema::table('ops_operator_profiles', function (Blueprint $table): void {
                $table->dropUnique('uq_ops_operator_profiles_country_code');
            });
        }

        if (Schema::hasTable('ops_incident_escalations')) {
            Schema::table('ops_incident_escalations', function (Blueprint $table): void {
                $table->dropForeign(['reporter_operator_id']);
                $table->foreign('reporter_operator_id')->references('id')->on('ops_operator_profiles');
            });
        }

        if (Schema::hasTable('cargo_inspection_photos')) {
            Schema::table('cargo_inspection_photos', function (Blueprint $table): void {
                $table->dropForeign(['uploaded_by']);
                $table->foreign('uploaded_by')->references('id')->on('users')->cascadeOnDelete();
            });
        }

        if (Schema::hasTable('hub_shift_handovers')) {
            Schema::table('hub_shift_handovers', function (Blueprint $table): void {
                $table->dropForeign(['user_id']);
                $table->foreign('user_id')->references('id')->on('users');
            });
        }

        if (Schema::hasTable('booking_customs_documents')) {
            Schema::table('booking_customs_documents', function (Blueprint $table): void {
                $table->dropForeign(['uploaded_by']);
                $table->foreign('uploaded_by')->references('id')->on('users');
            });
        }
    }
};
