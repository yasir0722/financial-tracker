<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Receipt extends Model
{
    use HasFactory;

    public const EXTRACTION_AWAITING = 'awaiting_extraction';
    public const EXTRACTION_PROCESSING = 'processing';
    public const EXTRACTION_EXTRACTED = 'extracted';
    public const EXTRACTION_FAILED = 'failed';

    public const RECONCILIATION_PENDING = 'pending';
    public const RECONCILIATION_POSSIBLE_MATCH = 'possible_match';
    public const RECONCILIATION_NEEDS_REVIEW = 'needs_review';
    public const RECONCILIATION_LINKED_EXISTING = 'linked_existing';
    public const RECONCILIATION_TRANSACTION_CREATED = 'transaction_created';
    public const RECONCILIATION_IGNORED = 'ignored';

    protected $fillable = [
        'user_id',
        'source',
        'file_disk',
        'file_path',
        'original_filename',
        'mime_type',
        'file_size',
        'file_sha256',
        'captured_at',
        'extraction_status',
        'reconciliation_status',
        'merchant',
        'receipt_date',
        'subtotal',
        'tax_amount',
        'discount',
        'total_amount',
        'currency',
        'payment_method',
        'reference',
        'line_items',
        'suggested_spending_type_id',
        'edited_fields',
        'defer_until',
        'review_note',
        'reviewed_at',
        'creation_idempotency_key',
        'creation_request_hash',
        'deletion_requested_at',
    ];

    protected $casts = [
        'captured_at' => 'datetime',
        'receipt_date' => 'date',
        'subtotal' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'discount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'line_items' => 'array',
        'edited_fields' => 'array',
        'defer_until' => 'datetime',
        'reviewed_at' => 'datetime',
        'deletion_requested_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function suggestedSpendingType(): BelongsTo
    {
        return $this->belongsTo(RefSpendingType::class, 'suggested_spending_type_id');
    }

    public function extractions(): HasMany
    {
        return $this->hasMany(ReceiptExtraction::class);
    }

    public function transactionLink(): HasOne
    {
        return $this->hasOne(ReceiptTransactionLink::class);
    }

    public function matchCandidates(): HasMany
    {
        return $this->hasMany(ReceiptMatchCandidate::class);
    }

    /** Identifies the saved details, so a stale form cannot overwrite newer values. */
    public function detailsVersion(): string
    {
        return hash('sha256', json_encode([
            $this->merchant,
            $this->receipt_date?->toDateString(),
            $this->total_amount,
            $this->currency,
        ]));
    }

    public function canEditDetails(): bool
    {
        return in_array($this->extraction_status, [self::EXTRACTION_EXTRACTED, self::EXTRACTION_FAILED], true)
            && !in_array($this->reconciliation_status, [
                self::RECONCILIATION_LINKED_EXISTING,
                self::RECONCILIATION_TRANSACTION_CREATED,
                self::RECONCILIATION_IGNORED,
            ], true);
    }

    public function isDeletionRequested(): bool
    {
        return $this->deletion_requested_at !== null;
    }
}
