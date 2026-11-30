<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('adm_escrow_ledgers', function (Blueprint $table): void {
            $table->string('refund_method', 16)->nullable();
            $table->decimal('approved_refund_amount', 16, 2)->nullable();
            $table->timestamp('refund_approved_at')->nullable();
            $table->string('refund_transfer_reference', 120)->nullable()->unique();
            $table->foreignUuid('refund_transfer_recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->index(['refund_method', 'refunded_at']);
        });
    }

    public function down(): void
    {
        Schema::table('adm_escrow_ledgers', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('refund_transfer_recorded_by');
            $table->dropUnique(['refund_transfer_reference']);
            $table->dropIndex(['refund_method', 'refunded_at']);
            $table->dropColumn(['refund_method', 'approved_refund_amount', 'refund_approved_at', 'refund_transfer_reference']);
        });
    }
};
