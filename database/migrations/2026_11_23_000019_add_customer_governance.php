<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promo_codes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 32)->unique();
            $table->enum('discount_type', ['PERCENT', 'FIXED_IDR']);
            $table->decimal('discount_value', 12, 2);
            $table->decimal('max_discount_idr', 12, 2)->nullable();
            $table->decimal('min_order_idr', 12, 2)->default(0);
            $table->string('service_tier', 16)->nullable();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('customer_credit_ledgers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users');
            $table->uuid('cargo_booking_id')->nullable()->index();
            $table->enum('entry_type', ['REFUND_CREDIT', 'CHECKOUT_DEBIT', 'ADMIN_ADJUSTMENT']);
            $table->decimal('amount_idr', 14, 2);
            $table->decimal('balance_after_idr', 14, 2);
            $table->string('description');
            $table->timestamps();
        });

        Schema::table('adm_invoices', function (Blueprint $table): void {
            $table->string('promo_code', 32)->nullable();
            $table->decimal('promo_discount_idr', 14, 2)->default(0);
            $table->decimal('credit_used_idr', 14, 2)->default(0);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->decimal('credit_balance_idr', 14, 2)->default(0);
            $table->timestamp('consent_accepted_at')->nullable();
            $table->timestamp('anonymized_at')->nullable();
            $table->timestamp('onboarding_completed_at')->nullable();
        });

        Schema::create('knowledge_articles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('slug')->unique();
            $table->string('category', 32);
            $table->string('title');
            $table->longText('body_markdown');
            $table->string('locale', 4)->default('en');
            $table->boolean('is_published')->default(true);
            $table->timestamps();
        });

        Schema::create('system_announcements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('title');
            $table->text('message');
            $table->enum('severity', ['INFO', 'WARNING', 'CRITICAL']);
            $table->enum('target_audience', ['ALL', 'LANDING', 'CUSTOMER', 'OPERATOR']);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignUuid('created_by')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_announcements');
        Schema::dropIfExists('knowledge_articles');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn([
            'credit_balance_idr', 'consent_accepted_at', 'anonymized_at', 'onboarding_completed_at',
        ]));
        Schema::table('adm_invoices', fn (Blueprint $table) => $table->dropColumn(['promo_code', 'promo_discount_idr', 'credit_used_idr']));
        Schema::dropIfExists('customer_credit_ledgers');
        Schema::dropIfExists('promo_codes');
    }
};
