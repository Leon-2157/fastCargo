<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('adm_invoices', function (Blueprint $table) {
            $table->decimal('refunded_amount', 16, 2)->nullable()->after('paid_at');
            $table->timestamp('refunded_at')->nullable()->after('refunded_amount');
            $table->string('refund_transaction_ref', 100)->nullable()->after('refunded_at');
        });

        Schema::table('adm_escrow_ledgers', function (Blueprint $table) {
            $table->decimal('refunded_amount', 16, 2)->nullable()->after('escrow_status');
            $table->decimal('demurrage_amount', 16, 2)->nullable()->after('refunded_amount');
            $table->timestamp('refunded_at')->nullable()->after('demurrage_amount');
            $table->string('refund_transaction_ref', 100)->nullable()->after('refunded_at');
        });
    }

    public function down(): void
    {
        Schema::table('adm_escrow_ledgers', function (Blueprint $table) {
            $table->dropColumn(['refunded_amount', 'demurrage_amount', 'refunded_at', 'refund_transaction_ref']);
        });

        Schema::table('adm_invoices', function (Blueprint $table) {
            $table->dropColumn(['refunded_amount', 'refunded_at', 'refund_transaction_ref']);
        });
    }
};
