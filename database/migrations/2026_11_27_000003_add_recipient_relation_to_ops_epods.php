<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ops_epods', function (Blueprint $table): void {
            $table->string('recipient_relation', 24)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ops_epods', function (Blueprint $table): void {
            $table->dropColumn('recipient_relation');
        });
    }
};
