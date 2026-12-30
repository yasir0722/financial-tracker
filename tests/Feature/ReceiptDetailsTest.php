<?php

namespace Tests\Feature;

use App\Jobs\ProcessReceiptExtraction;
use App\Models\Receipt;
use App\Models\Transaction;
use App\Models\User;
use App\Services\LocalReceiptOcr;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReceiptDetailsTest extends TestCase
{
    use DatabaseTransactions;

    private const TEXT = "KEDAI CONTOH\nDate: 01/12/2025\nTOTAL RM 52.15";

    private function receipt(array $attributes = []): Receipt
    {
        return Receipt::create($attributes + [
            'user_id' => User::factory()->create()->id,
            'source' => 'web',
            'file_disk' => 'receipt_private',
            'file_path' => 'x.png',
            'original_filename' => 'x.png',
            'mime_type' => 'image/png',
            'file_size' => 1,
            'file_sha256' => hash('sha256', Str::random()),
            'captured_at' => now(),
            'extraction_status' => Receipt::EXTRACTION_EXTRACTED,
            'reconciliation_status' => Receipt::RECONCILIATION_NEEDS_REVIEW,
        ]);
    }

    private function runOcr(Receipt $receipt): void
    {
        $this->mock(LocalReceiptOcr::class)->shouldReceive('extract')->once()->andReturn(self::TEXT);
        $attempt = $receipt->extractions()->create(['attempt_number' => 1, 'job_key' => Str::uuid(), 'status' => 'queued']);
        app()->call([new ProcessReceiptExtraction($attempt->id), 'handle']);
    }

    private function details(Receipt $receipt, array $changes = []): array
    {
        return $changes + [
            'merchant' => 'Kedai Betul',
            'receipt_date' => '2025-12-02',
            'total_amount' => '1,052.50',
            'currency' => 'myr',
            'version' => $receipt->fresh()->detailsVersion(),
        ];
    }

    public function test_ocr_fills_details_for_review_without_creating_a_transaction(): void
    {
        $receipt = $this->receipt(['extraction_status' => Receipt::EXTRACTION_AWAITING]);
        $this->runOcr($receipt);

        $receipt->refresh();
        $this->assertSame('KEDAI CONTOH', $receipt->merchant);
        $this->assertSame('2025-12-01', $receipt->receipt_date->toDateString());
        $this->assertSame('52.15', $receipt->total_amount);
        $this->assertSame('MYR', $receipt->currency);
        $this->assertSame(Receipt::RECONCILIATION_NEEDS_REVIEW, $receipt->reconciliation_status);
        $this->assertSame(0, Transaction::count());
        $this->actingAs($receipt->user)->get(route('receipts.show', $receipt))
            ->assertOk()->assertSee('value="52.15"', false);
    }

    public function test_user_can_correct_details(): void
    {
        $receipt = $this->receipt(['merchant' => 'Kedai Betul', 'total_amount' => '5.00']);

        $this->actingAs($receipt->user)->patch(route('receipts.update', $receipt), $this->details($receipt))
            ->assertSessionHasNoErrors()->assertRedirect(route('receipts.show', $receipt));

        $receipt->refresh();
        $this->assertSame('1052.50', $receipt->total_amount);
        $this->assertSame('MYR', $receipt->currency);
        $this->assertEqualsCanonicalizing(['receipt_date', 'total_amount', 'currency'], $receipt->edited_fields);
        $this->assertSame(Receipt::RECONCILIATION_PENDING, $receipt->reconciliation_status);
        $this->assertNotNull($receipt->reviewed_at);
        $this->assertSame(0, Transaction::count());
    }

    public function test_incomplete_or_foreign_details_still_need_review(): void
    {
        foreach ([['total_amount' => ''], ['currency' => 'USD']] as $change) {
            $receipt = $this->receipt();
            $this->actingAs($receipt->user)
                ->patch(route('receipts.update', $receipt), $this->details($receipt, $change))
                ->assertSessionHasNoErrors();
            $this->assertSame(Receipt::RECONCILIATION_NEEDS_REVIEW, $receipt->fresh()->reconciliation_status);
        }
    }

    public function test_later_ocr_keeps_corrected_values(): void
    {
        $receipt = $this->receipt(['extraction_status' => Receipt::EXTRACTION_FAILED, 'merchant' => 'My Shop', 'edited_fields' => ['merchant']]);
        $this->runOcr($receipt);

        $this->assertSame('My Shop', $receipt->fresh()->merchant);
        $this->assertSame('52.15', $receipt->fresh()->total_amount);
    }

    public function test_invalid_details_are_rejected(): void
    {
        $receipt = $this->receipt();
        $this->actingAs($receipt->user)->patch(route('receipts.update', $receipt), $this->details($receipt, [
            'receipt_date' => now()->addDays(3)->toDateString(),
            'total_amount' => '-5',
            'currency' => 'RM',
        ]))->assertSessionHasErrors(['receipt_date', 'total_amount', 'currency']);
        $this->assertNull($receipt->fresh()->merchant);
    }

    public function test_stale_processing_and_resolved_receipts_are_not_changed(): void
    {
        $cases = [
            [[], ['version' => 'old']],
            [['extraction_status' => Receipt::EXTRACTION_PROCESSING], []],
            [['reconciliation_status' => Receipt::RECONCILIATION_LINKED_EXISTING], []],
        ];
        foreach ($cases as [$attributes, $changes]) {
            $receipt = $this->receipt($attributes);
            $this->actingAs($receipt->user)
                ->patch(route('receipts.update', $receipt), $this->details($receipt, $changes))
                ->assertSessionHasErrors('receipt');
            $this->assertNull($receipt->fresh()->merchant);
        }
    }

    public function test_user_cannot_edit_another_users_receipt(): void
    {
        $receipt = $this->receipt();
        $this->actingAs(User::factory()->create())
            ->patch(route('receipts.update', $receipt), $this->details($receipt))
            ->assertNotFound();
        $this->assertNull($receipt->fresh()->merchant);
    }
}
