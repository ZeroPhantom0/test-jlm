<?php
// app/Http/Controllers/Tenant/TenantReservationController.php

namespace App\Http\Controllers\Tenant;

use App\Support\InputRules;
use App\Events\InvoiceUpdated;
use App\Events\ReservationUpdated;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\Tenant;
use App\Services\GcashReceiptGuard;
use App\Services\TenantHomeService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class TenantReservationController extends Controller
{
    public function index()
    {
        $user   = Auth::user();
        $tenant = Tenant::where('user_id', $user->id)->first();

        $allMyReservations = $this->allMyReservations($user);

        return view('tenants.reservations', [
            'tenant'         => $tenant,
            'myReservations' => $this->buildReservationCards($allMyReservations),
            'bills'          => app(TenantHomeService::class)->outstandingBills($user),
            'reservations'   => $this->reservationsForReact($allMyReservations),
            'roomInfo'       => $this->roomInfo($user),
        ]);
    }

    /**
     * "Room Information" card: the room of the tenant's active stay (current
     * or upcoming, see Tenant::activeStay), or null when they have none.
     */
    private function roomInfo($user): ?array
    {
        $stay = Tenant::activeStay($user->id);
        if (! $stay) {
            return null;
        }

        $stay->loadMissing('room.virtualTour');
        $room = $stay->room;
        $tour = $room?->virtualTour?->status === 'Published' ? $room->virtualTour : null;

        $checkIn  = $stay->checkInAt();
        $checkOut = $stay->checkOutAt();
        $started  = $stay->hasStarted();

        // Stay progress (by calendar day)
        $totalDays = $stay->check_in && $stay->check_out
            ? max(1, (int) $stay->check_in->diffInDays($stay->check_out))
            : null;
        $dayNow = $started && $stay->check_in
            ? min($totalDays ?? PHP_INT_MAX, (int) $stay->check_in->copy()->startOfDay()->diffInDays(now()->startOfDay()) + 1)
            : 0;

        $balance = $stay->balanceDue();

        return [
            'title'       => $room ? $room->room_type . ' – Room ' . $room->room_number : ($stay->desired_room ?: 'Your room'),
            'reference'   => $stay->reference_no,
            'roomNumber'  => $room?->room_number ?? $stay->desired_room,
            'roomType'    => $room?->room_type,
            'floor'       => $room?->floor,
            'bed'         => $stay->room_bed_id,
            'capacity'    => $room?->total_beds,
            'dailyRent'   => $room ? (float) $room->daily_rent : null,
            'img'         => $room ? \App\Services\RoomCatalogService::tourImage($tour) : null,
            'tourUrl'     => $tour ? route('tour.viewer', ['virtualTour' => $tour->id, 'from' => '/tenants/reservations']) : null,
            'phase'       => $started ? 'current' : 'upcoming',
            'checkInDate'   => $checkIn?->format('D, M j, Y'),
            'checkInTime'   => $checkIn?->format('g:i A'),
            'checkOutDate'  => $checkOut?->format('D, M j, Y'),
            'checkOutTime'  => $checkOut?->format('g:i A'),
            'totalDays'   => $totalDays,
            'dayNow'      => $dayNow,
            'progress'    => $totalDays ? (int) round(min(1, $dayNow / $totalDays) * 100) : 0,
            // "in 3 days" / "in 5 hours"
            'untilCheckIn'  => ! $started && $checkIn ? $checkIn->diffForHumans(['parts' => 1, 'syntax' => \Carbon\CarbonInterface::DIFF_RELATIVE_TO_NOW]) : null,
            'untilCheckOut' => $started && $checkOut ? $checkOut->diffForHumans(['parts' => 1, 'syntax' => \Carbon\CarbonInterface::DIFF_RELATIVE_TO_NOW]) : null,
            'total'       => (float) $stay->total_charges,
            'paid'        => $stay->amountPaid(),
            'balance'     => $balance,
            'servicesAvailable' => Tenant::canUseServices($user->id),
        ];
    }

    public function data()
    {
        $user = Auth::user();

        $allMyReservations = $this->allMyReservations($user);

        // "My Reservations" is rendered by the same Blade partial as the page
        $bills = app(TenantHomeService::class)->outstandingBills($user);
        $myReservationsHtml = view('tenants.partials.my-reservations', [
            'myReservations' => $this->buildReservationCards($allMyReservations),
            'bills'          => $bills,
        ])->render();

        return response()->json([
            'noticeHtml'         => view('tenants.partials.reservation-notice', ['bills' => $bills])->render(),
            'myReservationsHtml' => $myReservationsHtml,
            'roomInfoHtml'       => view('tenants.partials.room-information', ['roomInfo' => $this->roomInfo($user)])->render(),
            'reservations'       => $this->reservationsForReact($allMyReservations),
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    private function allMyReservations($user)
    {
        return Reservation::with(['room.virtualTour'])
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhere('tenant_name', $user->name);
            })
            ->latest()
            ->get();
    }

    /** Keyed by reference number, for the booking / cancel modal. */
    private function reservationsForReact($reservations): array
    {
        return $reservations->mapWithKeys(fn ($r) => [
            $r->reference_no => [
                'id'      => $r->id,
                'key'     => $r->reference_no,
                'status'  => $r->status,
                'room'    => $r->desired_room,
                'deposit' => $r->formatted_fee,
            ],
        ])->toArray();
    }

    /**
     * Rows for "My Reservations": bookings awaiting review and approved stays
     * that are not over yet. Finished / rejected / cancelled ones are on History.
     */
    private function buildReservationCards($myReservations)
    {
        return $myReservations
            ->filter(fn (Reservation $r) => $r->status === 'Pending'
                || ($r->status === 'Approved' && ! $r->isStayOver()))
            ->map(function (Reservation $r) {
                $room = $r->room;
                $tour = $room?->virtualTour?->status === 'Published' ? $room->virtualTour : null;
                $title = $room
                    ? $room->room_type . ' – Room ' . $room->room_number
                    : ($r->desired_room ?: 'Reservation');

                return [
                    'id'        => $r->id,
                    'key'       => $r->reference_no,
                    'room'      => $title,
                    'status'    => $r->status,
                    'move_in'   => $r->check_in?->format('M j, Y') ?? '—',
                    'move_out'  => $r->check_out?->format('M j, Y') ?? '—',
                    'submitted' => $r->created_at?->format('M j, Y') ?? '—',
                    'deposit'   => number_format((float) $r->reservation_fee, 2),
                    'note'      => $r->admin_notes,
                    // Everything the "View Details" modal shows
                    'details'   => [
                        'title'         => $title,
                        'status'        => $r->status,
                        'reference'     => $r->reference_no,
                        'roomType'      => $room?->room_type,
                        'roomNumber'    => $room?->room_number ?? $r->desired_room,
                        'floor'         => $room?->floor,
                        'bed'           => $r->room_bed_id,
                        'dailyRent'     => $room ? number_format((float) $room->daily_rent, 2) : null,
                        'img'           => $room ? \App\Services\RoomCatalogService::tourImage($tour) : null,
                        'tourUrl'       => $tour ? route('tour.viewer', ['virtualTour' => $tour->id, 'from' => '/tenants/reservations']) : null,
                        'checkIn'       => $r->formatted_check_in,
                        'checkOut'      => $r->formatted_check_out,
                        'nights'        => $r->stay_duration,
                        'paymentOption' => $r->payment_option,
                        'total'         => number_format((float) $r->total_charges, 2),
                        // Everything paid so far (a balance paid later in Billing counts)
                        'paid'          => number_format($r->amountPaid(), 2),
                        'upfront'       => number_format((float) $r->reservation_fee, 2),
                        'remaining'     => number_format($r->balanceDue(), 2),
                        'submitted'     => $r->created_at?->format('M j, Y') ?? '—',
                        'note'          => $r->admin_notes,
                    ],
                ];
            })->values();
    }

    /** Valid bed slots for a Bedspace room (used when validating a booking). */
    private function buildBedSlots(Room $room): array
    {
        return app(\App\Services\RoomCatalogService::class)->bedSlots($room);
    }

    private function computeDueDate(Carbon $checkIn, Carbon $checkOut): Carbon
    {
        // The balance is now due upon arrival (check-in date)
        return $checkIn->copy();
    }

    public function store(Request $request, GcashReceiptGuard $guard)
    {
        session()->save();

        $user = Auth::user();

        // ── Timing helper ──────────────────────────────────────
        $t = [];
        $mark = function (string $label) use (&$t) {
            $t[$label] = microtime(true);
        };
        $lap = function (string $label, string $from) use (&$t) {
            $ms = isset($t[$from])
                ? round((microtime(true) - $t[$from]) * 1000)
                : null;
            Log::channel('single')->info('[reservation.timing] ' . $label, [
                'ms'       => $ms,
                'user_id'  => Auth::id(),
                'peak_mem' => round(memory_get_peak_usage(true) / 1048576, 2) . 'MB',
            ]);
        };

        $mark('start');

        // Pending reservations about to be replaced may hold this same GCash
        // receipt (a resubmit), so their invoices do not count as "used".
        $replacedInvoiceIds = Reservation::where('user_id', $user->id)->where('status', 'Pending')->get()
            ->flatMap(fn ($r) => Invoice::forRef($r->reference_no)->whereIn('status', ['Pending', 'Unpaid', 'Partial'])->pluck('id'))
            ->all();

        // "1234 567-890123" → "1234567890123" before the rules run
        InputRules::normalizeGcashReference($request, 'reference_no');

        $validated = $request->validate([
            'room_id'         => ['required', 'integer', 'exists:rooms,id'],
            'check_in_date'   => ['required', 'date', 'after_or_equal:today', 'before:+1 year'],
            'check_in_time'   => InputRules::time(),
            'check_out_date'  => ['required', 'date', 'after:check_in_date', 'before:+3 years'],
            'check_out_time'  => InputRules::time(),
            'has_companion'   => ['nullable', 'boolean'],
            'notes'           => InputRules::text(InputRules::NOTES, false),
            'payment_option'  => ['required', 'in:half,full'],
            'reference_no'    => InputRules::gcashReference($replacedInvoiceIds),
            'receipt'         => InputRules::image(true),
            'room_bed_id'     => InputRules::text(InputRules::ROOM_LABEL, false),
            'agreed_to_terms' => ['accepted'],
            'num_occupants'   => ['nullable', 'integer', 'min:1', 'max:' . InputRules::MAX_OCCUPANTS],
            'companion_names' => InputRules::text(InputRules::COMPANIONS, false),
        ], InputRules::gcashReferenceMessages('reference_no'));
        $lap('validate', 'start');

        $inDate  = Carbon::parse($validated['check_in_date']  . ' ' . ($validated['check_in_time']  ?? '00:00'));
        $outDate = Carbon::parse($validated['check_out_date'] . ' ' . ($validated['check_out_time'] ?? '00:00'));

        if ($inDate->diffInHours($outDate) < 24) {
            return response()->json([
                'message' => 'The minimum stay is 24 hours (1 full day). Please extend your check-out date.',
            ], 422);
        }

        $existing = Reservation::where('user_id', $user->id)
            ->where('room_id', $validated['room_id'])
            ->whereIn('status', ['Pending', 'Approved'])
            ->exists();

        if ($existing) {
            return response()->json([
                'message' => 'You already have an active or pending reservation for this room.',
            ], 422);
        }

        $recentDuplicate = Reservation::where('user_id', $user->id)
            ->where('room_id', $validated['room_id'])
            ->where('status', 'Pending')
            ->whereDate('check_in', $validated['check_in_date'])
            ->whereDate('check_out', $validated['check_out_date'])
            ->where('payment_option', $validated['payment_option'] === 'half' ? 'Down Payment' : 'Full Payment')
            ->where('created_at', '>=', now()->subSeconds(30))
            ->latest()
            ->first();

        if ($recentDuplicate) {
            return response()->json([
                'success'    => true,
                'idempotent' => true,
                'message'    => 'This reservation was already submitted.',
                'data'       => ['reference_no' => $recentDuplicate->reference_no],
            ], 200);
        }
        // ── GCash receipt: verified, shows this Ref No., never used before ──
        $gcash = $guard->enforce($request->file('receipt'), null, $replacedInvoiceIds, $validated['reference_no']);
        if (! empty($gcash['reference_number'])) {
            $validated['reference_no'] = $gcash['reference_number'];
        }
        $lap('prechecks', 'validate');

        // ── File upload timing ─────────────────────────────────
        $mark('upload_start');
        $receiptPath = $request->file('receipt')
            ->store('reservations/' . $user->id, 'public');
        $lap('upload', 'upload_start');

        try {
            // ── CLEANUP PREVIOUS PENDING RESERVATIONS & INVOICES ──
            // This prevents the "ghost 2 pending payments" issue by removing
            // any old abandoned reservations before creating the new one.
            $oldPendingReservations = Reservation::where('user_id', $user->id)
                ->where('status', 'Pending')
                ->get();

            foreach ($oldPendingReservations as $oldRes) {
                // Delete associated invoices
                $oldInvoices = Invoice::forRef($oldRes->reference_no)
                    ->whereIn('status', ['Pending', 'Unpaid', 'Partial'])
                    ->get();

                foreach ($oldInvoices as $oldInv) {
                    if ($oldInv->receipt_path && Storage::disk('public')->exists($oldInv->receipt_path)) {
                        Storage::disk('public')->delete($oldInv->receipt_path);
                    }
                    $oldInv->forceDelete();
                }

                // Delete old proof of payment
                if ($oldRes->proof_of_payment && Storage::disk('public')->exists($oldRes->proof_of_payment)) {
                    Storage::disk('public')->delete($oldRes->proof_of_payment);
                }

                // Mark old reservation as rejected so it clears out of the way
                $oldRes->update(['status' => 'Rejected']);
            }
            // ──────────────────────────────────────────────────────

            // ── DB transaction timing ──────────────────────────
            $mark('db_start');

            [$reservation, $invoice] = DB::transaction(function () use ($validated, $user, $receiptPath, $guard, $gcash) {

                // Only rooms with a published tour can be booked
                $room = Room::listed()
                    ->where('id', $validated['room_id'])
                    ->lockForUpdate()
                    ->first();
                if (! $room) {
                    throw new \RuntimeException('This room is not available for booking. Please pick another room.');
                }

                $in  = Carbon::parse($validated['check_in_date']);
                $out = Carbon::parse($validated['check_out_date']);

                if ($out->lte($in)) {
                    throw new \RuntimeException('Check-out must be after check-in.');
                }

                // ── TYPE CHECK ──
                $isBedspaceType = $room->room_type === 'Bedspace';
                $isBarkadaType  = $room->room_type === 'Barkada Room';

                // ── BEDSPACE VALIDATION (Strict) ──
                if ($isBedspaceType) {
                    if (empty($validated['room_bed_id'])) {
                        throw new \RuntimeException('Please select a bed slot for this room type.');
                    }

                    $validIds = array_column($this->buildBedSlots($room), 'id');
                    if (! in_array($validated['room_bed_id'], $validIds, true)) {
                        throw new \RuntimeException('Invalid bed slot selected.');
                    }

                    $bedTaken = Reservation::where('room_id', $room->id)
                        ->where('room_bed_id', $validated['room_bed_id'])
                        ->whereIn('status', ['Pending', 'Approved'])
                        ->where(function ($q) use ($in, $out) {
                            $q->whereDate('check_in', '<', $out->toDateString())
                                ->where(function ($q2) use ($in) {
                                    $q2->whereDate('check_out', '>', $in->toDateString())
                                        ->orWhereNull('check_out');
                                });
                        })
                        ->exists();

                    if ($bedTaken) {
                        throw new \RuntimeException(
                            'That bed slot is already booked for the selected dates. Please pick a different bed.'
                        );
                    }
                }
                // ── BARKADA VALIDATION ──
                else if ($isBarkadaType) {
                    // No bed slot required — the group books the whole room,
                    // so no other booking may overlap these dates.
                    $validated['room_bed_id'] = null;

                    $overlap = Reservation::where('room_id', $room->id)
                        ->whereIn('status', ['Pending', 'Approved'])
                        ->where(function ($q) use ($in, $out) {
                            $q->whereDate('check_in', '<', $out->toDateString())
                                ->where(function ($q2) use ($in) {
                                    $q2->whereDate('check_out', '>', $in->toDateString())
                                        ->orWhereNull('check_out');
                                });
                        })
                        ->exists();

                    if ($overlap) {
                        throw new \RuntimeException(
                            'This room is already reserved for the selected dates. Please pick another room or dates.'
                        );
                    }
                }
                // ── STANDARD ROOM VALIDATION ──
                else {
                    $overlap = Reservation::where('room_id', $room->id)
                        ->whereIn('status', ['Pending', 'Approved'])
                        ->where(function ($q) use ($in, $out) {
                            $q->whereDate('check_in', '<', $out->toDateString())
                                ->where(function ($q2) use ($in) {
                                    $q2->whereDate('check_out', '>', $in->toDateString())
                                        ->orWhereNull('check_out');
                                });
                        })
                        ->exists();

                    if ($overlap) {
                        throw new \RuntimeException(
                            'This room is already reserved for the selected dates. Please pick another room or dates.'
                        );
                    }
                }

                $days = max(1, $in->diffInDays($out));
                $roomRate = (float) $room->daily_rent;

                // ── PRICING CALCULATION ──
                if ($isBarkadaType) {
                    $occupants = (int) ($validated['num_occupants'] ?? 1);
                    $fixedBeds = min($occupants, $room->total_beds);
                    $extraBeds = max(0, $occupants - $room->total_beds);

                    // Barkada: the daily rent is a flat rate for the whole room
                    // (good for total_beds people); each person beyond that
                    // adds ₱150 per night.
                    //   e.g. ₱1,000 × 5 nights + (1 extra × ₱150 × 5) = ₱5,750
                    $nightlyRate = $roomRate + ($extraBeds * 150);
                    $totalCharges = $nightlyRate * $days;
                } else {
                    $companionFee = ($validated['has_companion'] ?? false) ? 150 : 0;
                    $totalCharges = ($roomRate * $days) + $companionFee;
                }

                $payNow    = $validated['payment_option'] === 'half'
                    ? $totalCharges / 2
                    : $totalCharges;
                $remaining = $totalCharges - $payNow;

                // The receipt must show exactly what is due now
                $guard->assertAmount($gcash, $payNow);

                // A remaining balance (down payment) is due at check-in — the
                // payment-policy deadline. Full payments keep the usual rule.
                $dueDate = $remaining > 0.005
                    ? $in->copy()
                    : $this->computeDueDate($in, $out);

                $avatar = Reservation::makeAvatar($user->name);

                // ── REQUEST DETAILS BUILDER ──
                $requestDetails = $validated['notes'] ?? '';
                if ($isBarkadaType && !empty($validated['companion_names'])) {
                    $names = json_decode($validated['companion_names'], true);
                    if (is_array($names) && count($names) > 0) {
                        $requestDetails .= "\n\n[Barkada Occupants]:\n";
                        $requestDetails .= "Total Occupants: " . ($validated['num_occupants'] ?? 1) . "\n";
                        $requestDetails .= "Companions: " . implode(', ', array_filter($names));
                    }
                }

                $reservation = Reservation::create([
                    'reference_no'       => Reservation::generateReferenceNo(),
                    'reservation_number' => Reservation::generateReservationNumber(),
                    'user_id'            => $user->id,
                    'room_id'            => $room->id,
                    'tenant_name'        => $user->name,
                    'tenant_initial'     => $avatar['initial'],
                    'avatar_bg'          => $avatar['bg'],
                    'avatar_color'       => $avatar['color'],
                    'email'              => $user->email,
                    'phone'              => $user->phone,
                    'desired_room'       => $room->room_number,
                    'room_bed_id'        => $validated['room_bed_id'] ?? null,
                    'check_in'           => $validated['check_in_date'],
                    'check_in_time'      => $validated['check_in_time'] ?? null,
                    'check_out'          => $validated['check_out_date'],
                    'check_out_time'     => $validated['check_out_time'] ?? null,
                    'has_companion'      => $isBarkadaType ? true : (bool) ($validated['has_companion'] ?? false),
                    'total_charges'      => $totalCharges,
                    'reservation_fee'    => $payNow,
                    'payment_option'     => $validated['payment_option'] === 'half' ? 'Down Payment' : 'Full Payment',
                    'payment_method'     => 'GCash',
                    'remaining'          => $remaining,
                    'request_details'    => trim($requestDetails),
                    'proof_of_payment'   => $receiptPath,
                    'status'             => 'Pending',
                ]);

                $tenant = Tenant::where('user_id', $user->id)->first();

                $invoice = Invoice::create([
                    'transaction_no' => Invoice::generateTransactionNo(),
                    'tenant_id'      => $tenant?->id,
                    'room_id'        => $reservation->room_id,
                    'tenant_name'    => $reservation->tenant_name,
                    'room_number'    => $room->room_number,
                    'description'    => 'Reservation Down Payment — ' . $reservation->reference_no,
                    'check_in'       => $reservation->check_in,
                    'check_out'      => $reservation->check_out,
                    'rate_per_day'   => $isBarkadaType ? ($totalCharges / max(1, $days)) : $roomRate,
                    'days'           => $days,
                    'total_amount'   => $totalCharges,
                    'amount_paid'    => $payNow,
                    'balance'        => $remaining,
                    'due_date'       => $dueDate->toDateString(),
                    'payment_method' => 'GCash',
                    'status'         => 'Pending',
                    'receipt_no'     => $validated['reference_no'],
                    'receipt_path'   => $receiptPath,
                    'date_paid'      => now()->toDateString(),
                ]);

                $guard->record($gcash, $user->id, $invoice->id, 'reservation', $payNow);

                return [$reservation, $invoice];
            });
            $lap('db_transaction', 'db_start');

            // ── Broadcast event timing ────
            $mark('events_start');
            event(new ReservationUpdated('created', $reservation->id));
            $lap('event_reservation', 'events_start');

            $mark('event_invoice_start');
            event(new InvoiceUpdated('created', $invoice->id));
            $lap('event_invoice', 'event_invoice_start');

            $mark('response_start');

            return response()->json([
                'success' => true,
                'message' => 'Reservation submitted. Awaiting admin approval.',
                'data'    => ['reference_no' => $reservation->reference_no],
            ])->header('Connection', 'close');
        } catch (ValidationException $e) {
            // Receipt amount / reuse check failed: answer 422 on "receipt"
            if (Storage::disk('public')->exists($receiptPath)) {
                Storage::disk('public')->delete($receiptPath);
            }
            throw $e;
        } catch (\RuntimeException $e) {
            if (Storage::disk('public')->exists($receiptPath)) {
                Storage::disk('public')->delete($receiptPath);
            }
            Log::info('[reservation.timing] FAILED_RUNTIME', [
                'user_id' => Auth::id(),
                'message' => $e->getMessage(),
            ]);
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            if (Storage::disk('public')->exists($receiptPath)) {
                Storage::disk('public')->delete($receiptPath);
            }
            report($e);
            Log::info('[reservation.timing] FAILED_EXCEPTION', [
                'user_id' => Auth::id(),
                'message' => $e->getMessage(),
            ]);
            return response()->json([
                'message' => 'Something went wrong. Please try again.',
            ], 500);
        } finally {
            if (isset($t['start'])) {
                Log::channel('single')->info('[reservation.timing] TOTAL', [
                    'ms'      => round((microtime(true) - $t['start']) * 1000),
                    'user_id' => Auth::id(),
                ]);
            }
        }
    }

    public function cancel(Reservation $reservation)
    {
        $user = Auth::user();

        if ($reservation->user_id !== $user->id) {
            abort(403, 'You can only cancel your own reservations.');
        }

        if ($reservation->status !== 'Pending') {
            return response()->json([
                'message' => 'Only pending reservations can be cancelled.',
            ], 422);
        }

        $t0 = microtime(true);
        $affectedInvoiceIds = [];

        DB::transaction(function () use ($reservation, &$affectedInvoiceIds) {
            if ($reservation->proof_of_payment) {
                Storage::disk('public')->delete($reservation->proof_of_payment);
            }

            $reservation->update(['status' => 'Rejected']);

            $affectedInvoiceIds = Invoice::where('tenant_name', $reservation->tenant_name)
                ->forRef($reservation->reference_no)
                ->pluck('id')
                ->all();

            if (! empty($affectedInvoiceIds)) {
                Invoice::whereIn('id', $affectedInvoiceIds)
                    ->update([
                        'status'       => 'Unpaid',
                        'receipt_path' => null,
                        'date_paid'    => null,
                    ]);
                // Withdrawn: the tenant may use that GCash receipt again
                GcashReceiptGuard::release($affectedInvoiceIds);
            }
        });

        Log::info('[reservation.timing] cancel_db', [
            'ms'      => round((microtime(true) - $t0) * 1000),
            'user_id' => $user->id,
        ]);

        $t1 = microtime(true);
        event(new ReservationUpdated('cancelled', $reservation->id));
        Log::info('[reservation.timing] cancel_event', [
            'ms'      => round((microtime(true) - $t1) * 1000),
            'user_id' => $user->id,
        ]);

        if (count($affectedInvoiceIds) === 1) {
            event(new InvoiceUpdated('updated', $affectedInvoiceIds[0]));
        } elseif (count($affectedInvoiceIds) > 1) {
            event(new InvoiceUpdated('updated', null));
        }

        Log::info('[reservation.timing] cancel_total', [
            'ms'      => round((microtime(true) - $t0) * 1000),
            'user_id' => $user->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Reservation cancelled.',
        ]);
    }

    /** Inline receipt check (same as TenantHomeController::parseReceipt). */
    public function parseReceipt(Request $request, GcashReceiptGuard $guard)
    {
        InputRules::normalizeGcashReference($request, 'reference_number');
        $validated = $request->validate([
            'receipt'          => InputRules::image(true),
            'expected_amount'  => ['nullable', 'numeric', 'min:0', 'max:' . InputRules::MONEY_MAX],
            // A Ref No. the tenant typed: checked against the receipt
            'reference_number' => ['nullable', 'string', 'max:' . \App\Services\GcashReceiptVerifier::REF_MAX],
        ]);

        $expected = isset($validated['expected_amount']) ? (float) $validated['expected_amount'] : null;
        $result = $guard->check($request->file('receipt'), $expected, [], $validated['reference_number'] ?? null);

        return response()->json(GcashReceiptGuard::forBrowser($result));
    }
}