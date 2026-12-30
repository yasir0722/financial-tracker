<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Bank;
use App\Models\KwspBalance;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KwspBalanceTest extends TestCase
{
    use RefreshDatabase;

    private array $balance = [
        'balance_date' => '2026-12-31',
        'persaraan' => '1000.10',
        'sejahtera' => '200.20',
        'fleksibel' => '30.30',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifyCsrfToken::class);
    }

    public function test_balance_is_saved_and_shown_without_creating_a_transaction(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('investments.kwsp.store'), $this->balance)
            ->assertRedirect(route('investments.index'));

        $this->get(route('investments.index'))->assertOk()
            ->assertSee('RM 1,230.60')->assertSee('RM 1,000.10')->assertSee('RM 200.20')->assertSee('RM 30.30');
        $this->assertSame(0, Transaction::count());
    }

    public function test_same_date_replaces_balance_and_new_date_adds_history(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->post(route('investments.kwsp.store'), $this->balance);
        $this->post(route('investments.kwsp.store'), ['persaraan' => '1100.10'] + $this->balance);
        $this->assertSame(1, KwspBalance::count());
        $this->assertSame(1330.60, KwspBalance::first()->total);

        $this->post(route('investments.kwsp.store'), ['balance_date' => '2027-01-31'] + $this->balance);
        $this->assertSame(2, KwspBalance::count());
    }

    public function test_balance_is_private_to_its_user(): void
    {
        $this->actingAs(User::factory()->create())->post(route('investments.kwsp.store'), $this->balance);

        $this->actingAs(User::factory()->create())->get(route('investments.index'))
            ->assertOk()->assertDontSee('1,230.60');
    }

    public function test_invalid_amount_is_rejected(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('investments.kwsp.store'), ['fleksibel' => '-1'] + $this->balance)
            ->assertSessionHasErrors('fleksibel');
        $this->assertSame(0, KwspBalance::count());
    }

    public function test_command_asks_again_after_a_bad_amount_and_saves(): void
    {
        $user = User::factory()->create();

        $this->artisan('kwsp:add')
            ->expectsQuestion('Balance date (YYYY-MM-DD)', '2026-12-31')
            ->expectsQuestion('Akaun Persaraan (RM)', 'abc')
            ->expectsQuestion('Akaun Persaraan (RM)', '1,000.10')
            ->expectsQuestion('Akaun Sejahtera (RM)', '200.20')
            ->expectsQuestion('Akaun Fleksibel (RM)', '30.30')
            ->expectsConfirmation("Save RM 1,230.60 for {$user->email} on 2026-12-31? (replaces any balance on that date)", 'yes')
            ->assertSuccessful();

        $this->assertSame(1230.60, KwspBalance::where('user_id', $user->id)->sole()->total);
    }

    public function test_existing_investment_yearly_summary_is_unchanged(): void
    {
        $user = User::factory()->create();
        $bank = Bank::factory()->create(['name' => 'Tabung Haji', 'is_investment' => true]);
        foreach (['2025-01-10' => 1000, '2025-12-10' => 1400, '2026-01-10' => 1500, '2026-06-10' => 1800] as $date => $amount) {
            Transaction::factory()->for($user)->create([
                'bank_id' => $bank->id, 'transaction_date' => $date, 'posted_date' => $date, 'balance' => $amount,
            ]);
        }

        $summary = $this->actingAs($user)->get(route('investments.index'))->assertOk()->viewData('yearlySummary')[$bank->id];

        $this->assertSame(1800.0, $summary['latest_balance']);
        $this->assertSame([500.0, 300.0], array_column($summary['years'], 'increase'));
        $this->assertSame(['2026-01-10', '2026-06-10'], array_column($summary['years'], 'end_date'));
    }
}
