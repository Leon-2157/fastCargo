<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->text('two_factor_recovery_codes')->nullable();
        });
        Schema::create('user_active_sessions', function (Blueprint $table): void {
            $table->string('id', 120)->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->ipAddress('ip_address')->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('last_active_at');
            $table->index(['user_id', 'last_active_at']);
            $table->index('last_active_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_active_sessions');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('two_factor_recovery_codes'));
    }
};
