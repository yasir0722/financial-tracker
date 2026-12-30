<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReceiptExtraction extends Model
{
    protected $fillable = [
        'receipt_id',
        'attempt_number',
        'job_key',
        'status',
        'provider',
        'model_version',
        'ocr_text',
        'extracted_data',
        'confidence',
        'validation_issues',
        'error_code',
        'error_summary',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'extracted_data' => 'array',
        'confidence' => 'array',
        'validation_issues' => 'array',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
    }
}
