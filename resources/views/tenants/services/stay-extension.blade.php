@extends('layouts.tenant', ['active' => 'services.stay-extension', 'pageTitle' => 'Services'])
@section('title', 'Stay Extension Requests')

@section('content')
    @php
        $activeRequests = $requests->filter(fn($r) => $r->status === 'Pending')->values();
        $fmt = fn ($d) => $d ? $d->format('M d, Y') : '—';
        $extension = fn ($r) => $r->extension_days
            ? $r->extension_label
            : (($r->current_lease_end && $r->requested_lease_end) ? '+' . $r->current_lease_end->diffInDays($r->requested_lease_end) . ' days' : '—');
        $roomOf = fn ($r) => $r->room?->room_number ? 'Room ' . $r->room->room_number : ($roomNumber !== '—' ? 'Room ' . $roomNumber : '—');
    @endphp

    <div class="w-full px-4 md:px-6 xl:px-8 py-5 md:py-8 max-w-[1440px] mx-auto" data-live-page data-live-region="main" data-live-listen="tenant.services:.stay-extension.updated tenant.reservations:.reservation.updated tenant.billing:.invoice.updated" data-live-refresh-on="stay-extension:refresh">
        <div class="flex items-center gap-4 mb-6">
            <div class="w-11 h-11 rounded-xl bg-purple-100 text-purple-500 flex items-center justify-center text-lg shrink-0">
                <i class="fa-regular fa-calendar-plus"></i>
            </div>
            <div>
                <h1 class="text-xl font-bold text-slate-900">Stay Extension Requests</h1>
                <p class="text-[13px] text-slate-500 mt-0.5">Request to extend your lease period</p>
            </div>
        </div>

        <div class="bg-blue-50 rounded-xl px-5 py-3.5 flex items-start gap-2.5 text-blue-700 text-[13px] mb-5">
            <i class="fa-solid fa-circle-info mt-0.5"></i>
            <span><strong>Note:</strong> You can cancel a request while it is <strong>Pending</strong>. Once approved, it
                becomes view-only.</span>
        </div>

        {{-- ── APPROVED RESERVATION REQUIRED ── --}}
        @if(! $hasApprovedReservation)
            <div id="tenant-no-warning"
                 class="bg-amber-50 border border-amber-200 rounded-xl px-5 py-4 text-[13px] text-amber-800 flex items-start gap-2.5 mb-5">
                <i class="fa-solid fa-circle-info mt-0.5"></i>
                <div>
                    <strong>Stay extension requires an approved reservation.</strong>
                    Your current booking is still awaiting admin approval. Once your reservation is approved,
                    you'll be able to request an extension here. If you need to modify your booking before
                    approval, please contact the admin directly.
                </div>
            </div>
        @elseif(! $tenant || ! $tenant->approvedReservation?->check_out)
            <div id="tenant-no-warning"
                 class="bg-amber-50 border border-amber-200 rounded-xl px-5 py-4 text-[13px] text-amber-800 flex items-start gap-2.5 mb-5">
                <i class="fa-solid fa-circle-info mt-0.5"></i>
                <div>
                    <strong>You have no active lease.</strong>
                    Please contact the admin to ensure your reservation check-out date is set before requesting an extension.
                </div>
            </div>
        @endif

        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="flex flex-wrap gap-3 justify-between items-center px-5 py-4 border-b border-slate-100">
                <span class="text-[13.5px] text-slate-500" data-active-count>
                    {{ $activeRequests->count() }} active request{{ $activeRequests->count() === 1 ? '' : 's' }}
                    <span class="text-slate-300 mx-1">·</span> Current lease ends: <strong class="text-slate-700">{{ $currentLeaseEnd }}</strong>
                </span>
                <button id="open-new-stay-extension" type="button"
                    class="bg-[#001838] hover:bg-[#0d2347] disabled:opacity-50 disabled:cursor-not-allowed text-white px-4 py-2.5 rounded-lg font-semibold text-[13px] inline-flex items-center gap-2"
                    {{ ! $canRequestExtension ? 'disabled' : '' }}
                    title="{{ ! $canRequestExtension ? 'An approved reservation is required to request a stay extension.' : '' }}">
                    <i class="fa-solid fa-plus"></i> New Request
                </button>
            </div>

            <div id="tenant-stay-extension-container">
                @if ($activeRequests->isEmpty())
                    <div class="text-center py-14 text-slate-400 text-sm">
                        <i class="fa-solid fa-inbox text-3xl mb-3"></i>
                        <p>No active stay extension requests.</p>
                    </div>
                @else
                    {{-- Desktop: full table --}}
                    <div class="hidden lg:block overflow-x-auto">
                        <table class="w-full text-left">
                            <thead class="bg-slate-50 text-[11.5px] uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th scope="col" class="py-3 px-5 font-semibold">Reference &amp; Room</th>
                                    <th scope="col" class="py-3 px-4 font-semibold whitespace-nowrap">Current Lease End</th>
                                    <th scope="col" class="py-3 px-4 font-semibold whitespace-nowrap">Requested End</th>
                                    <th scope="col" class="py-3 px-4 font-semibold">Extension</th>
                                    <th scope="col" class="py-3 px-4 font-semibold">Submitted</th>
                                    <th scope="col" class="py-3 px-4 font-semibold">Status</th>
                                    <th scope="col" class="py-3 px-5 font-semibold text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($activeRequests as $req)
                                    <tr class="hover:bg-slate-50/60 transition-colors">
                                        <td class="py-4 px-5 align-top">
                                            <span class="block font-semibold text-slate-800 text-[13.5px]">{{ $roomOf($req) }}</span>
                                            <span class="block text-[11.5px] font-mono text-slate-400 mt-0.5">{{ $req->reference_no ?? '—' }}</span>
                                        </td>
                                        <td class="py-4 px-4 align-top text-[13px] text-slate-700 whitespace-nowrap">{{ $fmt($req->current_lease_end) }}</td>
                                        <td class="py-4 px-4 align-top text-[13px] font-semibold text-slate-800 whitespace-nowrap">{{ $fmt($req->requested_lease_end) }}</td>
                                        <td class="py-4 px-4 align-top">
                                            <span class="bg-purple-50 text-purple-700 text-[11.5px] font-semibold px-2.5 py-1 rounded-full whitespace-nowrap">{{ $extension($req) }}</span>
                                        </td>
                                        <td class="py-4 px-4 align-top text-[13px] text-slate-700 whitespace-nowrap">{{ $fmt($req->created_at) }}</td>
                                        <td class="py-4 px-4 align-top">
                                            <span class="{{ $req->status_class }} text-[11px] font-semibold px-2.5 py-1 rounded-full inline-flex items-center gap-1 whitespace-nowrap">
                                                <i class="{{ $req->status_icon }}"></i> {{ $req->status }}
                                            </span>
                                        </td>
                                        <td class="py-4 px-5 align-top">
                                            @include('tenants.services.partials.row-actions', [
                                                'id' => $req->id,
                                                'viewClass' => 'view-stay-extension-details-btn',
                                                'cancelClass' => $req->status === 'Pending' ? 'cancel-stay-extension-btn' : null,
                                            ])
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    {{-- Phones / tablets: one card per request --}}
                    <ul class="lg:hidden divide-y divide-slate-100">
                        @foreach ($activeRequests as $req)
                            <li class="p-5">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="font-semibold text-slate-800 text-[14px]">{{ $roomOf($req) }}</div>
                                        <div class="text-[11px] font-mono text-slate-400 mt-0.5">{{ $req->reference_no }}</div>
                                    </div>
                                    <span class="{{ $req->status_class }} text-[11px] font-semibold px-2.5 py-1 rounded-full inline-flex items-center gap-1 whitespace-nowrap shrink-0">
                                        <i class="{{ $req->status_icon }}"></i> {{ $req->status }}
                                    </span>
                                </div>
                                <dl class="grid grid-cols-2 gap-x-4 gap-y-2.5 mt-3 text-[12.5px]">
                                    <div>
                                        <dt class="text-slate-400">Current Lease End</dt>
                                        <dd class="text-slate-700 mt-0.5">{{ $fmt($req->current_lease_end) }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-slate-400">Requested End</dt>
                                        <dd class="font-semibold text-slate-800 mt-0.5">{{ $fmt($req->requested_lease_end) }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-slate-400">Extension</dt>
                                        <dd class="mt-0.5"><span class="bg-purple-50 text-purple-700 text-[11px] font-semibold px-2 py-0.5 rounded-full">{{ $extension($req) }}</span></dd>
                                    </div>
                                    <div>
                                        <dt class="text-slate-400">Submitted</dt>
                                        <dd class="text-slate-700 mt-0.5">{{ $fmt($req->created_at) }}</dd>
                                    </div>
                                </dl>
                                <div class="mt-3 pt-3 border-t border-slate-100">
                                    @include('tenants.services.partials.row-actions', [
                                        'id' => $req->id,
                                        'viewClass' => 'view-stay-extension-details-btn',
                                        'cancelClass' => $req->status === 'Pending' ? 'cancel-stay-extension-btn' : null,
                                        'labels' => true,
                                    ])
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>

    <div id="services-stay-extension-root" data-live-root="stay-extension:data-updated"
         data-room-number="{{ $roomNumber }}"
         data-current-lease-end="{{ $currentLeaseEnd }}"
         data-current-lease-end-date="{{ $currentLeaseEndDate }}"
         data-min-requested-date="{{ $minRequestedDate }}"
         data-daily-rent="{{ $dailyRent }}"
         data-requests='@json($requestsForReact)'></div>
@endsection
