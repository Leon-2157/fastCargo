<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('adm_leg_payouts', function (Blueprint $table): void {
            $table->string('disbursement_reference', 120)->nullable();
            $table->timestamp('disbursed_at')->nullable();
            $table->text('disbursement_notes')->nullable();
            $table->foreignUuid('disbursed_by')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::table('ops_operator_profiles', function (Blueprint $table): void {
            $table->text('payout_account')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ops_operator_profiles', function (Blueprint $table): void {
            $table->dropColumn('payout_account');
        });
        Schema::table('adm_leg_payouts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('disbursed_by');
            $table->dropColumn(['disbursement_reference', 'disbursed_at', 'disbursement_notes']);
        });
    }
};
