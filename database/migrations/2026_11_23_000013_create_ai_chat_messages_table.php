<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_chat_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('role_scope', 16);
            $table->enum('sender', ['user', 'assistant']);
            $table->text('content');
            $table->unsignedInteger('latency_ms')->nullable();
            $table->timestamp('created_at', 6);
            $table->index(['user_id', 'role_scope', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_chat_messages');
    }
};
