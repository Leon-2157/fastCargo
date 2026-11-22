<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('adm_invoices', 'user_id')) {
            Schema::table('adm_invoices', function (Blueprint $table): void {
                $table->uuid('user_id')->nullable()->after('invoice_number');
                $table->index('user_id', 'idx_adm_invoices_user');
            });
        }

        // Backfill invoice ownership directly to users before dropping companies.
        if (Schema::hasTable('companies') && Schema::hasColumn('adm_invoices', 'company_id')) {
            DB::table('adm_invoices')
                ->whereNull('user_id')
                ->whereNotNull('company_id')
                ->orderBy('id')
                ->chunk(200, function ($invoices): void {
                    $companyOwners = DB::table('companies')
                        ->whereIn('id', $invoices->pluck('company_id')->filter()->unique()->all())
                        ->pluck('user_id', 'id');

                    foreach ($invoices as $invoice) {
                        $ownerId = $companyOwners[$invoice->company_id] ?? null;
                        if ($ownerId !== null) {
                            DB::table('adm_invoices')
                                ->where('id', $invoice->id)
                                ->update(['user_id' => $ownerId]);
                        }
                    }
                });
        }

        if (Schema::hasColumn('adm_invoices', 'cargo_booking_id')) {
            DB::table('adm_invoices')
                ->whereNull('user_id')
                ->whereNotNull('cargo_booking_id')
                ->orderBy('id')
                ->chunk(200, function ($invoices): void {
                    $shippers = DB::table('ops_cargo_bookings')
                        ->whereIn('id', $invoices->pluck('cargo_booking_id')->filter()->unique()->all())
                        ->pluck('shipper_id', 'id');

                    foreach ($invoices as $invoice) {
                        $shipperId = $shippers[$invoice->cargo_booking_id] ?? null;
                        if ($shipperId !== null) {
                            DB::table('adm_invoices')
                                ->where('id', $invoice->id)
                                ->update(['user_id' => $shipperId]);
                        }
                    }
                });
        }

        if (! DB::table('adm_invoices')->whereNull('user_id')->exists()) {
            Schema::table('adm_invoices', function (Blueprint $table): void {
                $table->uuid('user_id')->nullable(false)->change();
            });
        }

        Schema::table('adm_invoices', function (Blueprint $table): void {
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
        });

        DB::table('users')
            ->whereIn('user_type', ['CORPORATE_USER', 'CORPORATE_CUSTOMER'])
            ->update(['user_type' => 'RETAIL_CUSTOMER']);

        DB::table('ops_cargo_bookings')
            ->whereIn('booking_type', ['CORPORATE_FCL', 'CHARTER_TRUCK'])
            ->update(['booking_type' => 'RETAIL_LCL']);

        if (Schema::hasTable('addresses')) {
            DB::table('addresses')
                ->where('type', 'company')
                ->update(['type' => 'warehouse']);
        }

        if (Schema::hasTable('roles') && Schema::hasTable('model_has_roles')) {
            $corporateRoleId = DB::table('roles')
                ->where('name', 'corporate_user')
                ->where('guard_name', 'customer')
                ->value('id');

            if ($corporateRoleId !== null) {
                $retailRoleId = DB::table('roles')
                    ->where('name', 'retail_customer')
                    ->where('guard_name', 'customer')
                    ->value('id');

                if ($retailRoleId !== null) {
                    $assignments = DB::table('model_has_roles')
                        ->where('role_id', $corporateRoleId)
                        ->get();

                    foreach ($assignments as $assignment) {
                        $exists = DB::table('model_has_roles')
                            ->where('role_id', $retailRoleId)
                            ->where('model_type', $assignment->model_type)
                            ->where('model_id', $assignment->model_id)
                            ->exists();

                        if (! $exists) {
                            DB::table('model_has_roles')->insert([
                                'role_id' => $retailRoleId,
                                'model_type' => $assignment->model_type,
                                'model_id' => $assignment->model_id,
                            ]);
                        }
                    }
                }

                DB::table('model_has_roles')->where('role_id', $corporateRoleId)->delete();
                DB::table('roles')->where('id', $corporateRoleId)->delete();
            }
        }

        if (Schema::hasColumn('ops_cargo_bookings', 'company_id')) {
            Schema::table('ops_cargo_bookings', function (Blueprint $table): void {
                $table->dropForeign(['company_id']);
                $table->dropColumn('company_id');
            });
        }

        if (Schema::hasColumn('adm_invoices', 'company_id')) {
            Schema::table('adm_invoices', function (Blueprint $table): void {
                $table->dropForeign(['company_id']);
                $table->dropIndex('idx_adm_invoices_company');
                $table->dropColumn('company_id');
            });
        }

        Schema::dropIfExists('adm_corporate_credits');
        Schema::dropIfExists('companies');

        $columnsToDrop = array_values(array_filter(
            ['kyc_aml_status', 'business_type'],
            fn (string $column): bool => Schema::hasColumn('users', $column)
        ));

        if ($columnsToDrop !== []) {
            Schema::table('users', function (Blueprint $table) use ($columnsToDrop): void {
                $table->dropColumn($columnsToDrop);
            });
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'kyc_aml_status')) {
                $table->string('kyc_aml_status', 50)->default('UNVERIFIED')->after('nik');
            }
            if (! Schema::hasColumn('users', 'business_type')) {
                $table->string('business_type', 50)->nullable()->after('ktp_file_url');
            }
        });

        if (! Schema::hasTable('companies')) {
            Schema::create('companies', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('user_id');
                $table->string('company_name');
                $table->string('nib', 50)->unique()->nullable();
                $table->string('npwp', 50)->unique()->nullable();
                $table->text('company_address')->nullable();
                $table->string('pic_name')->nullable();
                $table->string('pic_phone', 50)->nullable();
                $table->string('email')->nullable();
                $table->string('industry', 100)->nullable();
                $table->timestamps();

                $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
                $table->index('user_id', 'idx_companies_user_id');
            });
        }

        if (! Schema::hasTable('adm_corporate_credits')) {
            Schema::create('adm_corporate_credits', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('company_id')->unique();
                $table->decimal('credit_limit_amount', 16, 2)->default(0);
                $table->decimal('used_credit_amount', 16, 2)->default(0);
                $table->integer('top_days')->default(30);
                $table->string('kyc_status', 50)->default('PENDING_VERIFICATION');
                $table->string('bank_guarantee_ref', 100)->nullable();
                $table->string('debt_enforcement_stage', 50)->default('HEALTHY');
                $table->uuid('verified_by_admin_id')->nullable();
                $table->timestamps();

                $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
                $table->foreign('verified_by_admin_id')->references('id')->on('users')->onDelete('set null');
            });
        }

        if (! Schema::hasColumn('ops_cargo_bookings', 'company_id')) {
            Schema::table('ops_cargo_bookings', function (Blueprint $table): void {
                $table->uuid('company_id')->nullable()->after('shipper_id');
                $table->foreign('company_id')->references('id')->on('companies')->onDelete('set null');
            });
        }

        if (! Schema::hasColumn('adm_invoices', 'company_id')) {
            Schema::table('adm_invoices', function (Blueprint $table): void {
                $table->uuid('company_id')->nullable()->after('invoice_number');
                $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
                $table->index('company_id', 'idx_adm_invoices_company');
            });
        }

        if (Schema::hasColumn('adm_invoices', 'user_id')) {
            Schema::table('adm_invoices', function (Blueprint $table): void {
                $table->dropForeign(['user_id']);
                $table->dropIndex('idx_adm_invoices_user');
                $table->dropColumn('user_id');
            });
        }
    }
};
