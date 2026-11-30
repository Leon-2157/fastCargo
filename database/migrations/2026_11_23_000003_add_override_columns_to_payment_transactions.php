<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_transactions', function (Blueprint $table) {
            $table->decimal('payable_override_amount', 14, 2)->nullable()->after('amount');
            $table->json('override_meta')->nullable()->after('raw_gateway_payload');
        });
    }

    public function down(): void
    {
        Schema::table('payment_transactions', function (Blueprint $table) {
            $table->dropColumn(['payable_override_amount', 'override_meta']);
        });
    }
};
