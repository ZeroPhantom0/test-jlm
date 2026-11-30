@extends('layouts.tenant', ['active' => 'reservations', 'pageTitle' => 'Reservations'])
@section('title', 'Reservations')

@section('content')
    <div class="w-full px-4 md:px-6 xl:px-8 py-5 md:py-8 max-w-[1440px] mx-auto">

        {{-- ============ BANNER ============ --}}
        <div class="flex items-start gap-4 mb-5">
            <div class="w-10 h-10 shrink-0 rounded-lg bg-emerald-100 text-emerald-500 flex items-center justify-center text-lg">
                <i class="fa-regular fa-calendar-plus"></i>
            </div>
            <div class="flex-1 min-w-0">
                <h2 class="text-xl font-bold">Reservations</h2>
                <p class="text-[13px] text-slate-500">Track your reservation requests and upcoming stays</p>
            </div>
        </div>

        {{-- ============ HOW IT WORKS / PARTIAL-PAYMENT NOTE ============ --}}
        <div id="reservation-notice">
            @include('tenants.partials.reservation-notice', ['bills' => $bills ?? []])
        </div>

        {{-- ============ MY RESERVATIONS ============ --}}
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm mb-8 overflow-hidden">
            <div class="px-4 sm:px-6 py-[18px] flex items-center gap-2.5 border-b border-slate-200">
                <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                    <i class="fa-regular fa-calendar-check text-emerald-500"></i>
                    My Reservations
                </h3>
            </div>

            <div id="my-reservations-list">
                @include('tenants.partials.my-reservations', ['myReservations' => $myReservations, 'bills' => $bills ?? []])
            </div>
        </div>

        {{-- ============ ROOM INFORMATION ============ --}}
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm mb-8 overflow-hidden">
            <div class="px-4 sm:px-6 py-[18px] flex items-center gap-2.5 border-b border-slate-200">
                <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                    <i class="fa-solid fa-house text-emerald-500"></i>
                    Room Information
                </h3>
            </div>

            <div id="room-information">
                @include('tenants.partials.room-information', ['roomInfo' => $roomInfo ?? null])
            </div>
        </div>
    </div>

    <div id="tenant-reservations-modals" data-user-name="{{ auth()->user()?->name }}" data-reservations='@json($reservations ?? [])'></div>

    {{-- Pay Now modal (opens from each bill's .open-payment-modal button, which carries its own data-invoice) --}}
    <div id="payment-modal-root"></div>
@endsection

@push('scripts')
    <script>
        (function() {
            // Wait for Echo to be available before trying to subscribe
            function initEcho() {
                if (!window.Echo) {
                    setTimeout(initEcho, 50);
                    return;
                }

                console.log('[Live] Echo found. Subscribing to tenant.reservations...');

                window.Echo.private('tenant.reservations')
                    .listen('.reservation.updated', (e) => {
                        const modalEl = document.getElementById('tenant-reservations-modals');
                        if (modalEl && modalEl.dataset.saving === 'true') return;

                        console.log('[Live] Event received:', e.action);

                        setTimeout(() => {
                            refreshReservations();
                        }, 500);
                    });
            }

            initEcho();

            function refreshReservations() {
                console.log('[Live] Fetching new reservation data...');

                // Adding a timestamp prevents the browser from caching the GET request
                fetch(`/tenants/reservations/data?t=${new Date().getTime()}`, {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'Cache-Control': 'no-cache, no-store, must-revalidate'
                        },
                        cache: 'no-store'
                    })
                    .then(r => r.ok ? r.json() : null)
                    .then(data => {
                        if (!data) return;

                        console.log('[Live] Data received:', data);

                        if (typeof data.myReservationsHtml === 'string') {
                            renderReservationCards(data.myReservationsHtml);
                        }
                        if (typeof data.noticeHtml === 'string') {
                            const noticeEl = document.getElementById('reservation-notice');
                            if (noticeEl) noticeEl.innerHTML = data.noticeHtml;
                        }
                        if (typeof data.roomInfoHtml === 'string') {
                            const roomEl = document.getElementById('room-information');
                            if (roomEl) roomEl.innerHTML = data.roomInfoHtml;
                        }

                        const el = document.getElementById('tenant-reservations-modals');
                        if (el && data.reservations) {
                            el.dataset.reservations = JSON.stringify(data.reservations);
                            window.dispatchEvent(new CustomEvent('reservation:data-updated', {
                                detail: data.reservations,
                            }));
                        }
                    })
                    .catch(console.error);
            }

            function renderReservationCards(html) {
                const container = document.getElementById('my-reservations-list');
                if (container) container.innerHTML = html;
            }

            window.addEventListener("reservation:refresh", refreshReservations);

            // Bills: a payment was submitted here, or the admin verified / added one
            let billTimer;
            const refreshSoon = () => {
                clearTimeout(billTimer);
                billTimer = setTimeout(refreshReservations, 400);
            };
            window.addEventListener("billing:refresh", refreshSoon);
            let billingTries = 0;
            (function subscribeBilling() {
                if (!window.LiveTenantChannels?.billing) {
                    if (billingTries++ < 100) setTimeout(subscribeBilling, 50);
                    return;
                }
                window.LiveTenantChannels.billing(refreshSoon);
            })();
        })();
    </script>
@endpush