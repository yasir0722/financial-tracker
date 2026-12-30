<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('source', 16);
            $table->string('file_disk', 64);
            $table->string('file_path', 1024);
            $table->string('original_filename');
            $table->string('mime_type', 127);
            $table->unsignedBigInteger('file_size');
            $table->char('file_sha256', 64);
            $table->timestamp('captured_at');
            $table->string('extraction_status', 24)->default('awaiting_extraction');
            $table->string('reconciliation_status', 24)->default('pending');
            $table->string('merchant')->nullable();
            $table->date('receipt_date')->nullable();
            $table->decimal('subtotal', 15, 2)->nullable();
            $table->decimal('tax_amount', 15, 2)->nullable();
            $table->decimal('discount', 15, 2)->nullable();
            $table->decimal('total_amount', 15, 2)->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('payment_method', 100)->nullable();
            $table->string('reference')->nullable();
            $table->json('line_items')->nullable();
            $table->foreignId('suggested_spending_type_id')
                ->nullable()
                ->constrained('ref_spending_types')
                ->nullOnDelete();
            $table->json('edited_fields')->nullable();
            $table->timestamp('defer_until')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->uuid('creation_idempotency_key')->nullable()->unique();
            $table->char('creation_request_hash', 64)->nullable();
            $table->timestamp('deletion_requested_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'file_sha256'], 'receipts_user_sha256_unique');
            $table->index(['user_id', 'reconciliation_status', 'receipt_date'], 'receipts_user_reconciliation_date_index');
            $table->index(['user_id', 'extraction_status'], 'receipts_user_extraction_status_index');
            $table->index(['user_id', 'merchant'], 'receipts_user_merchant_index');
            $table->index(['user_id', 'total_amount'], 'receipts_user_total_index');
        });

        Schema::create('receipt_extractions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('attempt_number');
            $table->uuid('job_key')->unique();
            $table->string('status', 16)->default('queued');
            $table->string('provider', 100)->nullable();
            $table->string('model_version', 100)->nullable();
            $table->longText('ocr_text')->nullable();
            $table->json('extracted_data')->nullable();
            $table->json('confidence')->nullable();
            $table->json('validation_issues')->nullable();
            $table->string('error_code', 100)->nullable();
            $table->string('error_summary', 1000)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['receipt_id', 'attempt_number'], 'receipt_extractions_attempt_unique');
            $table->index(['receipt_id', 'created_at'], 'receipt_extractions_receipt_created_index');
        });

        Schema::create('receipt_transaction_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('transaction_id')->unique()->constrained()->restrictOnDelete();
            $table->string('link_type', 32)->default('supporting_receipt');
            $table->timestamp('linked_at');
            $table->timestamps();
        });

        Schema::create('receipt_match_candidates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('transaction_id')->constrained()->cascadeOnDelete();
            $table->char('evidence_hash', 64);
            $table->string('state', 16);
            $table->json('evidence');
            $table->timestamp('suggested_at');
            $table->timestamp('rejected_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['receipt_id', 'transaction_id', 'evidence_hash'],
                'receipt_match_candidates_evidence_unique'
            );
            $table->index(['receipt_id', 'state'], 'receipt_match_candidates_receipt_state_index');
            $table->index('transaction_id', 'receipt_match_candidates_transaction_index');
        });

        Schema::create('telegram_receipt_deliveries', function (Blueprint $table) {
            $table->id();
            $table->string('source_key', 96);
            $table->unsignedBigInteger('event_id');
            $table->foreignId('receipt_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 16);
            $table->timestamp('lease_expires_at')->nullable();
            $table->string('error_code', 100)->nullable();
            $table->timestamps();

            $table->unique(['source_key', 'event_id'], 'telegram_receipt_deliveries_event_unique');
            $table->index('receipt_id', 'telegram_receipt_deliveries_receipt_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_receipt_deliveries');
        Schema::dropIfExists('receipt_match_candidates');
        Schema::dropIfExists('receipt_transaction_links');
        Schema::dropIfExists('receipt_extractions');
        Schema::dropIfExists('receipts');
    }
};
