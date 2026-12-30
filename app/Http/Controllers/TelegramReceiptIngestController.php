<?php

namespace App\Http\Controllers;

use App\Models\Receipt;
use App\Models\TelegramReceiptDelivery;
use App\Models\User;
use App\Services\ReceiptFileStorage;
use App\Services\ReceiptProcessingService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class TelegramReceiptIngestController extends Controller
{
    public function __invoke(
        Request $request,
        ReceiptFileStorage $storage,
        ReceiptProcessingService $processing
    ): JsonResponse {
        $secret = (string) config('receipts.telegram.ingest_secret');
        if ($secret === '') {
            return response()->json(['message' => 'Internal Telegram ingestion is not configured.'], 503);
        }

        $providedSecret = (string) $request->header('X-Receipt-Ingest-Secret');
        if ($providedSecret === '' || !hash_equals($secret, $providedSecret)) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        $validated = $request->validate([
            'receipt_file' => [
                'required',
                'file',
                'mimetypes:image/jpeg,image/png,image/webp,application/pdf',
                'max:' . config('receipts.max_file_kilobytes'),
            ],
            'group_id' => ['required', 'regex:/^-?\d+$/'],
            'message_id' => ['required', 'integer', 'min:1'],
            'sender_id' => ['required', 'integer', 'min:1'],
            'caption' => ['nullable', 'string', 'max:2000'],
            'original_filename' => ['nullable', 'string', 'max:255'],
        ]);

        $configuredGroupId = (string) config('receipts.telegram.group_id');
        $configuredSenderId = (string) config('receipts.telegram.sender_id');
        if (
            $configuredGroupId === ''
            || (string) $validated['group_id'] !== $configuredGroupId
            || $configuredSenderId === ''
            || (string) $validated['sender_id'] !== $configuredSenderId
        ) {
            return response()->json(['message' => 'This Telegram group or sender is not authorized.'], 403);
        }

        $userId = filter_var(config('receipts.telegram.fintrack_user_id'), FILTER_VALIDATE_INT);
        if ($userId === false || $userId < 1) {
            return response()->json(['message' => 'The FinTrack receipt owner is not configured.'], 503);
        }

        $user = User::find($userId);
        if (!$user) {
            Log::error('Configured Telegram receipt owner is unavailable.');
            return response()->json(['message' => 'The FinTrack receipt owner is not available.'], 503);
        }

        $sourceKey = 'mtproto-group-' . $configuredGroupId;
        try {
            [$delivery, $claimed] = $this->claimDelivery($sourceKey, (int) $validated['message_id']);
        } catch (Throwable $exception) {
            Log::error('Telegram receipt delivery could not be claimed.', [
                'exception_class' => get_class($exception),
            ]);

            return response()->json(['message' => 'Receipt delivery could not be claimed.'], 503);
        }

        if (!$claimed) {
            return response()->json([
                'ok' => true,
                'duplicate' => in_array($delivery->status, ['accepted', 'duplicate', 'deleted'], true),
            ], 202);
        }

        try {
            $result = $storage->store(
                $user,
                $validated['receipt_file']->getRealPath(),
                'telegram',
                $validated['original_filename'] ?? $validated['receipt_file']->getClientOriginalName(),
                $validated['caption'] ?? null
            );

            $receipt = $result['receipt'];
            $delivery->update([
                'receipt_id' => $receipt->id,
                'status' => $result['duplicate'] ? 'duplicate' : 'accepted',
                'lease_expires_at' => null,
            ]);

            if ($result['duplicate']) {
                if (in_array($receipt->extraction_status, [Receipt::EXTRACTION_FAILED, Receipt::EXTRACTION_AWAITING], true)) {
                    $processing->queueExtraction($receipt);
                }

                return response()->json(['ok' => true, 'duplicate' => true], 200);
            }

            $processing->queueExtraction($receipt);

            return response()->json([
                'ok' => true,
                'duplicate' => false,
                'receipt_id' => $receipt->id,
            ], 202);
        } catch (\InvalidArgumentException $exception) {
            $delivery->update([
                'status' => 'ignored',
                'lease_expires_at' => null,
                'error_code' => 'invalid_file',
            ]);

            return response()->json(['message' => $exception->getMessage()], 422);
        } catch (Throwable $exception) {
            $delivery->update([
                'status' => 'failed',
                'lease_expires_at' => null,
                'error_code' => 'ingest_failed',
            ]);

            Log::warning('Telegram receipt ingestion failed.', [
                'delivery_id' => $delivery->id,
                'exception_class' => get_class($exception),
            ]);

            return response()->json(['message' => 'Receipt ingestion failed.'], 503);
        }
    }

    /**
     * @return array{0: TelegramReceiptDelivery, 1: bool}
     */
    private function claimDelivery(string $sourceKey, int $eventId): array
    {
        $attributes = ['source_key' => $sourceKey, 'event_id' => $eventId];

        return DB::transaction(function () use ($attributes) {
            $delivery = TelegramReceiptDelivery::where($attributes)->lockForUpdate()->first();
            if (!$delivery) {
                try {
                    return [
                        TelegramReceiptDelivery::create($attributes + [
                            'status' => 'processing',
                            'lease_expires_at' => now()->addMinutes(5),
                        ]),
                        true,
                    ];
                } catch (QueryException $exception) {
                    $delivery = TelegramReceiptDelivery::where($attributes)->lockForUpdate()->first();
                    if (!$delivery) {
                        throw $exception;
                    }
                }
            }

            if (in_array($delivery->status, ['accepted', 'duplicate', 'deleted', 'ignored'], true)) {
                return [$delivery, false];
            }

            if ($delivery->status === 'processing' && $delivery->lease_expires_at?->isFuture()) {
                return [$delivery, false];
            }

            $delivery->update([
                'status' => 'processing',
                'lease_expires_at' => now()->addMinutes(5),
                'error_code' => null,
            ]);

            return [$delivery, true];
        });
    }
}
