<?php

namespace App\Http\Controllers;

use App\Http\Requests\KwspBalanceRequest;
use App\Models\Bank;
use App\Models\KwspBalance;
use App\Models\Transaction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;

class InvestmentController extends Controller
{
    /**
     * Show yearly growth charts for investment accounts (e.g. Tabung Haji, ASB, KWSP)
     */
    public function index()
    {
        $userId = auth()->id();
        $investmentBanks = Bank::where('is_investment', true)->orderBy('name')->get();

        $chartData = [];
        $yearlySummary = [];

        foreach ($investmentBanks as $bank) {
            $transactions = Transaction::where('user_id', $userId)
                ->where('bank_id', $bank->id)
                ->whereNotNull('balance')
                ->orderBy('transaction_date')
                ->get(['transaction_date', 'balance'])
                ->toBase();

            $this->addInvestment($chartData, $yearlySummary, $bank->id, $bank->name, $transactions->map(fn ($t) => [
                'date' => $t->transaction_date,
                'balance' => (float) $t->balance,
            ]));
        }

        $kwspBalances = KwspBalance::where('user_id', $userId)->orderBy('balance_date')->get();
        $latestKwsp = $kwspBalances->last();

        $this->addInvestment($chartData, $yearlySummary, 'kwsp', 'KWSP', $kwspBalances->toBase()->map(fn ($b) => [
            'date' => $b->balance_date,
            'balance' => $b->total,
        ]));

        return view('investments.index', compact('investmentBanks', 'chartData', 'yearlySummary', 'latestKwsp'));
    }

    /**
     * Save a KWSP balance snapshot; entering the same date again corrects it
     */
    public function storeKwsp(KwspBalanceRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $balance = KwspBalance::where('user_id', auth()->id())
            ->whereDate('balance_date', $data['balance_date'])
            ->first() ?? new KwspBalance(['user_id' => auth()->id()]);
        $balance->fill($data)->save();

        return redirect()->route('investments.index')->with('success', 'KWSP balance saved.');
    }

    /**
     * Add chart data and yearly summary for one account from its dated balances (oldest first)
     */
    private function addInvestment(array &$chartData, array &$yearlySummary, int|string $key, string $name, Collection $points): void
    {
        if ($points->isEmpty()) {
            return;
        }

        $chartData[$key] = [
            'name' => $name,
            'labels' => $points->map(fn ($p) => $p['date']->format('Y-m-d'))->values(),
            'balances' => $points->pluck('balance')->values(),
        ];

        $byYear = $points->groupBy(fn ($p) => $p['date']->format('Y'));
        $years = $byYear->keys()->sort()->values();
        $summary = [];

        foreach ($years as $yearIndex => $year) {
            $start = $byYear[$year]->first();
            $nextYear = $years->get($yearIndex + 1);
            $end = $nextYear !== null ? $byYear[$nextYear]->first() : $byYear[$year]->last();
            $increase = round($end['balance'] - $start['balance'], 2);

            $summary[] = [
                'year' => $year,
                'start_balance' => $start['balance'],
                'start_date' => $start['date']->format('Y-m-d'),
                'end_balance' => $end['balance'],
                'end_date' => $end['date']->format('Y-m-d'),
                'end_date_label' => $end['date']->format('d M Y'),
                'increase' => $increase,
                'growth_percent' => $start['balance'] != 0 ? round(($increase / $start['balance']) * 100, 2) : null,
            ];
        }

        $latest = $points->last();
        $yearlySummary[$key] = [
            'name' => $name,
            'latest_balance' => $latest['balance'],
            'latest_date' => $latest['date']->format('Y-m-d'),
            'latest_date_label' => $latest['date']->format('d M Y'),
            'years' => $summary,
        ];
    }
}
