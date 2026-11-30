<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ops_shipment_legs', function (Blueprint $table): void {
            if (! Schema::hasColumn('ops_shipment_legs', 'sla_due_at')) {
                $table->timestamp('sla_due_at')->nullable()->after('handed_over_at');
            }
            if (! Schema::hasColumn('ops_shipment_legs', 'sla_status')) {
                $table->string('sla_status', 16)->default('ON_TRACK')->after('sla_due_at');
            }
            if (! Schema::hasColumn('ops_shipment_legs', 'sla_escalated_at')) {
                $table->timestamp('sla_escalated_at')->nullable()->after('sla_status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ops_shipment_legs', function (Blueprint $table): void {
            $cols = array_values(array_filter(
                ['sla_due_at', 'sla_status', 'sla_escalated_at'],
                fn (string $col): bool => Schema::hasColumn('ops_shipment_legs', $col)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
