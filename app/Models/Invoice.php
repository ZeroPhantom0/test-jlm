<?php
// app/Models/Invoice.php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Invoice extends Model
{
    use SoftDeletes, Archivable;

    protected $table = 'invoices';

    protected $fillable = [
        'transaction_no',
        'tenant_id',
        'room_id',
        'tenant_name',
        'room_number',
        'description',
        'check_in',
        'check_out',
        'rate_per_day',
        'days',
        'total_amount',
        'amount_paid',
        'pending_amount',
        'balance',
        'due_date',
        'payment_method',
        'status',
        'receipt_no',
        'receipt_path',
        'date_paid',
        'verified_by',
        'verified_at',
    ];

    protected $casts = [
        'check_in'     => 'datetime',
        'check_out'    => 'datetime',
        'due_date'     => 'date',
        'date_paid'    => 'date',
        'verified_at'  => 'datetime',
        'rate_per_day' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'amount_paid'  => 'decimal:2',
        'pending_amount' => 'decimal:2',
        'balance'      => 'decimal:2',
        'days'         => 'integer',
        'created_at'   => 'datetime',
        'updated_at'   => 'datetime',
        'deleted_at'   => 'datetime',
        'was_overdue_notified_at' => 'datetime',
    ];

    // ---- Relationships ----

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    // ---- Accessors ----

    public function getReceiptUrlAttribute(): ?string
    {
        return $this->receipt_path
            ? asset('storage/' . $this->receipt_path)
            : null;
    }

    public function getStatusClassAttribute(): string
    {
        return match ($this->status) {
            'Unpaid'  => 'bg-amber-100 text-amber-700',
            'Overdue' => 'bg-rose-100 text-rose-600',
            'Partial' => 'bg-yellow-100 text-yellow-700',
            'Pending' => 'bg-blue-100 text-blue-600',
            'Paid'    => 'bg-green-100 text-green-600',
            default   => 'bg-slate-100 text-slate-500',
        };
    }

    public function getFormattedTotalAttribute(): string
    {
        return '₱' . number_format((float) $this->total_amount, 0);
    }

    public function getFormattedPaidAttribute(): string
    {
        return '₱' . number_format((float) $this->amount_paid, 0);
    }

    public function getFormattedBalanceAttribute(): string
    {
        return '₱' . number_format((float) $this->balance, 0);
    }

    public function getFormattedRateAttribute(): string
    {
        return '₱ ' . number_format((float) $this->rate_per_day, 0) . '/day';
    }

    public function getFormattedDaysAttribute(): string
    {
        return $this->days . ' ' . ($this->days === 1 ? 'day' : 'days');
    }

    // ---- Scopes ----

    /**
     * Invoices whose description carries exactly this reference
     * ("#RSV-100" / "#RC-3" / "#SE-1"). A plain LIKE '%#RSV-100%' also
     * matches "#RSV-1000"…"#RSV-1009", so rule out a digit right after it.
     * Portable (no REGEXP) so it works on MySQL and SQLite alike.
     */
    public function scopeForRef($query, string $ref)
    {
        $query->where('description', 'like', '%' . $ref . '%');
        foreach (range(0, 9) as $digit) {
            $query->where('description', 'not like', '%' . $ref . $digit . '%');
        }

        return $query;
    }

    /** Everything except invoices carrying exactly this reference. */
    public function scopeWithoutRef($query, string $ref)
    {
        return $query->where(function ($q) use ($ref) {
            $q->whereNull('description')
                ->orWhere('description', 'not like', '%' . $ref . '%')
                ->orWhere(function ($q2) use ($ref) {
                    // Contains a longer reference only (e.g. #RSV-1000 vs #RSV-100)
                    foreach (range(0, 9) as $digit) {
                        $q2->orWhere('description', 'like', '%' . $ref . $digit . '%');
                    }
                });
        });
    }

    public function scopeUnpaid($query)
    {
        return $query->where('status', 'Unpaid');
    }

    public function scopePaid($query)
    {
        return $query->where('status', 'Paid');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'Pending');
    }

    public function scopeOverdue($query)
    {
        return $query->where('status', 'Overdue');
    }

    public function scopeRemainingBalance($query)
    {
        return $query->where(function ($q) {
            $q->where('description', 'like', '%remaining%')
                ->orWhere('description', 'like', '%reservation%');
        });
    }

    public function scopeFilter($query, array $filters)
    {
        return $query
            ->when($filters['search'] ?? null, function ($q, $search) {
                $q->where(function ($q) use ($search) {
                    $q->where('transaction_no', 'like', "%{$search}%")
                        ->orWhere('tenant_name', 'like', "%{$search}%")
                        ->orWhere('room_number', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->when($filters['status'] ?? null, function ($q, $status) {
                $q->where('status', $status);
            })
            ->when($filters['payment_method'] ?? null, function ($q, $method) {
                $q->where('payment_method', $method);
            });
    }

    // ---- Helpers ----

    public function isRemainingBalance(): bool
    {
        $desc = strtolower($this->description ?? '');
        return str_contains($desc, 'remaining') || str_contains($desc, 'reservation');
    }

    /**
     * Where the bill came from, read from its description reference:
     *   #RC-…  → Services · Room Change
     *   #SE-…  → Services · Stay Extension
     *   #RSV-… / "reservation" / "remaining" → Reservation
     *   anything else → a bill the admin created by hand.
     *
     * @return array{group: string, label: string, ref: ?string}
     */
    public function source(): array
    {
        $desc = (string) $this->description;
        $ref  = preg_match('/#?((?:RSV|RC|SE)-\d+)/i', $desc, $m) ? '#' . strtoupper($m[1]) : null;
        $low  = strtolower($desc);

        return match (true) {
            str_contains($desc, '#RC-') || str_contains($low, 'room change')
                => ['group' => 'Services', 'label' => 'Room Change', 'ref' => $ref],
            str_contains($desc, '#SE-') || str_contains($low, 'stay extension')
                => ['group' => 'Services', 'label' => 'Stay Extension', 'ref' => $ref],
            str_contains($desc, '#RSV-') || $this->isRemainingBalance()
                => ['group' => 'Reservation', 'label' => 'Reservation', 'ref' => $ref],
            default
                => ['group' => 'Manual', 'label' => 'Added by admin', 'ref' => $ref],
        };
    }

    /**
     * Full or partial: Paid → Full, Partial → Partial; a Pending payment is
     * Full if it covers the rest of the bill. Null = nothing paid yet.
     */
    public function paymentType(): ?string
    {
        $total = (float) $this->total_amount;
        $paid  = (float) $this->amount_paid;

        return match ($this->status) {
            'Paid'    => 'Full',
            'Partial' => 'Partial',
            'Pending' => ($paid + (float) $this->pending_amount + 0.005 >= $total) ? 'Full' : 'Partial',
            default   => $paid > 0 ? 'Partial' : null,
        };
    }

    public static function generateTransactionNo(string $prefix = 'tn'): string
    {
        // withTrashed() ensures we count rejected/deleted invoices too
        $lastId = static::withTrashed()->max('id') ?? 0;

        // Safety loop just in case
        $nextId = $lastId + 1;
        while (static::withTrashed()->where('transaction_no', $prefix . '-' . (100 + $nextId))->exists()) {
            $nextId++;
        }

        return $prefix . '-' . (100 + $nextId);
    }

    public function toReactArray(): array
    {
        return [
            'tn'             => $this->transaction_no,
            'description'    => $this->description,
            'tenant'         => $this->tenant_name,
            'room'           => $this->room_number,
            'total'          => $this->formatted_total,
            'rate'           => $this->formatted_rate,
            'paid'           => $this->formatted_paid,
            'days'           => $this->formatted_days,
            'balance'        => $this->formatted_balance,
            'due'            => $this->due_date?->format('M d, Y') ?? '-',
            'status'         => $this->status,
            'check_in'       => $this->check_in?->format('m-d-Y h:i A') ?? '-',
            'check_out'      => $this->check_out?->format('m-d-Y h:i A') ?? '-',
            'payment_method' => $this->payment_method,
            'receipt_url'    => $this->receipt_url,
            'is_remaining'   => $this->isRemainingBalance(),
            'receipt_no'     => $this->receipt_no,
            'date_paid'      => $this->date_paid?->format('M d, Y') ?? null, // Send null so frontend can fallback
        ];
    }
}
