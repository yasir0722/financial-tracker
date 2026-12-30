<?php

namespace App\Services;

use App\Jobs\ProcessReceiptExtraction;
use App\Models\Receipt;
use App\Models\ReceiptExtraction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ReceiptProcessingService
{
    public function queueExtraction(Receipt $receipt, bool $force = false): ReceiptExtraction
    {
        [$attempt, $shouldDispatch] = DB::transaction(function () use ($receipt, $force) {
            $lockedReceipt = Receipt::whereKey($receipt->id)->lockForUpdate()->firstOrFail();

            if ($lockedReceipt->isDeletionRequested()) {
                throw new RuntimeException('This receipt is being deleted and cannot be processed.');
            }

            if ($force && $lockedReceipt->extraction_status !== Receipt::EXTRACTION_FAILED) {
                throw new RuntimeException('Only a failed extraction can be manually retried.');
            }

            if (in_array($lockedReceipt->reconciliation_status, [
                Receipt::RECONCILIATION_LINKED_EXISTING,
                Receipt::RECONCILIATION_TRANSACTION_CREATED,
                Receipt::RECONCILIATION_IGNORED,
            ], true)) {
                throw new RuntimeException('A resolved receipt cannot be reprocessed.');
            }

            $latestAttempt = $lockedReceipt->extractions()->latest('attempt_number')->first();
            if (
                $latestAttempt
                && !$force
                && in_array($latestAttempt->status, ['queued', 'processing'], true)
                && $latestAttempt->created_at->gt(now()->subMinutes(10))
            ) {
                return [$latestAttempt, false];
            }

            $attemptNumber = (int) $lockedReceipt->extractions()->max('attempt_number') + 1;
            $attempt = $lockedReceipt->extractions()->create([
                'attempt_number' => $attemptNumber,
                'job_key' => (string) Str::uuid(),
                'status' => 'queued',
                'provider' => 'local-tesseract',
            ]);

            $lockedReceipt->update([
                'extraction_status' => Receipt::EXTRACTION_AWAITING,
            ]);

            return [$attempt, true];
        });

        if (!$shouldDispatch) {
            return $attempt;
        }

        try {
            ProcessReceiptExtraction::dispatch($attempt->id)
                ->onConnection(config('receipts.queue_connection'))
                ->onQueue('receipts')
                ->afterCommit();
        } catch (Throwable $exception) {
            DB::transaction(function () use ($attempt) {
                $failedAttempt = ReceiptExtraction::whereKey($attempt->id)->lockForUpdate()->first();
                if (!$failedAttempt) {
                    return;
                }

                $failedAttempt->update([
                    'status' => 'failed',
                    'error_code' => 'queue_unavailable',
                    'error_summary' => 'The OCR job could not be queued. Retry from the receipt inbox.',
                    'completed_at' => now(),
                ]);

                Receipt::whereKey($failedAttempt->receipt_id)
                    ->whereNull('deletion_requested_at')
                    ->update(['extraction_status' => Receipt::EXTRACTION_FAILED]);
            });

            throw new RuntimeException('The receipt was saved, but its OCR job could not be queued. Retry it from the receipt inbox.', 0, $exception);
        }

        return $attempt;
    }
}
