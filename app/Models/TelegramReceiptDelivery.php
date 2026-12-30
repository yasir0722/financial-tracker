<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TelegramReceiptDelivery extends Model
{
    protected $fillable = [
        'source_key',
        'event_id',
        'receipt_id',
        'status',
        'lease_expires_at',
        'error_code',
    ];

    protected $casts = [
        'lease_expires_at' => 'datetime',
    ];

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
    }
}
