<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('two_factor_reset_tokens');
        Schema::dropIfExists('user_active_sessions');

        foreach (['two_factor_secret', 'two_factor_enabled_at', 'two_factor_recovery_codes'] as $column) {
            if (Schema::hasColumn('users', $column)) {
                Schema::table('users', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->text('two_factor_secret')->nullable();
            $table->timestamp('two_factor_enabled_at')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
        });

        Schema::create('two_factor_reset_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('user_id')->index()->constrained('users')->cascadeOnDelete();
            $table->string('email')->index();
            $table->string('channel', 20)->default('EMAIL');
            $table->string('token_hash', 64)->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'used_at', 'expires_at'], 'idx_2fa_reset_lookup');
        });

        Schema::create('user_active_sessions', function (Blueprint $table): void {
            $table->string('id', 120)->primary();
            $table->foreignUuid('user_id')->index()->constrained()->cascadeOnDelete();
            $table->string('guard', 32)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('last_active_at')->index();
            $table->index(['user_id', 'last_active_at']);
        });
    }
};
