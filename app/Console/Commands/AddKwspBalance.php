<?php

namespace App\Console\Commands;

use App\Http\Requests\KwspBalanceRequest;
use App\Models\KwspBalance;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class AddKwspBalance extends Command
{
    protected $signature = 'kwsp:add';

    protected $description = 'Add a KWSP balance for a user (asks for the amounts)';

    public function handle(): int
    {
        $emails = User::orderBy('id')->pluck('email')->all();
        if ($emails === []) {
            $this->error('There are no users yet.');

            return self::FAILURE;
        }

        $email = count($emails) === 1 ? $emails[0] : $this->choice('Which user?', $emails);
        $user = User::where('email', $email)->firstOrFail();
        $rules = (new KwspBalanceRequest())->rules();

        $data = [
            'balance_date' => $this->askValid('Balance date (YYYY-MM-DD)', 'balance_date', $rules, now('Asia/Kuala_Lumpur')->format('Y-m-d')),
            'persaraan' => $this->askValid('Akaun Persaraan (RM)', 'persaraan', $rules),
            'sejahtera' => $this->askValid('Akaun Sejahtera (RM)', 'sejahtera', $rules),
            'fleksibel' => $this->askValid('Akaun Fleksibel (RM)', 'fleksibel', $rules),
        ];

        $total = number_format((new KwspBalance($data))->total, 2);
        if (! $this->confirm("Save RM {$total} for {$email} on {$data['balance_date']}? (replaces any balance on that date)", true)) {
            $this->warn('Nothing saved.');

            return self::SUCCESS;
        }

        KwspBalance::record($user->id, $data);
        $this->info("KWSP balance saved: RM {$total}");

        return self::SUCCESS;
    }

    private function askValid(string $question, string $field, array $rules, ?string $default = null): string
    {
        while (true) {
            // Allow amounts pasted with thousands separators, e.g. 1,234.50
            $value = str_replace(',', '', trim((string) $this->ask($question, $default)));
            $validator = Validator::make([$field => $value], [$field => $rules[$field]]);
            if ($validator->passes()) {
                return $value;
            }
            $this->error($validator->errors()->first());
        }
    }
}
