<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('adm_invoices', function (Blueprint $table): void {
            $table->boolean('awaiting_customs_review')->default(false);
            $table->timestamp('payment_window_started_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('adm_invoices', function (Blueprint $table): void {
            $table->dropColumn(['awaiting_customs_review', 'payment_window_started_at']);
        });
    }
};
