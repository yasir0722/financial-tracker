<?php

namespace App\Http\Controllers;

use App\Models\Receipt;
use App\Models\TelegramReceiptDelivery;
use App\Services\ReceiptFileStorage;
use App\Services\ReceiptProcessingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Throwable;

class ReceiptController extends Controller
{
    public function index(Request $request): View
    {
        $query = Receipt::where('user_id', $request->user()->id)
            ->latest('captured_at');

        if ($request->filled('status')) {
            $query->where('reconciliation_status', $request->string('status'));
        }

        $receipts = $query->paginate(20)->withQueryString();

        return view('receipts.index', compact('receipts'));
    }

    public function store(Request $request, ReceiptFileStorage $storage, ReceiptProcessingService $processing): RedirectResponse
    {
        $validated = $request->validate([
            'receipt_file' => [
                'required',
                'file',
                'mimetypes:image/jpeg,image/png,image/webp,application/pdf',
                'max:' . config('receipts.max_file_kilobytes'),
            ],
            'review_note' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $result = $storage->store(
                $request->user(),
                $validated['receipt_file']->getRealPath(),
                'web',
                $validated['receipt_file']->getClientOriginalName(),
                $validated['review_note'] ?? null
            );
        } catch (\InvalidArgumentException $exception) {
            return back()->withErrors(['receipt_file' => $exception->getMessage()])->withInput();
        } catch (Throwable $exception) {
            Log::error('Receipt file storage failed.', [
                'user_id' => $request->user()->id,
                'exception_class' => get_class($exception),
            ]);

            return back()->withErrors(['receipt_file' => 'The receipt could not be stored. Please try again.'])->withInput();
        }

        $receipt = $result['receipt'];
        if ($result['duplicate']) {
            if ($receipt->isDeletionRequested()) {
                return redirect()->route('receipts.index')
                    ->with('warning', 'This file matches a receipt whose deletion is still in progress. Retry deletion before uploading it again.');
            }

            return redirect()->route('receipts.show', $receipt)
                ->with('warning', 'This file is already in your receipt inbox. Showing the existing receipt.');
        }

        try {
            $processing->queueExtraction($receipt);
        } catch (Throwable $exception) {
            Log::error('Receipt extraction could not be queued.', [
                'receipt_id' => $receipt->id,
                'exception_class' => get_class($exception),
            ]);

            return redirect()->route('receipts.show', $receipt)
                ->with('warning', 'Receipt saved privately, but OCR could not be queued. Retry extraction from this page.');
        }

        return redirect()->route('receipts.show', $receipt)
            ->with('success', 'Receipt saved privately and queued for local OCR. No transaction was created.');
    }

    public function show(Request $request, Receipt $receipt): View
    {
        $this->authorizeReceipt($request, $receipt);
        $receipt->load([
            'extractions' => fn ($query) => $query->latest('attempt_number'),
            'transactionLink.transaction',
        ]);

        return view('receipts.show', compact('receipt'));
    }

    public function update(Request $request, Receipt $receipt): RedirectResponse
    {
        $this->authorizeReceipt($request, $receipt);

        $request->merge([
            'currency' => strtoupper(trim((string) $request->input('currency'))) ?: null,
            'total_amount' => str_replace(',', '', trim((string) $request->input('total_amount'))) ?: null,
        ]);
        $validated = $request->validate([
            'merchant' => ['nullable', 'string', 'max:255'],
            'receipt_date' => [
                'nullable',
                'date_format:Y-m-d',
                'after_or_equal:2000-01-01',
                'before_or_equal:' . now('Asia/Kuala_Lumpur')->toDateString(),
            ],
            'total_amount' => ['nullable', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'currency' => ['nullable', 'regex:/^[A-Z]{3}$/'],
            'version' => ['required', 'string'],
        ], [
            'total_amount.regex' => 'Enter the total as a positive amount with up to two decimals, such as 52.15.',
            'currency.regex' => 'Enter a three-letter currency code, such as MYR.',
        ]);

        $error = DB::transaction(function () use ($receipt, $validated) {
            $locked = Receipt::whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->isDeletionRequested(), 404);

            if (!$locked->canEditDetails()) {
                return 'These details cannot be edited while OCR is running or after the receipt is resolved.';
            }
            if ($locked->detailsVersion() !== $validated['version']) {
                return 'This receipt changed after you opened it. Check the latest details and save again.';
            }

            $locked->fill([
                'merchant' => $validated['merchant'] ?? null,
                'receipt_date' => $validated['receipt_date'] ?? null,
                'total_amount' => $validated['total_amount'] ?? null,
                'currency' => $validated['currency'] ?? null,
            ]);
            $locked->edited_fields = array_values(array_unique(array_merge(
                $locked->edited_fields ?? [],
                array_keys($locked->getDirty())
            )));
            $locked->reviewed_at = now();

            $complete = $locked->merchant !== null && $locked->receipt_date !== null
                && $locked->total_amount !== null && $locked->currency === 'MYR';
            if (!$complete) {
                $locked->reconciliation_status = Receipt::RECONCILIATION_NEEDS_REVIEW;
            } elseif ($locked->reconciliation_status === Receipt::RECONCILIATION_NEEDS_REVIEW) {
                $locked->reconciliation_status = Receipt::RECONCILIATION_PENDING;
            }
            $locked->save();

            return null;
        });

        if ($error !== null) {
            return redirect()->route('receipts.show', $receipt)->withErrors(['receipt' => $error]);
        }

        return redirect()->route('receipts.show', $receipt)
            ->with('success', 'Receipt details saved. No transaction was created or changed.');
    }

    public function file(Request $request, Receipt $receipt)
    {
        $this->authorizeReceipt($request, $receipt);

        abort_if($receipt->isDeletionRequested(), 404);
        abort_unless(Storage::disk($receipt->file_disk)->exists($receipt->file_path), 404);

        return Storage::disk($receipt->file_disk)->response(
            $receipt->file_path,
            $receipt->original_filename,
            [
                'Content-Type' => $receipt->mime_type,
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ],
            'inline'
        );
    }

    public function retry(Request $request, Receipt $receipt, ReceiptProcessingService $processing): RedirectResponse
    {
        $this->authorizeReceipt($request, $receipt);

        if ($receipt->extraction_status !== Receipt::EXTRACTION_FAILED) {
            return back()->withErrors(['receipt' => 'Only a failed OCR extraction can be retried.']);
        }

        try {
            $processing->queueExtraction($receipt, true);
        } catch (Throwable $exception) {
            Log::error('Receipt OCR retry could not be queued.', [
                'receipt_id' => $receipt->id,
                'user_id' => $request->user()->id,
                'exception_class' => get_class($exception),
            ]);

            return back()->withErrors(['receipt' => 'OCR could not be queued. The receipt is retained; try again later.']);
        }

        return back()->with('success', 'A new local OCR attempt has been queued.');
    }

    public function destroy(Request $request, Receipt $receipt): RedirectResponse
    {
        abort_unless($receipt->user_id === $request->user()->id, 404);

        if (!$receipt->isDeletionRequested()) {
            $receipt->update(['deletion_requested_at' => now()]);
        }

        try {
            $disk = Storage::disk($receipt->file_disk);
            if ($disk->exists($receipt->file_path)) {
                $deleted = $disk->delete($receipt->file_path);
                if (!$deleted || $disk->exists($receipt->file_path)) {
                    throw new \RuntimeException('Private file removal could not be verified.');
                }
            }

            DB::transaction(function () use ($receipt) {
                TelegramReceiptDelivery::where('receipt_id', $receipt->id)->update([
                    'receipt_id' => null,
                    'status' => 'deleted',
                    'lease_expires_at' => null,
                    'error_code' => null,
                ]);

                $receipt->delete();
            });
        } catch (Throwable $exception) {
            Log::error('Receipt deletion did not complete.', [
                'receipt_id' => $receipt->id,
                'user_id' => $request->user()->id,
                'exception_class' => get_class($exception),
            ]);

            return back()->withErrors([
                'receipt' => 'Receipt deletion could not be fully completed. Access is blocked; retry deletion or contact support.',
            ]);
        }

        return redirect()->route('receipts.index')->with('success', 'Receipt and its private OCR history were deleted. Linked financial transactions were not changed.');
    }

    private function authorizeReceipt(Request $request, Receipt $receipt): void
    {
        abort_unless($receipt->user_id === $request->user()->id, 404);
        abort_if($receipt->isDeletionRequested(), 404);
    }
}
