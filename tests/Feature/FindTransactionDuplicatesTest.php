<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FindTransactionDuplicatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_duplicate_search_ignores_description_but_matches_bank_dates_and_debit_credit(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $bank = Bank::factory()->create();
        $otherBank = Bank::factory()->create();
        $attributes = [
            'bank_id' => $bank->id,
            'posted_date' => '2026-10-20',
            'transaction_date' => '2026-10-19',
            'debit' => '42.10',
            'credit' => '0.00',
            'transaction_detail' => 'Merchant ||| reference 1',
        ];

        $first = Transaction::factory()->for($user)->create($attributes);
        $second = Transaction::factory()->for($user)->create(array_merge($attributes, [
            'transaction_detail' => 'Merchant |||| reference 1',
        ]));

        Transaction::factory()->for($user)->create(array_merge($attributes, [
            'posted_date' => '2026-10-21',
        ]));
        Transaction::factory()->for($user)->create(array_merge($attributes, [
            'transaction_date' => '2026-10-18',
        ]));
        Transaction::factory()->for($user)->create(array_merge($attributes, [
            'debit' => '42.11',
        ]));
        Transaction::factory()->for($user)->create(array_merge($attributes, [
            'credit' => '0.01',
        ]));
        Transaction::factory()->for($user)->create(array_merge($attributes, [
            'bank_id' => $otherBank->id,
        ]));
        Transaction::factory()->for($otherUser)->create($attributes);

        $response = $this->actingAs($user)->getJson(route('transactions.find-duplicates'));

        $response->assertOk()
            ->assertJsonPath('total_duplicates', 1);

        $groups = $response->json('duplicate_groups');
        $this->assertCount(1, $groups);
        $this->assertEqualsCanonicalizing(
            [$first->id, $second->id],
            array_column($groups[0], 'id')
        );
    }

    public function test_duplicate_search_respects_transaction_list_filters(): void
    {
        $user = User::factory()->create();
        $bank = Bank::factory()->create();
        $otherBank = Bank::factory()->create();
        $attributes = [
            'bank_id' => $bank->id,
            'posted_date' => '2026-07-20',
            'transaction_date' => '2026-07-19',
            'debit' => '15.00',
            'credit' => '0.00',
            'transaction_detail' => 'July matched transaction',
        ];

        $first = Transaction::factory()->for($user)->create($attributes);
        $second = Transaction::factory()->for($user)->create(array_merge($attributes, [
            'transaction_detail' => 'July matched transaction with different description',
        ]));

        Transaction::factory()->for($user)->create(array_merge($attributes, [
            'posted_date' => '2026-08-20',
            'transaction_date' => '2026-08-19',
        ]));
        Transaction::factory()->for($user)->create(array_merge($attributes, [
            'bank_id' => $otherBank->id,
        ]));

        $response = $this->actingAs($user)->getJson(route('transactions.find-duplicates', [
            'bank_id' => $bank->id,
            'date_from' => '2026-07-01',
            'date_to' => '2026-07-31',
            'search' => 'July matched',
        ]));

        $response->assertOk()
            ->assertJsonPath('total_duplicates', 1);

        $groups = $response->json('duplicate_groups');
        $this->assertCount(1, $groups);
        $this->assertEqualsCanonicalizing(
            [$first->id, $second->id],
            array_column($groups[0], 'id')
        );
    }

    public function test_duplicate_deletion_soft_deletes_the_transaction(): void
    {
        $user = User::factory()->create();
        $transaction = Transaction::factory()->for($user)->create(['is_locked' => false]);

        $response = $this->actingAs($user)->postJson(route('transactions.delete-duplicates'), [
            'transaction_ids' => [$transaction->id],
        ]);

        $response->assertOk()
            ->assertJsonPath('deleted_count', 1);

        $this->assertNull(Transaction::find($transaction->id));
        $this->assertNotNull(Transaction::withTrashed()->find($transaction->id)?->deleted_at);
    }
}
