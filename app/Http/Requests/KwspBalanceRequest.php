<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class KwspBalanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        $amount = ['required', 'numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'];

        return [
            'balance_date' => ['required', 'date_format:Y-m-d'],
            'persaraan' => $amount,
            'sejahtera' => $amount,
            'fleksibel' => $amount,
        ];
    }
}
