<?php
// app/Models/Reservation.php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reservation extends Model
{
    use Archivable;

    protected $table = 'reservations';

    protected static function booted(): void
    {
        // Paying off the balance of a stay in progress turns its room from
        // Reserved (partial payment) into Occupied — see Room::syncStatus().
        // A bed booked / freed doesn't change the Room row, so tell the
        // landing page + Explore directly (one broadcast per request).
        $roomsChanged = function (Reservation $r) {
            if ($r->room_id && ($r->wasRecentlyCreated || $r->wasChanged(['status', 'room_id', 'room_bed_id', 'check_in', 'check_out']) || ! $r->exists)) {
                \App\Events\PublicRoomsUpdated::dispatchOnce();
            }
        };
        static::saved($roomsChanged);
        static::deleted($roomsChanged);

        static::updated(function (Reservation $r) {
            if ($r->wasChanged('remaining') && $r->status === 'Approved') {
                try {
                    $r->room?->syncStatus();
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        });
    }

    protected $fillable = [
        'reference_no',
        'reservation_number',
        'user_id',
        'room_id',
        'tenant_name',
        'tenant_initial',
        'avatar_bg',
        'avatar_color',
        'email',
        'phone',
        'desired_room',
        'room_bed_id',
        'check_in',
        'check_in_time',
        'check_out',
        'check_out_time',
        'has_companion',
        'total_charges',
        'reservation_fee',
        'payment_option',
        'payment_method',
        'remaining',
        'request_details',
        'admin_notes',
        'proof_of_payment',
        'status',
        'processed_by',
        'processed_at',
        'expires_at',
    ];

    protected $casts = [
        'check_in'        => 'date',
        'check_out'       => 'date',
        'processed_at'    => 'datetime',
        'expires_at'      => 'datetime',
        'balance_tracked_at'       => 'datetime',
        'balance_reminder_sent_at' => 'datetime',
        'cancelled_at'             => 'datetime',
        'cancellation_sms_sent_at' => 'datetime',
        'total_charges'   => 'decimal:2',
        'reservation_fee' => 'decimal:2',
        'remaining'       => 'decimal:2',
        'has_companion'   => 'boolean',
        'created_at'      => 'datetime',
        'updated_at'      => 'datetime',
    ];

    // ---- Relationships ----

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    // ---- Accessors ----

    public function getStatusClassAttribute(): string
    {
        return match ($this->status) {
            'Pending'  => 'bg-amber-100 text-amber-700',
            'Approved' => 'bg-green-100 text-green-600',
            'Rejected' => 'bg-rose-100 text-rose-600',
            'Expired'  => 'bg-slate-100 text-slate-500',
            'Cancelled' => 'bg-rose-100 text-rose-600',
            default    => 'bg-slate-100 text-slate-500',
        };
    }

    public function getStatusIconAttribute(): string
    {
        return match ($this->status) {
            'Pending'  => 'fa-regular fa-clock',
            'Approved' => 'fa-regular fa-circle-check',
            'Rejected' => 'fa-regular fa-circle-xmark',
            'Expired'  => 'fa-regular fa-clock',
            'Cancelled' => 'fa-solid fa-ban',
            default    => 'fa-regular fa-circle',
        };
    }

    public function getFormattedTotalChargesAttribute(): string
    {
        return '₱' . number_format((float) $this->total_charges, 2);
    }

    public function getFormattedRemainingAttribute(): string
    {
        return '₱' . number_format((float) $this->remaining, 2);
    }

    /**
     * What the tenant has paid on this booking so far, not just the upfront
     * fee. After a 50% down payment, the remaining balance paid later
     * through Billing counts too, so a fully paid stay reads 100%.
     */
    public function amountPaid(): float
    {
        $total = (float) $this->total_charges;
        $paid  = max((float) $this->reservation_fee, $total - (float) $this->remaining);

        // Billing is the record of the money: a Paid invoice means fully paid
        $invoices = Invoice::query()->forRef((string) $this->reference_no)
            ->whereIn('status', ['Paid', 'Partial'])
            ->get(['status', 'amount_paid']);
        if ($invoices->contains('status', 'Paid')) {
            $paid = $total;
        } elseif ($invoices->isNotEmpty()) {
            $paid = max($paid, (float) $invoices->max('amount_paid'));
        }

        return round(min($total, max(0, $paid)), 2);
    }

    /** What is still owed (total − amountPaid()). */
    public function balanceDue(): float
    {
        return round(max(0, (float) $this->total_charges - $this->amountPaid()), 2);
    }

    public function getFormattedFeeAttribute(): string
    {
        return '₱' . number_format((float) $this->reservation_fee, 0);
    }

    /**
     * The exact moment the stay ends: check-out date + check-out time
     * (falls back to the configured default check-out time).
     */
    public function checkOutAt(): ?\Carbon\Carbon
    {
        if (! $this->check_out) {
            return null;
        }

        $time = trim((string) ($this->check_out_time ?: config('services.balance_reminders.default_check_out_time', '12:00')));

        try {
            return \Carbon\Carbon::parse($this->check_out->toDateString() . ' ' . $time);
        } catch (\Throwable $e) {
            return $this->check_out->copy()->endOfDay();
        }
    }

    /** True once an Approved stay has passed its check-out moment. */
    public function isStayOver(): bool
    {
        $at = $this->checkOutAt();
        return $at !== null && $at->isPast();
    }

    /** The exact moment the stay starts: check-in date + check-in time. */
    public function checkInAt(): ?\Carbon\Carbon
    {
        if (! $this->check_in) {
            return null;
        }

        $time = trim((string) ($this->check_in_time ?: config('services.balance_reminders.default_check_in_time', '14:00')));

        try {
            return \Carbon\Carbon::parse($this->check_in->toDateString() . ' ' . $time);
        } catch (\Throwable $e) {
            return $this->check_in->copy()->startOfDay();
        }
    }

    /** Check-in moment reached (the guest is actually in the room now or was). */
    public function hasStarted(): bool
    {
        $at = $this->checkInAt();
        return $at === null || ! $at->isFuture();
    }

    /** Approved and in progress right now: checked in, not yet checked out. */
    public function isCurrentStay(): bool
    {
        return $this->status === 'Approved' && $this->hasStarted() && ! $this->isStayOver();
    }

    /** Approved but the check-in moment is still ahead. */
    public function isUpcomingStay(): bool
    {
        return $this->status === 'Approved' && ! $this->hasStarted();
    }

    public function getStayPeriodAttribute(): string
    {
        $in  = $this->check_in?->format('M j, Y')  ?? '—';
        $out = $this->check_out?->format('M j, Y') ?? 'Open-ended';
        return $in . ' – ' . $out;
    }

    public function getStayDurationAttribute(): ?int
    {
        if (! $this->check_in || ! $this->check_out) return null;
        return max(1, $this->check_in->diffInDays($this->check_out) + 1);
    }

    public function getFormattedCheckInAttribute(): string
    {
        $date = $this->check_in?->format('M j, Y') ?? '—';
        return $this->check_in_time ? $date . ' · ' . self::time12($this->check_in_time) : $date;
    }

    public function getFormattedCheckOutAttribute(): string
    {
        if (! $this->check_out) return 'Open-ended';
        $date = $this->check_out->format('M j, Y');
        return $this->check_out_time ? $date . ' · ' . self::time12($this->check_out_time) : $date;
    }

    /** Stored times are "14:00" / "14:00:00": always show them as "2:00 PM". */
    public static function time12(?string $time): string
    {
        $time = trim((string) $time);
        if ($time === '') return '';
        try {
            return \Illuminate\Support\Carbon::parse($time)->format('g:i A');
        } catch (\Throwable) {
            return $time;
        }
    }

    public function getProofUrlAttribute(): ?string
    {
        return $this->proof_of_payment
            ? asset('storage/' . $this->proof_of_payment)
            : null;
    }

    // ---- Scopes ----

    public function scopePending($query)
    {
        return $query->where('status', 'Pending');
    }
    public function scopeApproved($query)
    {
        return $query->where('status', 'Approved');
    }
    public function scopeRejected($query)
    {
        return $query->where('status', 'Rejected');
    }
    public function scopeExpired($query)
    {
        return $query->where('status', 'Expired');
    }

    public function scopeFilter($query, array $filters)
    {
        return $query
            ->when($filters['search'] ?? null, function ($q, $search) {
                $q->where(function ($q) use ($search) {
                    $q->where('tenant_name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('desired_room', 'like', "%{$search}%")
                        ->orWhere('reference_no', 'like', "%{$search}%")
                        ->orWhere('reservation_number', 'like', "%{$search}%");
                });
            })
            ->when($filters['status'] ?? null, function ($q, $status) {
                $q->where('status', $status);
            });
    }

    // ---- Helpers ----

    /**
     * Per-day rent for this booking, stored as the tenant's rent_rate on
     * approval and used to price stay extensions.
     *
     * total_charges is the price of the WHOLE stay, so it must never be used
     * as a daily rate. Barkada rooms are a flat nightly rate (+ ₱150 per extra
     * occupant per night), so total ÷ nights gives that night rate. Solo rooms
     * are the daily rent + ₱150 per night when the tenant has a companion.
     * Bedspace is the bed's daily rent (no companion option).
     */
    public function dailyRate(): float
    {
        $room = $this->room;
        $roomRate = (float) ($room?->daily_rent ?? 0);

        $nights = ($this->check_in && $this->check_out)
            ? max(1, (int) $this->check_in->diffInDays($this->check_out))
            : 0;

        $isBarkada = $room && str_contains((string) $room->room_type, 'Barkada');

        if ($nights > 0 && ($isBarkada || $roomRate <= 0)) {
            return round((float) $this->total_charges / $nights, 2);
        }

        $isBedspace = $room && $room->room_type === 'Bedspace';
        if ($this->has_companion && !$isBarkada && !$isBedspace) {
            return $roomRate + 150;
        }

        return $roomRate;
    }

    public static function generateReferenceNo(): string
    {
        $lastId = static::max('id') ?? 0;

        // Optional: Add a safety loop in case of duplicates
        $nextId = $lastId + 1;
        while (static::where('reference_no', '#RSV-' . (100 + $nextId))->exists()) {
            $nextId++;
        }

        return '#RSV-' . (100 + $nextId);
    }

    public static function generateReservationNumber(): string
    {
        $lastId = static::max('id') ?? 0;
        $year = now()->format('Y');

        $nextId = $lastId + 1;

        // Safety loop: Keep incrementing until we find an unused number
        while (
            static::where('reservation_number', 'RSV-' . $year . '-' . str_pad($nextId, 5, '0', STR_PAD_LEFT))->exists()
        ) {
            $nextId++;
        }

        return 'RSV-' . $year . '-' . str_pad($nextId, 5, '0', STR_PAD_LEFT);
    }

    public static function makeAvatar(string $name): array
    {
        $initial = strtoupper(substr($name, 0, 1));

        $palette = [
            'bg-teal-100'   => 'text-teal-600',
            'bg-sky-100'    => 'text-sky-600',
            'bg-green-100'  => 'text-green-600',
            'bg-purple-100' => 'text-purple-600',
            'bg-amber-100'  => 'text-amber-600',
        ];

        $keys  = array_keys($palette);
        $index = ord($initial) % count($keys);

        return [
            'initial' => $initial,
            'bg'      => $keys[$index],
            'color'   => $palette[$keys[$index]],
        ];
    }

    /**
     * Whether the reservation's remaining balance has been fully settled.
     */
    public function isRemainingSettled(): bool
    {
        return (float) $this->remaining <= 0.005;
    }

    /**
     * Whether the reservation has an outstanding remaining balance
     * that has NOT yet been invoiced.
     */
    public function hasUnbilledRemaining(): bool
    {
        if ((float) $this->remaining <= 0.005) {
            return false;
        }

        $billed = (float) \App\Models\Invoice::where('tenant_id', $this->user?->tenant?->id)
            ->where(function ($q) {
                $q->where('description', 'like', '%remaining%')
                    ->orWhere(fn ($ref) => $ref->forRef($this->reference_no));
            })
            ->sum('balance');

        return ($this->remaining - $billed) > 0.005;
    }

    public function toReactArray(): array
    {
        return [
            // NEW — needed by ReservationsModals.jsx so
            // /admin/reservations/{id}/approve hits the correct record.
            'id'              => $this->id,
            'key'             => $this->reference_no,
            'name'            => $this->tenant_name,
            'initial'         => $this->tenant_initial,
            'bg'              => $this->avatar_bg,
            'color'           => $this->avatar_color,
            'subCode'         => $this->reference_no,
            'resNumber'       => $this->reservation_number,
            'email'           => $this->email,
            'phone'           => $this->phone,
            'desiredRoom'     => 'Desired Room: ' . $this->desired_room,
            'bedId'           => $this->room_bed_id ? 'Room/Bed ID: ' . $this->room_bed_id : 'Room/Bed ID: N/A',
            'room'            => $this->desired_room,
            'checkin'         => $this->check_in?->format('M j, Y') ?? '-',
            'checkout'        => $this->check_out?->format('M j, Y') ?? 'Open-ended',
            'stayPeriod'      => $this->stay_period,
            'stayDuration'    => $this->stay_duration,
            'formattedCheckIn' => $this->formatted_check_in,
            'formattedCheckOut' => $this->formatted_check_out,
            'submitted'       => 'Submitted: ' . $this->created_at?->format('F j, Y'),
            'requestDetails'  => $this->request_details ?? '',
            'totalCharges'    => $this->formatted_total_charges,
            'paymentOption'   => $this->payment_option,
            // What is really paid / owed (counts balance payments made in Billing)
            'amountPaid'      => '₱' . number_format($this->amountPaid(), 2),
            'remaining'       => '₱' . number_format($this->balanceDue(), 2),
            'paymentMethod'   => $this->payment_method,
            'fee'             => $this->formatted_fee,
            'hasCompanion'    => $this->has_companion,
            'statusText'      => $this->status,
            'statusClass'     => $this->status_class,
            'statusIcon'      => $this->status_icon,
            'adminNotes'      => $this->admin_notes ?? '',
            'proofUrl'        => $this->proof_url,
        ];
    }
}
