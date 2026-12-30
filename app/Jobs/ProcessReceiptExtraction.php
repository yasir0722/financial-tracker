<?php

namespace App\Jobs;

use App\Models\Receipt;
use App\Models\ReceiptExtraction;
use App\Services\LocalReceiptOcr;
use App\Services\ReceiptFieldParser;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessReceiptExtraction implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public int $timeout = 180;

    public function __construct(public int $extractionId)
    {
    }

    public function handle(LocalReceiptOcr $ocr, ReceiptFieldParser $parser): void
    {
        $attempt = ReceiptExtraction::with('receipt')->find($this->extractionId);
        if (!$attempt || !$attempt->receipt || $attempt->status === 'succeeded') {
            return;
        }

        $receiptId = $attempt->receipt_id;
        $shouldProcess = DB::transaction(function () use ($attempt, $receiptId) {
            $receipt = Receipt::whereKey($receiptId)->lockForUpdate()->first();
            $lockedAttempt = ReceiptExtraction::whereKey($attempt->id)->lockForUpdate()->first();

            if (!$receipt || !$lockedAttempt || $receipt->isDeletionRequested()) {
                return false;
            }

            $latestAttemptId = (int) $receipt->extractions()->max('id');
            if ($latestAttemptId !== (int) $lockedAttempt->id) {
                $lockedAttempt->update([
                    'status' => 'failed',
                    'error_code' => 'superseded_attempt',
                    'error_summary' => 'A newer OCR attempt replaced this queued attempt.',
                    'completed_at' => now(),
                ]);
                return false;
            }

            $lockedAttempt->update([
                'status' => 'processing',
                'started_at' => now(),
                'error_code' => null,
                'error_summary' => null,
            ]);
            $receipt->update(['extraction_status' => Receipt::EXTRACTION_PROCESSING]);

            return true;
        });

        if (!$shouldProcess) {
            return;
        }

        try {
            $text = $ocr->extract($attempt->receipt);
            $parsed = $parser->parse($text);

            DB::transaction(function () use ($attempt, $receiptId, $text, $parsed) {
                $receipt = Receipt::whereKey($receiptId)->lockForUpdate()->first();
                $lockedAttempt = ReceiptExtraction::whereKey($attempt->id)->lockForUpdate()->first();

                if (!$receipt || !$lockedAttempt || $receipt->isDeletionRequested()) {
                    return;
                }

                if ((int) $receipt->extractions()->max('id') !== (int) $lockedAttempt->id) {
                    $lockedAttempt->update([
                        'status' => 'failed',
                        'error_code' => 'superseded_attempt',
                        'error_summary' => 'A newer OCR attempt replaced this result.',
                        'completed_at' => now(),
                    ]);
                    return;
                }

                $lockedAttempt->update([
                    'status' => 'succeeded',
                    'ocr_text' => $text,
                    'extracted_data' => ['fields' => $parsed['fields']],
                    'validation_issues' => ['manual_review_required' => 'OCR text is a draft and must be reviewed.'] + $parsed['issues'],
                    'completed_at' => now(),
                ]);

                // Never overwrite a value the user has corrected.
                $updates = array_diff_key(
                    array_filter($parsed['fields'], fn ($value) => $value !== null),
                    array_flip($receipt->edited_fields ?? [])
                );
                $updates['extraction_status'] = Receipt::EXTRACTION_EXTRACTED;
                if ($receipt->reconciliation_status === Receipt::RECONCILIATION_PENDING) {
                    $updates['reconciliation_status'] = Receipt::RECONCILIATION_NEEDS_REVIEW;
                }
                $receipt->update($updates);
            });
        } catch (Throwable $exception) {
            DB::transaction(function () use ($attempt, $receiptId) {
                $receipt = Receipt::whereKey($receiptId)->lockForUpdate()->first();
                $lockedAttempt = ReceiptExtraction::whereKey($attempt->id)->lockForUpdate()->first();
                if (!$receipt || !$lockedAttempt) {
                    return;
                }

                $isLatestAttempt = (int) $receipt->extractions()->max('id') === (int) $lockedAttempt->id;
                $lockedAttempt->update([
                    'status' => 'failed',
                    'error_code' => $isLatestAttempt ? 'local_ocr_failed' : 'superseded_attempt',
                    'error_summary' => $isLatestAttempt
                        ? 'Local OCR failed. The receipt is retained and can be retried.'
                        : 'A newer OCR attempt replaced this attempt.',
                    'completed_at' => now(),
                ]);

                if ($isLatestAttempt && !$receipt->isDeletionRequested()) {
                    $receipt->update(['extraction_status' => Receipt::EXTRACTION_FAILED]);
                }
            });

            Log::warning('Local receipt OCR attempt failed.', [
                'receipt_id' => $receiptId,
                'extraction_id' => $attempt->id,
                'exception_class' => get_class($exception),
            ]);

            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        $attempt = ReceiptExtraction::find($this->extractionId);
        if (!$attempt) {
            return;
        }

        DB::transaction(function () use ($attempt) {
            $receipt = Receipt::whereKey($attempt->receipt_id)->lockForUpdate()->first();
            $lockedAttempt = ReceiptExtraction::whereKey($attempt->id)->lockForUpdate()->first();
            if (!$receipt || !$lockedAttempt || $lockedAttempt->status === 'succeeded') {
                return;
            }

            $isLatestAttempt = (int) $receipt->extractions()->max('id') === (int) $lockedAttempt->id;
            $lockedAttempt->update([
                'status' => 'failed',
                'error_code' => $isLatestAttempt ? 'retries_exhausted' : 'superseded_attempt',
                'error_summary' => $isLatestAttempt
                    ? 'Local OCR failed after the configured retries. The receipt can be reviewed or retried.'
                    : 'A newer OCR attempt replaced this attempt.',
                'completed_at' => now(),
            ]);

            if ($isLatestAttempt && !$receipt->isDeletionRequested()) {
                $receipt->update(['extraction_status' => Receipt::EXTRACTION_FAILED]);
            }
        });
    }
}
