<?php
// app/Models/Tenant.php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

class Tenant extends Model
{
    protected $fillable = [
        'user_id',
        'room_id',
        'approved_reservation_id',
        'rent_rate',
        'status',
        'inactivity_notified_at',
        'removed_at',
    ];

    protected $casts = [
        'rent_rate'              => 'decimal:2',
        'inactivity_notified_at' => 'datetime',
        'removed_at'             => 'datetime',
    ];

    protected static function booted(): void
    {
        // Back to Active (e.g. a new reservation was approved) → the next
        // 6-month inactive spell gets its own email again, and a tenant the
        // admin had removed reappears on the Tenants list.
        static::saving(function (Tenant $tenant) {
            if ($tenant->isDirty('status') && $tenant->status === 'active') {
                $tenant->inactivity_notified_at = null;
                $tenant->removed_at = null;
            }
        });

        // Live: Admin → Tenants table + that tenant's dashboard refresh
        static::saved(fn (Tenant $t) => \App\Events\TenantsUpdated::dispatchOnce($t->user_id));
        static::deleted(fn (Tenant $t) => \App\Events\TenantsUpdated::dispatchOnce($t->user_id));
    }

    // ============================================================
    // RELATIONSHIPS
    // ============================================================

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function approvedReservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class, 'approved_reservation_id');
    }

    // ============================================================
    // ACCESSORS
    // ============================================================

    public function getInitialAttribute(): string
    {
        return strtoupper(substr($this->user->name ?? '?', 0, 1));
    }

    // ============================================================
    // STATUS HELPERS
    // ============================================================

    public static function isApproved(?int $userId = null): bool
    {
        $userId ??= Auth::id();

        if (! $userId) {
            return false;
        }

        return static::where('user_id', $userId)
            ->whereNotNull('approved_reservation_id')
            ->exists();
    }

    /**
     * The stay the tenant's Services belong to: their approved reservation
     * while it is still Approved and its check-out has not passed (current or
     * upcoming). Null once it expired / was cancelled — approved_reservation_id
     * is kept after a stay ends, so it alone does not mean "has a room".
     */
    public static function activeStay(?int $userId = null): ?Reservation
    {
        $userId ??= Auth::id();
        if (! $userId) {
            return null;
        }

        $stay = static::with('approvedReservation')->where('user_id', $userId)->first()?->approvedReservation;

        return $stay && $stay->status === 'Approved' && ! $stay->isStayOver() ? $stay : null;
    }

    /**
     * Does the user still have to pay something? Uses the exact list the
     * tenant sees under "bills to settle" (TenantHomeService::outstandingBills):
     * unpaid / partial / overdue invoices plus the remaining balance of the
     * approved stay that is not invoiced yet. Bills of cancelled / rejected
     * reservations are not owed.
     *
     * A bill whose full payment was sent and is waiting for the admin to
     * verify it counts as paid (Pay Now always sends the whole balance). If
     * the admin rejects that payment the bill is unpaid again, and Services
     * lock again live.
     */
    public static function hasUnsettledBalance(?int $userId = null): bool
    {
        $userId ??= Auth::id();
        $user = $userId ? User::find($userId) : null;
        if (! $user) {
            return false;
        }

        return collect(app(\App\Services\TenantHomeService::class)->outstandingBills($user))
            ->contains(fn ($bill) => $bill['status'] !== 'Pending' && (float) $bill['balance'] > 0.005);
    }

    /**
     * Maintenance / Room Change / Stay Extension: only for a tenant with an
     * active stay (see activeStay) whose bills are fully paid.
     * One rule for the navbar, the Home page and the Services routes.
     */
    public static function canUseServices(?int $userId = null): bool
    {
        return static::activeStay($userId) !== null && ! static::hasUnsettledBalance($userId);
    }

    // ============================================================
    // NEW: Ensure a Tenant row exists for any tenant user
    // ============================================================
    /**
     * Returns the Tenant row for the given user, creating a shell
     * row (status = 'pending', no room) if it doesn't exist yet.
     *
     * This MUST be called for every user with role 'tenant', so that
     * the messaging system (which FKs to tenants.id) works even
     * before the tenant has an approved reservation.
     */
    public static function ensureForUser(User $user): self
    {
        if ($user->role !== 'tenant') {
            throw new \InvalidArgumentException('ensureForUser() only applies to tenant-role users.');
        }

        return static::firstOrCreate(
            ['user_id' => $user->id],
            [
                'room_id'                 => null,
                'approved_reservation_id' => null,
                'rent_rate'               => 0,
                'status'                  => 'active',   // ✅ was 'pending'
            ]
        );
    }

    /**
     * Convenience for controllers: get-or-create the current user's Tenant row.
     */
    public static function ensureForCurrentUser(): ?self
    {
        $user = Auth::user();

        if (! $user || $user->role !== 'tenant') {
            return null;
        }

        return static::ensureForUser($user);
    }

    // ============================================================
    // PAYLOAD FOR REACT MODALS
    // ============================================================

    public function toReactArray(): array
    {
        $user       = $this->user;
        $personal   = $user?->personalInformation;
        $identity   = $user?->identityVerification;
        $reservation = $this->approvedReservation;

        return [
            'id'      => $this->id,
            'name'    => $user->name ?? 'Unknown',
            'initial' => $this->initial,
            'email'   => $user->email ?? '—',
            'phone'   => $user->phone ?? '—',
            'status'  => $this->status,

            'room'          => $this->room?->room_number
                ? 'Room ' . $this->room->room_number
                : '—',
            'check_in'      => $reservation?->check_in?->format('M d, Y')       ?? '—',
            'check_in_time' => $reservation?->check_in_time                     ?? '',
            'check_out'     => $reservation?->check_out?->format('M d, Y')      ?? 'Open-ended',
            'check_out_time' => $reservation?->check_out_time                    ?? '',
            'rent_rate'     => (float) $this->rent_rate,

            'address'          => $personal?->current_address ?? '—',
            'emergency_name'   => $personal?->emergency_name ?? '—',
            'emergency_number' => $personal?->emergency_number ?? '—',

            'id_type'        => $identity?->id_type ?? null,
            'id_status'      => $identity?->status ?? null,
            'id_scan_status' => $identity?->verification_status ?? null,
            'id_number_masked' => $identity?->masked_id_number,
            'id_verified_at' => $identity?->verified_at?->format('M d, Y') ?? null,
            'id_uploaded_at' => $identity?->created_at?->format('M d, Y') ?? null,
            'id_front_url'   => $identity?->id_front
                ? asset('storage/' . $identity->id_front)
                : null,
            'id_back_url'    => $identity?->id_back
                ? asset('storage/' . $identity->id_back)
                : null,
        ];
    }

    // ============================================================
    // TIME ACCESSORS (12-hour display)
    // ============================================================

    public function getCheckInTime12Attribute(): ?string
    {
        return $this->formatTime12($this->approvedReservation?->check_in_time);
    }

    public function getCheckOutTime12Attribute(): ?string
    {
        return $this->formatTime12($this->approvedReservation?->check_out_time);
    }

    private function formatTime12(?string $time): ?string
    {
        if (!$time) {
            return null;
        }

        try {
            return \Carbon\Carbon::parse($time)->format('g:i A');
        } catch (\Throwable $e) {
            return $time;
        }
    }
}
