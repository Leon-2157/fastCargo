<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ops_incident_escalations', function (Blueprint $table): void {
            $table->string('reported_by_role', 12)->default('OPERATOR');
            $table->string('claim_category', 20)->nullable();
            $table->text('claim_description')->nullable();
            $table->uuid('reporter_operator_id')->nullable()->change();
        });
        Schema::table('cargo_inspection_photos', function (Blueprint $table): void {
            $table->foreignUuid('incident_escalation_id')->nullable()->constrained('ops_incident_escalations')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Preserve customer reports and their nullable reporter on rollback.
        if (DB::table('ops_incident_escalations')->whereNull('reporter_operator_id')->exists()) {
            throw new RuntimeException('Archive customer claims before rolling back their schema.');
        }

        Schema::table('cargo_inspection_photos', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('incident_escalation_id');
        });
        Schema::table('ops_incident_escalations', function (Blueprint $table): void {
            $table->uuid('reporter_operator_id')->nullable(false)->change();
            $table->dropColumn(['reported_by_role', 'claim_category', 'claim_description']);
        });
    }
};
