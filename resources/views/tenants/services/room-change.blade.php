@extends('layouts.tenant', ['active' => 'services.room-change', 'pageTitle' => 'Services'])
@section('title', 'Room Change Requests')

@section('content')
@php
    $activeRequests = $requests->filter(fn ($r) => $r->status === 'Pending')->values();

    $roomLabel = fn ($v) => $v ? (preg_match('/^\d/', $v) ? 'Room ' . $v : $v) : '—';
    $availability = fn ($r) => ucfirst(strtolower($r->availability ?: 'Available'));
@endphp

<div class="w-full px-4 md:px-6 xl:px-8 py-5 md:py-8 max-w-[1440px] mx-auto" data-live-page data-live-region="main" data-live-listen="tenant.services:.room-change.updated tenant.reservations:.reservation.updated tenant.billing:.invoice.updated" data-live-refresh-on="room-change:refresh">
    <div class="flex items-center gap-4 mb-6">
        <div class="w-11 h-11 rounded-xl bg-blue-100 text-blue-500 flex items-center justify-center text-lg shrink-0">
            <i class="fa-regular fa-building"></i>
        </div>
        <div>
            <h1 class="text-xl font-bold text-slate-900">Room Change Requests</h1>
            <p class="text-[13px] text-slate-500 mt-0.5">Request to change your current room</p>
        </div>
    </div>

    <div class="bg-blue-50 rounded-xl px-5 py-3.5 flex items-start gap-2.5 text-blue-700 text-[13px] mb-5">
        <i class="fa-solid fa-circle-info mt-0.5"></i>
        <span><strong>Note:</strong> You can cancel a request while it is <strong>Pending</strong>. Once approved, it becomes view-only.</span>
    </div>

    {{-- ── APPROVED RESERVATION REQUIRED ── --}}
    @if(! $hasApprovedReservation)
        <div id="tenant-no-warning"
             class="bg-amber-50 border border-amber-200 rounded-xl px-5 py-4 text-[13px] text-amber-800 flex items-start gap-2.5 mb-5">
            <i class="fa-solid fa-circle-info mt-0.5"></i>
            <div>
                <strong>Room change requires an approved reservation.</strong>
                Your current booking is still awaiting admin approval. Once your reservation is approved,
                you'll be able to request a room change here. If you need to modify your booking before
                approval, please contact the admin directly.
            </div>
        </div>
    @elseif(! $tenant || ! $tenant->room)
        <div id="tenant-no-warning"
             class="bg-amber-50 border border-amber-200 rounded-xl px-5 py-4 text-[13px] text-amber-800 flex items-start gap-2.5 mb-5">
            <i class="fa-solid fa-circle-info mt-0.5"></i>
            <div>
                <strong>You're not yet assigned to a room.</strong>
                Please contact the admin to be assigned before submitting room change requests.
            </div>
        </div>
    @endif

    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="flex flex-wrap gap-3 justify-between items-center px-5 py-4 border-b border-slate-100">
            <span class="text-[13.5px] text-slate-500">
                {{ $activeRequests->count() }} active request{{ $activeRequests->count() === 1 ? '' : 's' }}
                <span class="text-slate-300 mx-1">·</span> Current room: <strong class="text-slate-700">{{ $roomLabel($currentRoom !== '—' ? $currentRoom : null) }}</strong>
            </span>
            <button id="open-new-room-change" type="button"
                    class="bg-[#001838] hover:bg-[#0d2347] disabled:opacity-50 disabled:cursor-not-allowed text-white px-4 py-2.5 rounded-lg font-semibold text-[13px] inline-flex items-center gap-2"
                    {{ ! $canRequestChange ? 'disabled' : '' }}
                    title="{{ ! $canRequestChange ? 'An approved reservation is required to request a room change.' : '' }}">
                <i class="fa-solid fa-plus"></i> New Request
            </button>
        </div>

        <div id="tenant-room-change-container">
            @if($activeRequests->isEmpty())
                <div class="text-center py-14 text-slate-400 text-sm">
                    <i class="fa-solid fa-inbox text-3xl mb-3"></i>
                    <p>No active room change requests.</p>
                </div>
            @else
                {{-- Desktop: full table --}}
                <div class="hidden lg:block overflow-x-auto">
                    <table class="w-full text-left">
                        <thead class="bg-slate-50 text-[11.5px] uppercase tracking-wide text-slate-500">
                            <tr>
                                <th scope="col" class="py-3 px-5 font-semibold">Reference</th>
                                <th scope="col" class="py-3 px-4 font-semibold">Room Change</th>
                                <th scope="col" class="py-3 px-4 font-semibold">Reason</th>
                                <th scope="col" class="py-3 px-4 font-semibold whitespace-nowrap">Room Status</th>
                                <th scope="col" class="py-3 px-4 font-semibold">Submitted</th>
                                <th scope="col" class="py-3 px-4 font-semibold">Status</th>
                                <th scope="col" class="py-3 px-5 font-semibold text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($activeRequests as $req)
                                <tr class="hover:bg-slate-50/60 transition-colors">
                                    <td class="py-4 px-5 align-top text-[12.5px] font-mono text-slate-600 whitespace-nowrap">{{ $req->reference_no ?? '—' }}</td>
                                    <td class="py-4 px-4 align-top text-[13.5px] whitespace-nowrap">
                                        <span class="font-semibold text-slate-800">{{ $roomLabel($req->current_room) }}</span>
                                        <i class="fa-solid fa-arrow-right text-[11px] text-slate-400 mx-1.5"></i>
                                        <span class="font-semibold text-emerald-600">{{ $roomLabel($req->requested_room) }}</span>
                                    </td>
                                    <td class="py-4 px-4 align-top text-[13px] text-slate-600 max-w-[300px]">
                                        <p class="line-clamp-2" title="{{ $req->reason }}">{{ $req->reason ?: '—' }}</p>
                                    </td>
                                    <td class="py-4 px-4 align-top">
                                        <span class="{{ $req->availability_class }} text-[11px] font-semibold px-2.5 py-1 rounded-full whitespace-nowrap">{{ $availability($req) }}</span>
                                    </td>
                                    <td class="py-4 px-4 align-top text-[13px] text-slate-700 whitespace-nowrap">{{ $req->created_at?->format('M d, Y') ?? '—' }}</td>
                                    <td class="py-4 px-4 align-top">
                                        <span class="{{ $req->status_class }} text-[11px] font-semibold px-2.5 py-1 rounded-full inline-flex items-center gap-1 whitespace-nowrap">
                                            <i class="{{ $req->status_icon }}"></i> {{ $req->status }}
                                        </span>
                                    </td>
                                    <td class="py-4 px-5 align-top">
                                        @include('tenants.services.partials.row-actions', [
                                            'id' => $req->id,
                                            'viewClass' => 'view-room-change-details-btn',
                                            'cancelClass' => $req->status === 'Pending' ? 'cancel-room-change-btn' : null,
                                        ])
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Phones / tablets: one card per request --}}
                <ul class="lg:hidden divide-y divide-slate-100">
                    @foreach($activeRequests as $req)
                        <li class="p-5">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0 text-[14px]">
                                    <span class="font-semibold text-slate-800">{{ $roomLabel($req->current_room) }}</span>
                                    <i class="fa-solid fa-arrow-right text-[11px] text-slate-400 mx-1"></i>
                                    <span class="font-semibold text-emerald-600">{{ $roomLabel($req->requested_room) }}</span>
                                    <div class="text-[11px] font-mono text-slate-400 mt-0.5">{{ $req->reference_no }}</div>
                                </div>
                                <span class="{{ $req->status_class }} text-[11px] font-semibold px-2.5 py-1 rounded-full inline-flex items-center gap-1 whitespace-nowrap shrink-0">
                                    <i class="{{ $req->status_icon }}"></i> {{ $req->status }}
                                </span>
                            </div>
                            @if ($req->reason)
                                <p class="text-[13px] text-slate-600 mt-2 line-clamp-3">{{ $req->reason }}</p>
                            @endif
                            <dl class="grid grid-cols-2 gap-x-4 gap-y-2.5 mt-3 text-[12.5px]">
                                <div>
                                    <dt class="text-slate-400">Room Status</dt>
                                    <dd class="mt-0.5"><span class="{{ $req->availability_class }} text-[11px] font-semibold px-2 py-0.5 rounded-full">{{ $availability($req) }}</span></dd>
                                </div>
                                <div>
                                    <dt class="text-slate-400">Submitted</dt>
                                    <dd class="text-slate-700 mt-0.5">{{ $req->created_at?->format('M d, Y') ?? '—' }}</dd>
                                </div>
                            </dl>
                            <div class="mt-3 pt-3 border-t border-slate-100">
                                @include('tenants.services.partials.row-actions', [
                                    'id' => $req->id,
                                    'viewClass' => 'view-room-change-details-btn',
                                    'cancelClass' => $req->status === 'Pending' ? 'cancel-room-change-btn' : null,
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

<div id="services-room-change-root" data-live-root="room-change:data-updated"
     data-current-room="{{ $currentRoom }}"
     data-tenant-name="{{ auth()->user()?->name }}"
     data-available-rooms='@json($availableRooms)'
     data-requests='@json($requestsForReact)'></div>
@endsection
