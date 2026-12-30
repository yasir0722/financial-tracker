<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReceiptMatchCandidate extends Model
{
    protected $fillable = [
        'receipt_id',
        'transaction_id',
        'evidence_hash',
        'state',
        'evidence',
        'suggested_at',
        'rejected_at',
    ];

    protected $casts = [
        'evidence' => 'array',
        'suggested_at' => 'datetime',
        'rejected_at' => 'datetime',
    ];

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }
}
