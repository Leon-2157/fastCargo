<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_customs_documents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('cargo_booking_id')->constrained('ops_cargo_bookings')->cascadeOnDelete();
            $table->foreignUuid('uploaded_by')->constrained('users');
            $table->enum('document_type', ['PACKING_LIST', 'COO_ATIGA', 'MSDS', 'QUARANTINE', 'OTHER']);
            $table->string('storage_path');
            $table->string('original_name');
            $table->string('mime_type');
            $table->unsignedInteger('size_bytes');
            $table->enum('verification_status', ['PENDING', 'VERIFIED', 'REVISION_REQUIRED'])->default('PENDING');
            $table->text('reviewer_notes')->nullable();
            $table->foreignUuid('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('compliance_rules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('hs_code_prefix', 16)->nullable();
            $table->string('keyword', 100)->nullable();
            $table->string('transport_mode', 16)->nullable();
            $table->string('country_code', 4)->nullable();
            $table->enum('action', ['BLOCK', 'WARN_REQUIRE_DOC']);
            $table->string('required_doc_type', 32)->nullable();
            $table->text('reason');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('country_tax_profiles', function (Blueprint $table): void {
            $table->char('country_code', 2)->primary();
            $table->decimal('vat_gst_rate_pct', 5, 2);
            $table->decimal('default_duty_rate_pct', 5, 2);
            $table->decimal('de_minimis_usd', 10, 2);
            $table->decimal('atiga_preferential_duty_pct', 5, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::table('ops_shipment_legs', function (Blueprint $table): void {
            $table->string('customs_status', 24)->default('PENDING');
            $table->string('customs_reference', 100)->nullable();
            $table->text('customs_notes')->nullable();
            $table->timestamp('sla_paused_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ops_shipment_legs', fn (Blueprint $table) => $table->dropColumn([
            'customs_status', 'customs_reference', 'customs_notes', 'sla_paused_at',
        ]));
        Schema::dropIfExists('country_tax_profiles');
        Schema::dropIfExists('compliance_rules');
        Schema::dropIfExists('booking_customs_documents');
    }
};
