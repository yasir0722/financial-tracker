<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExportTransactionsTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<array<string, string>> */
    private function export(User $user, array $query = []): array
    {
        $response = $this->actingAs($user)->get(route('transactions.export', $query));
        $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('attachment; filename=transactions-', $response->headers->get('content-disposition'));

        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $file = fopen('php://memory', 'w+');
        fwrite($file, substr($content, 3));
        rewind($file);

        $header = fgetcsv($file, null, ',', '"', '');
        $rows = [];
        while (($row = fgetcsv($file, null, ',', '"', '')) !== false) {
            $rows[] = array_combine($header, $row);
        }

        return $rows;
    }

    public function test_export_without_filters_includes_every_page_but_only_own_transactions(): void
    {
        $user = User::factory()->create();
        $bank = Bank::factory()->create();
        // More than one list page and more than one export chunk, all on the same date.
        Transaction::factory()->count(510)->for($user)->for($bank)->sequence(fn ($s) => ['transaction_detail' => "Row {$s->index}"])
            ->create(['transaction_date' => '2026-07-01']);
        Transaction::factory()->for($bank)->create(['transaction_detail' => 'Not mine']);
        Transaction::factory()->for($user)->for($bank)->create(['transaction_detail' => 'Deleted'])->delete();

        $details = array_column($this->export($user), 'Description');

        $this->assertCount(510, $details);
        $this->assertCount(510, array_unique($details));
        $this->assertNotContains('Not mine', $details);
        $this->assertNotContains('Deleted', $details);
    }

    public function test_export_follows_filters_and_sorting(): void
    {
        $user = User::factory()->create();
        $bank = Bank::factory()->create();
        $match = ['bank_id' => $bank->id, 'transaction_date' => '2026-07-10', 'transaction_detail' => 'Petrol', 'is_locked' => true];
        foreach ([[], ['debit' => '9.00'], ['bank_id' => Bank::factory()->create()->id], ['transaction_date' => '2026-08-01'],
            ['transaction_detail' => 'Food'], ['is_locked' => false]] as $change) {
            Transaction::factory()->for($user)->create($change + $match + ['debit' => '50.00']);
        }

        $rows = $this->export($user, [
            'bank_id' => $bank->id, 'date_from' => '2026-07-01', 'date_to' => '2026-07-31',
            'search' => 'Petrol', 'lock_status' => 'locked', 'sort' => 'debit', 'direction' => 'asc',
        ]);

        $this->assertSame(['9.00', '50.00'], array_column($rows, 'Debit'));
    }

    public function test_export_writes_readable_values_and_neutralises_formulas(): void
    {
        $user = User::factory()->create();
        $bank = Bank::factory()->create(['name' => 'Test Bank']);
        Transaction::factory()->for($user)->create([
            'bank_id' => $bank->id, 'posted_date' => '2026-07-02', 'transaction_date' => '2026-07-01',
            'transaction_detail' => '=1+1, "Café" \\', 'debit' => '1234.50', 'credit' => '0.00',
        ]);

        $this->assertSame([[
            'Posted Date' => '2026-07-02', 'Transaction Date' => '2026-07-01', 'Bank' => 'Test Bank', 'Type' => '',
            'Description' => '\'=1+1, "Café" \\', 'Car' => 'No', 'Debit' => '1234.50', 'Credit' => '0.00',
            'Balance Impact' => '-1234.50', 'Locked' => 'No',
        ]], $this->export($user));
    }

    public function test_list_links_to_export_with_current_filters(): void
    {
        $user = User::factory()->create();
        Transaction::factory()->for($user)->create(['transaction_detail' => 'Petrol']);

        $this->actingAs($user)->get(route('transactions.index', ['search' => 'Petrol', 'page' => 1]))
            ->assertOk()->assertSee(route('transactions.export', ['search' => 'Petrol']));
        $this->actingAs($user)->get(route('transactions.index', ['search' => 'None']))
            ->assertOk()->assertDontSee('Export CSV');
    }

    public function test_guest_cannot_export(): void
    {
        $this->get(route('transactions.export'))->assertRedirect(route('login'));
    }
}
