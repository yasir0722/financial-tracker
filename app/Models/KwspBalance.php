<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KwspBalance extends Model
{
    protected $fillable = ['user_id', 'balance_date', 'persaraan', 'sejahtera', 'fleksibel'];

    protected $casts = [
        'balance_date' => 'date:Y-m-d',
        'persaraan' => 'decimal:2',
        'sejahtera' => 'decimal:2',
        'fleksibel' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getTotalAttribute(): float
    {
        return round((float) $this->persaraan + (float) $this->sejahtera + (float) $this->fleksibel, 2);
    }
}
