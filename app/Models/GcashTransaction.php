<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A GCash receipt accepted as payment proof (see GcashReceiptGuard). */
class GcashTransaction extends Model
{
    protected $fillable = [
        'reference_number', 'user_id', 'invoice_id', 'purpose', 'amount', 'expected_amount',
        'recipient', 'recipient_number', 'sent_at', 'status', 'receipt_hash',
    ];

    protected $casts = [
        'invoice_id'      => 'integer',
        'amount'          => 'decimal:2',
        'expected_amount' => 'decimal:2',
        'sent_at'         => 'datetime',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
