{{--
    Info box at the top of the Reservations page. Rendered on page load and by
    TenantReservationController@data for live refreshes.
      $bills — TenantHomeService::outstandingBills(): a "Partial" bill means only
               part of the down payment / balance is paid → payment-period note.
--}}
@php $hasPartial = collect($bills ?? [])->contains(fn ($b) => ($b['status'] ?? null) === 'Partial'); @endphp

@if ($hasPartial)
    <div class="bg-blue-50 rounded-xl px-4 sm:px-5 py-4 flex items-start gap-3 mb-6 md:mb-7" role="note">
        <span class="w-7 h-7 shrink-0 rounded-full border-2 border-blue-500 text-blue-500 flex items-center justify-center text-[12px]" aria-hidden="true">
            <i class="fa-solid fa-info"></i>
        </span>
        <p class="text-[13px] text-blue-800 leading-relaxed">
            <strong>Note:</strong> The required down payment must be paid within the given payment period to secure your reservation.
            Payments are non-refundable once made, even if the reservation is cancelled or expires.
        </p>
    </div>
@else
    <div class="bg-blue-50 rounded-xl px-4 sm:px-5 py-4 flex items-start gap-3 mb-6 md:mb-7">
        <i class="fa-solid fa-circle-info text-blue-500 mt-0.5"></i>
        <p class="text-[13px] text-blue-800 leading-relaxed">
            <strong>How Reservations Work</strong><br>
            Browse rooms and their 360° virtual tours on the
            <a href="{{ route('tenants.home') }}" class="font-semibold underline hover:text-blue-900">Home</a> page, then submit your reservation details.
            <strong>Your reservation will be reviewed by the admin. You'll be notified once approved.</strong>
        </p>
    </div>
@endif
