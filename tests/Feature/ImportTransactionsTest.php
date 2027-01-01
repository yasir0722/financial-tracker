<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Bank;
use App\Models\RefSpendingType;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ImportTransactionsTest extends TestCase
{
    use RefreshDatabase;

    private Bank $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->actingAs(User::factory()->create());
        $this->bank = Bank::firstOrCreate(['name' => 'CIMB Bank CC']);
    }

    public function test_repeat_purchases_on_the_same_day_are_all_kept(): void
    {
        $this->import([['TOLL|||', '1.80'], ['TOLL|||', '1.80'], ['TOLL|||', '1.80'], ['SHOP|||', '44.35'], ['SHOP|||', '4.00']]);

        $this->assertAmounts(['1.80', '1.80', '1.80', '4.00', '44.35']);
    }

    public function test_importing_the_same_file_again_adds_nothing(): void
    {
        $rows = [['TOLL|||', '1.80'], ['TOLL|||', '1.80'], ['SHOP|||', '44.35'], ['SHOP|||', '4.00']];
        $this->import($rows);
        $this->import($rows);

        $this->assertAmounts(['1.80', '1.80', '4.00', '44.35']);
    }

    public function test_overlapping_files_in_one_upload_are_not_added_twice(): void
    {
        $this->import([['TOLL|||', '1.80'], ['TOLL|||', '1.80']], [['TOLL||||', '1.80'], ['TOLL||||', '1.80'], ['TOLL||||', '1.80']]);

        $this->assertAmounts(['1.80', '1.80', '1.80']);
    }

    public function test_reimport_fills_gaps_and_leaves_the_locked_row_alone(): void
    {
        $this->import([['SHOP||||', '4.00']]);
        $locked = Transaction::first();
        $locked->update(['is_locked' => true]);

        $this->import([['SHOP|||', '44.35'], ['SHOP|||', '4.00'], ['SHOP|||', '4.00']]);

        $this->assertAmounts(['4.00', '4.00', '44.35']);
        $this->assertSame('SHOP||||', $locked->fresh()->transaction_detail);
        $this->assertTrue($locked->fresh()->is_locked);
    }

    public function test_reimport_keeps_a_spending_type_changed_by_hand(): void
    {
        $this->import([['SHOP|||', '4.00']]);
        $type = RefSpendingType::create(['code' => 'by_hand', 'name' => 'By hand']);
        Transaction::first()->update(['spending_type_id' => $type->id]);

        $this->import([['SHOP|||', '4.00']]);

        $this->assertSame($type->id, Transaction::sole()->spending_type_id);
    }

    public function test_another_users_matching_row_is_not_reused(): void
    {
        $this->import([['SHOP|||', '4.00']]);
        $this->actingAs(User::factory()->create());
        $this->import([['SHOP|||', '4.00']]);

        $this->assertSame(2, Transaction::count());
        $this->assertSame(1, Transaction::where('user_id', auth()->id())->count());
    }

    private function import(array ...$files): void
    {
        $uploads = array_map(function (array $rows) {
            $csv = "Posting Date,Transaction Date,Transaction Details,Debit(RM),Credit(RM)\n";
            foreach ($rows as [$detail, $debit]) {
                $csv .= "\"19-Sep-2026\",\"17-Sep-2026\",\"{$detail}\",\"{$debit}\",\"\",\n";
            }

            return UploadedFile::fake()->createWithContent('cimb.csv', $csv);
        }, $files);

        $this->post(route('transactions.import'), ['bank_id' => $this->bank->id, 'csv_files' => $uploads])
            ->assertRedirect(route('transactions.index'))
            ->assertSessionHas('import_errors', []);
    }

    private function assertAmounts(array $expected): void
    {
        $this->assertSame($expected, Transaction::orderBy('debit')->pluck('debit')->all());
    }
}
