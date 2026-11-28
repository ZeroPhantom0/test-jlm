@extends('layouts.tenant', ['active' => 'services.maintenance', 'pageTitle' => 'Services'])
@section('title', 'Maintenance Requests')

@section('content')
    @php
        $activeRequests = $requests->filter(fn($r) => !in_array($r->status, ['Completed', 'Cancelled']))->values();

        $statusIcon = fn ($status) => match ($status) {
            'Pending'     => 'fa-regular fa-clock',
            'In Progress' => 'fa-solid fa-spinner fa-spin',
            default       => 'fa-regular fa-circle',
        };
        $priorityLabel = fn ($p) => ucfirst(strtolower($p ?: 'Medium'));
        $priorityClass = fn ($p) => match ($priorityLabel($p)) {
            'Critical' => 'bg-rose-100 text-rose-700',
            'High'     => 'bg-orange-100 text-orange-700',
            'Medium'   => 'bg-amber-100 text-amber-700',
            'Low'      => 'bg-sky-100 text-sky-700',
            default    => 'bg-slate-100 text-slate-600',
        };
        // Scheduled date once the admin sets one, otherwise what the tenant asked for
        $schedule = function ($r) {
            if ($r->scheduled_date) {
                return ['Scheduled', $r->scheduled_date->format('M d, Y')];
            }
            if ($r->preferred_date) {
                return ['Preferred', $r->preferred_date->format('M d, Y') . ($r->preferred_time ? ' · ' . $r->preferred_time : '')];
            }
            return [null, '—'];
        };
    @endphp

    <div class="w-full px-4 md:px-6 xl:px-8 py-5 md:py-8 max-w-[1440px] mx-auto" data-live-page data-live-region="main" data-live-listen="tenant.services:.maintenance.updated tenant.reservations:.reservation.updated" data-live-refresh-on="maintenance:refresh">
        <div class="flex items-center gap-4 mb-6">
            <div class="w-11 h-11 rounded-xl bg-amber-100 text-amber-600 flex items-center justify-center text-lg shrink-0">
                <i class="fa-solid fa-wrench"></i>
            </div>
            <div>
                <h1 class="text-xl font-bold text-slate-900">Maintenance Requests</h1>
                <p class="text-[13px] text-slate-500 mt-0.5">Track active and in-progress maintenance issues</p>
            </div>
        </div>

        <div class="bg-blue-50 text-blue-700 rounded-xl px-5 py-3.5 flex items-start gap-2.5 mb-5 text-[13px]">
            <i class="fa-solid fa-circle-info mt-0.5"></i>
            <div><strong>Note:</strong> You can cancel a request while it is <strong>Pending</strong>. Once approved or in
                progress, it becomes view-only.</div>
        </div>

        @unless ($tenant)
            <div id="tenant-no-warning"
                class="bg-amber-50 border border-amber-200 rounded-xl px-5 py-4 text-[13px] text-amber-800 flex items-start gap-2.5 mb-5">
                <i class="fa-solid fa-circle-info mt-0.5"></i>
                <div>
                    <strong>You're not yet assigned to a room.</strong>
                    Please contact the admin to be assigned before submitting maintenance requests.
                </div>
            </div>
        @endunless

        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="flex flex-wrap gap-3 justify-between items-center px-5 py-4 border-b border-slate-100">
                <span id="tenant-request-count" class="text-[13.5px] text-slate-500">
                    {{ $activeRequests->count() }} active request{{ $activeRequests->count() === 1 ? '' : 's' }}
                </span>
                <button id="open-new-request" type="button"
                    class="bg-[#02122c] hover:bg-[#0d2347] disabled:opacity-50 disabled:cursor-not-allowed text-white px-4 py-2.5 rounded-lg text-[13px] font-semibold inline-flex items-center gap-2"
                    {{ !$tenant ? 'disabled' : '' }}>
                    <i class="fa-solid fa-plus"></i> New Request
                </button>
            </div>

            <div id="tenant-maintenance-container">
                @if ($activeRequests->isEmpty())
                    <div class="text-center py-14 text-slate-400 text-sm">
                        <i class="fa-solid fa-inbox text-3xl mb-3"></i>
                        <p>No active maintenance requests.</p>
                    </div>
                @else
                    {{-- Desktop: full table --}}
                    <div class="hidden lg:block overflow-x-auto">
                        <table class="w-full text-left">
                            <thead class="bg-slate-50 text-[11.5px] uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th scope="col" class="py-3 px-5 font-semibold">Request</th>
                                    <th scope="col" class="py-3 px-4 font-semibold">Priority</th>
                                    <th scope="col" class="py-3 px-4 font-semibold whitespace-nowrap">Submitted</th>
                                    <th scope="col" class="py-3 px-4 font-semibold">Schedule</th>
                                    <th scope="col" class="py-3 px-4 font-semibold whitespace-nowrap">Assigned Staff</th>
                                    <th scope="col" class="py-3 px-4 font-semibold">Status</th>
                                    <th scope="col" class="py-3 px-5 font-semibold text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($activeRequests as $req)
                                    @php [$schedLabel, $schedValue] = $schedule($req); @endphp
                                    <tr class="hover:bg-slate-50/60 transition-colors">
                                        <td class="py-4 px-5 align-top max-w-[320px]">
                                            <div class="font-semibold text-slate-800 text-[13.5px]">{{ $req->title }}</div>
                                            <div class="text-xs text-slate-500 mt-0.5 line-clamp-2">{{ $req->description }}</div>
                                            <div class="text-[11px] text-slate-400 mt-1">
                                                SR-{{ $req->id }}@if ($req->category) · {{ $req->category }}@endif
                                                @if ($req->room?->room_number) · Room {{ $req->room->room_number }}@endif
                                            </div>
                                        </td>
                                        <td class="py-4 px-4 align-top">
                                            <span class="{{ $priorityClass($req->priority) }} text-[11px] font-semibold px-2.5 py-1 rounded-full whitespace-nowrap">
                                                {{ $priorityLabel($req->priority) }}
                                            </span>
                                        </td>
                                        <td class="py-4 px-4 align-top text-[13px] text-slate-700 whitespace-nowrap">
                                            {{ $req->created_at?->format('M d, Y') ?? '—' }}
                                        </td>
                                        <td class="py-4 px-4 align-top text-[13px] text-slate-700">
                                            @if ($schedLabel)
                                                <div class="text-[11px] text-slate-400">{{ $schedLabel }}</div>
                                            @endif
                                            <div class="whitespace-nowrap">{{ $schedValue }}</div>
                                        </td>
                                        <td class="py-4 px-4 align-top text-[13px] {{ $req->assigned_staff ? 'text-slate-700' : 'text-slate-400' }}">
                                            {{ $req->assigned_staff ?: 'Not yet assigned' }}
                                        </td>
                                        <td class="py-4 px-4 align-top">
                                            <span class="{{ $req->status_class }} text-[11px] font-semibold px-2.5 py-1 rounded-full inline-flex items-center gap-1 whitespace-nowrap">
                                                <i class="{{ $statusIcon($req->status) }}"></i> {{ $req->status }}
                                            </span>
                                        </td>
                                        <td class="py-4 px-5 align-top">
                                            @include('tenants.services.partials.row-actions', [
                                                'id' => $req->id,
                                                'viewClass' => 'view-details-btn',
                                                'cancelClass' => $req->status === 'Pending' ? 'cancel-request-btn' : null,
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
                            @php [$schedLabel, $schedValue] = $schedule($req); @endphp
                            <li class="p-5">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="font-semibold text-slate-800 text-[14px]">{{ $req->title }}</div>
                                        <div class="text-[11px] text-slate-400 mt-0.5">
                                            SR-{{ $req->id }}@if ($req->category) · {{ $req->category }}@endif
                                            @if ($req->room?->room_number) · Room {{ $req->room->room_number }}@endif
                                        </div>
                                    </div>
                                    <span class="{{ $req->status_class }} text-[11px] font-semibold px-2.5 py-1 rounded-full inline-flex items-center gap-1 whitespace-nowrap shrink-0">
                                        <i class="{{ $statusIcon($req->status) }}"></i> {{ $req->status }}
                                    </span>
                                </div>
                                @if ($req->description)
                                    <p class="text-[13px] text-slate-600 mt-2 line-clamp-3">{{ $req->description }}</p>
                                @endif
                                <dl class="grid grid-cols-2 gap-x-4 gap-y-2.5 mt-3 text-[12.5px]">
                                    <div>
                                        <dt class="text-slate-400">Priority</dt>
                                        <dd class="mt-0.5"><span class="{{ $priorityClass($req->priority) }} text-[11px] font-semibold px-2 py-0.5 rounded-full">{{ $priorityLabel($req->priority) }}</span></dd>
                                    </div>
                                    <div>
                                        <dt class="text-slate-400">Submitted</dt>
                                        <dd class="text-slate-700 mt-0.5">{{ $req->created_at?->format('M d, Y') ?? '—' }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-slate-400">{{ $schedLabel ?? 'Schedule' }}</dt>
                                        <dd class="text-slate-700 mt-0.5">{{ $schedValue }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-slate-400">Assigned Staff</dt>
                                        <dd class="mt-0.5 {{ $req->assigned_staff ? 'text-slate-700' : 'text-slate-400' }}">{{ $req->assigned_staff ?: 'Not yet assigned' }}</dd>
                                    </div>
                                </dl>
                                <div class="mt-3 pt-3 border-t border-slate-100">
                                    @include('tenants.services.partials.row-actions', [
                                        'id' => $req->id,
                                        'viewClass' => 'view-details-btn',
                                        'cancelClass' => $req->status === 'Pending' ? 'cancel-request-btn' : null,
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

    <div id="tenant-maintenance-modals" data-live-root="maintenance:data-updated" data-requests='@json($requestsForReact)'></div>
@endsection
