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

    /**
     * Save a user's balance; the same date replaces the earlier one
     */
    public static function record(int $userId, array $data): self
    {
        $balance = static::where('user_id', $userId)
            ->whereDate('balance_date', $data['balance_date'])
            ->first() ?? new static(['user_id' => $userId]);
        $balance->fill($data)->save();

        return $balance;
    }

    public function getTotalAttribute(): float
    {
        return round((float) $this->persaraan + (float) $this->sejahtera + (float) $this->fleksibel, 2);
    }
}
