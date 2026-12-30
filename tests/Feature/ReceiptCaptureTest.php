<?php

namespace Tests\Feature;

use App\Jobs\ProcessReceiptExtraction;
use App\Models\Receipt;
use App\Models\ReceiptTransactionLink;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReceiptCaptureTest extends TestCase
{
    use DatabaseTransactions;

    public function test_receipt_upload_is_private_and_does_not_create_a_transaction(): void
    {
        Storage::fake('receipt_private');
        Queue::fake();
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('receipts.store'), [
            'receipt_file' => UploadedFile::fake()->image('receipt.png')->size(100),
        ]);

        $receipt = Receipt::firstOrFail();
        $response->assertRedirect(route('receipts.show', $receipt));
        Storage::disk('receipt_private')->assertExists($receipt->file_path);
        $this->assertSame(Receipt::RECONCILIATION_PENDING, $receipt->reconciliation_status);
        $this->assertSame(Receipt::EXTRACTION_AWAITING, $receipt->extraction_status);
        $this->assertSame(0, Transaction::count());
        Queue::assertPushed(ProcessReceiptExtraction::class);
    }

    public function test_uploading_the_same_file_twice_opens_the_existing_receipt(): void
    {
        Storage::fake('receipt_private');
        Queue::fake();
        $user = User::factory()->create();
        $firstFile = UploadedFile::fake()->image('receipt.png')->size(100);
        $contents = file_get_contents($firstFile->getRealPath());

        $this->actingAs($user)->post(route('receipts.store'), [
            'receipt_file' => $firstFile,
        ]);
        $firstReceipt = Receipt::firstOrFail();

        $response = $this->actingAs($user)->post(route('receipts.store'), [
            'receipt_file' => UploadedFile::fake()->createWithContent('receipt-copy.png', $contents),
        ]);

        $response->assertRedirect(route('receipts.show', $firstReceipt));
        $response->assertSessionHas('warning');
        $this->assertSame(1, Receipt::count());
        Queue::assertPushed(ProcessReceiptExtraction::class, 1);
    }

    public function test_internal_telegram_ingest_rejects_an_invalid_secret(): void
    {
        config(['receipts.telegram.ingest_secret' => 'configured-secret']);

        $this->postJson(route('telegram.receipts.ingest'), ['message_id' => 1])
            ->assertUnauthorized();
    }

    public function test_deleting_a_receipt_does_not_delete_or_unlock_its_transaction(): void
    {
        Storage::fake('receipt_private');
        Queue::fake();
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('receipts.store'), [
            'receipt_file' => UploadedFile::fake()->image('receipt.png')->size(100),
        ]);
        $receipt = Receipt::firstOrFail();
        $transaction = Transaction::factory()->for($user)->create(['is_locked' => true]);
        ReceiptTransactionLink::create([
            'receipt_id' => $receipt->id,
            'transaction_id' => $transaction->id,
            'link_type' => 'supporting_receipt',
            'linked_at' => now(),
        ]);

        $this->delete(route('receipts.destroy', $receipt))
            ->assertRedirect(route('receipts.index'));

        $this->assertDatabaseMissing('receipts', ['id' => $receipt->id]);
        $this->assertSame(true, $transaction->fresh()->is_locked);
        $this->assertDatabaseHas('transactions', ['id' => $transaction->id]);
    }

    public function test_user_cannot_preview_another_users_receipt(): void
    {
        Storage::fake('receipt_private');
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $this->actingAs($owner)->post(route('receipts.store'), [
            'receipt_file' => UploadedFile::fake()->image('receipt.png')->size(100),
        ]);
        $receipt = Receipt::firstOrFail();

        $this->actingAs($otherUser)
            ->get(route('receipts.file', $receipt))
            ->assertNotFound();
    }
}
