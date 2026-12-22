<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('adm_invoices', function (Blueprint $table): void {
            $table->decimal('rounding_adjustment_idr', 4, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('adm_invoices', function (Blueprint $table): void {
            $table->dropColumn('rounding_adjustment_idr');
        });
    }
};
