@extends('layouts.tenant', ['active' => 'reservations', 'pageTitle' => 'Reservations'])
@section('title', 'Reservations')

@section('content')
    <div class="p-4 md:p-8 max-w-6xl mx-auto">

        {{-- ============ BANNER ============ --}}
        <div class="flex items-start gap-4 mb-5">
            <div class="w-10 h-10 rounded-lg bg-emerald-100 text-emerald-500 flex items-center justify-center text-lg">
                <i class="fa-regular fa-calendar-plus"></i>
            </div>
            <div class="flex-1">
                <h2 class="text-xl font-bold">Reserve a Room</h2>
                <p class="text-[13px] text-slate-500">Browse available rooms and submit a reservation request</p>
            </div>
        </div>

        {{-- ============ HOW IT WORKS ============ --}}
        <div class="bg-blue-50 rounded-xl px-5 py-4 flex items-start gap-3 mb-7">
            <i class="fa-solid fa-circle-info text-blue-500 mt-0.5"></i>
            <p class="text-[13px] text-blue-800 leading-relaxed">
                <strong>How Reservations Work</strong><br>
                Browse available rooms below, view the 360° virtual tour, then submit your reservation details.
                <strong>Your reservation will be reviewed by the admin. You'll be notified once approved.</strong>
            </p>
        </div>

        {{-- ============ MY RESERVATIONS ============ --}}
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm mb-8 overflow-hidden">
            <div class="px-6 py-[18px] flex items-center gap-2.5 border-b border-slate-200">
                <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                    <i class="fa-regular fa-calendar-check text-emerald-500"></i>
                    My Reservations
                </h3>
            </div>

            <div id="my-reservations-list">
                @include('tenants.partials.my-reservations', ['myReservations' => $myReservations, 'bills' => $bills ?? []])
            </div>
        </div>

        {{-- ============ AVAILABLE ROOMS ============ --}}
        <div class="flex justify-between items-center mb-5 flex-wrap gap-3">
            <h3 class="text-lg font-bold">Available Rooms</h3>
            <div class="text-[12px] text-slate-500" id="room-count-text">
                {{ $rooms->count() }} room{{ $rooms->count() === 1 ? '' : 's' }} available
            </div>
        </div>

        @if ($rooms->isEmpty())
            <div id="rooms-empty-state"
                class="bg-white border border-dashed border-slate-200 rounded-2xl p-12 text-center text-slate-400 mb-8">
                <i class="fa-solid fa-camera text-4xl mb-3 block opacity-40"></i>
                <p class="text-sm font-medium text-slate-600">No rooms with virtual tours yet.</p>
                <p class="text-xs mt-1">The admin needs to publish at least one virtual tour.</p>
            </div>
            <div id="available-rooms-grid" class="flex flex-col gap-8 mb-8 hidden"></div>
        @else
            @php
                $fromPath = '/' . ltrim(request()->path(), '/');
            @endphp

            @php
                // Group like the landing page: Solo Rooms → Barkada Rooms → Bedspace
                $roomCategory = function ($type) {
                    $type = (string) $type;
                    return match (true) {
                        str_contains($type, 'Solo')     => 'Solo Rooms',
                        str_contains($type, 'Barkada')  => 'Barkada Rooms',
                        str_contains($type, 'Bedspace') => 'Bedspace',
                        default                         => 'Other Rooms',
                    };
                };
                $categoryOrder = ['Solo Rooms', 'Barkada Rooms', 'Bedspace', 'Other Rooms'];
                $roomGroups = collect($rooms)
                    ->groupBy(fn ($r) => $roomCategory($r['name']))
                    ->sortBy(fn ($group, $key) => array_search($key, $categoryOrder));
            @endphp

            <div class="flex flex-col gap-8 mb-8" id="available-rooms-grid">
                @foreach ($roomGroups as $category => $groupRooms)
                <div class="room-category-group">
                    <div class="flex items-center gap-4 mb-4">
                        <h3 class="text-[15px] font-bold text-slate-900 whitespace-nowrap">{{ $category }}</h3>
                        <div class="h-px flex-1 bg-slate-200"></div>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                @foreach ($groupRooms as $room)
                    @php
                        $roomData = [
                            'id' => $room['id'],
                            'name' => $room['name'],
                            'roomNumber' => 'ROOM ' . $room['num'],
                            'floor' => $room['floor'],
                            'status' => $room['status'],
                            'is_bookable' => $room['is_bookable'],
                            'has_reserved' => $room['has_reserved'],
                            'is_current_room' => $room['is_current_room'],
                            'empty_beds' => $room['empty_beds'],
                            'occupied_beds' => $room['occupied_beds'], 
                            'tenants' => $room['tenants'], 
                            'price' => $room['price'],
                            'img' => $room['img'],
                            'pax' => $room['pax'],
                            'beds' => $room['beds'],
                            'total_beds' => $room['total_beds'],
                            'bath' => $room['bath'],
                            'description' => $room['desc'],
                            'estDate' => $room['estDate'],
                            'estApprox' => $room['estApprox'],
                            'tourId' => $room['tourId'],
                            'bed_slots' => $room['bed_slots'],
                            'is_female_only' => $room['is_female_only'],
                            'is_male_only' => $room['is_male_only'],
                        ];

                        $tourUrl = route('tour.viewer', [
                            'virtualTour' => $room['tourId'],
                            'from' => $fromPath,
                        ]);

                        $displayStatus = $room['status'];
                    @endphp

                    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden flex flex-col shadow-sm">
                        <a href="{{ $tourUrl }}" aria-label="Open 360° tour for {{ $room['name'] }}"
                            class="relative h-52 block group cursor-pointer">
                            <img src="{{ $room['img'] }}" alt="Room {{ $room['num'] }}"
                                class="w-full h-full object-cover transition-transform duration-300 group-hover:scale-105">

                            {{-- Show actual status only (removed "Reserved by You") --}}
                            <span
                                class="absolute top-3 left-3 text-[11px] font-bold px-3 py-1 rounded-full
                            {{ $displayStatus === 'Occupied' ? 'bg-rose-200 text-rose-700' : '' }}
                            {{ $displayStatus === 'Available' ? 'bg-green-100 text-green-700' : '' }}
                            {{ $displayStatus === 'Reserved' ? 'bg-amber-100 text-amber-700' : '' }}">
                                {{ $displayStatus }}
                            </span>

                            <span
                                class="absolute top-3 right-3 bg-black/60 text-white text-[10px] font-semibold px-2.5 py-1 rounded-full backdrop-blur opacity-0 group-hover:opacity-100 transition-opacity duration-200 pointer-events-none">
                                <i class="fa-solid fa-camera mr-1"></i> View 360° Tour
                            </span>

                            <span
                                class="absolute bottom-3 left-3 bg-blue-50 text-blue-600 text-[10px] font-extrabold uppercase px-2.5 py-1 rounded-md">
                                ROOM {{ $room['num'] }}
                            </span>
                        </a>

                        <div class="p-4 flex flex-col gap-2.5 flex-1">
                            <div class="flex justify-between items-center">
                                <h4 class="text-[15px] font-bold">{{ $room['name'] }}</h4>
                                <div class="text-sm font-extrabold text-emerald-500">
                                    ₱{{ number_format($room['price'], 0) }}<span
                                        class="text-[11px] font-normal text-slate-500">/day</span>
                                </div>
                            </div>

                            <div class="flex gap-3.5 text-[11px] text-slate-500">
                                <span class="flex items-center gap-1"><i class="fa-solid fa-users"></i>
                                    {{ $room['pax'] }}</span>
                                <span class="flex items-center gap-1"><i class="fa-solid fa-bed"></i>
                                    {{ $room['beds'] }}</span>
                            </div>

                            @if ($displayStatus === 'Occupied')
                                <div class="bg-rose-50 border border-rose-100 rounded-lg px-3 py-2 text-[11px] text-rose-700">
                                    <i class="fa-regular fa-clock mr-1"></i> Estimated availability:
                                    <strong>{{ $room['estDate'] ?? 'To be announced' }}</strong>
                                    @if ($room['estApprox'])
                                        <span class="text-rose-500">· {{ $room['estApprox'] }}</span>
                                    @endif
                                </div>
                            @elseif ($displayStatus === 'Reserved' && $room['nextBooking'])
                                <div class="bg-amber-50 border border-amber-100 rounded-lg px-3 py-2 text-[11px] text-amber-700">
                                    <i class="fa-regular fa-calendar mr-1"></i> Booked:
                                    <strong>{{ $room['nextBooking'] }}</strong>
                                    <span class="text-amber-600">· other dates available</span>
                                </div>
                            @endif

                            <div class="grid grid-cols-2 gap-2.5 mt-1.5">
                                <button type="button"
                                    class="open-room-details-btn bg-white border border-slate-200 rounded-lg py-2 text-xs font-semibold inline-flex items-center justify-center gap-1.5 hover:bg-slate-50 transition"
                                    data-room="{{ json_encode($roomData) }}">
                                    <i class="fa-regular fa-eye"></i> Details
                                </button>

                                @if ($room['is_current_room'])
                                    <a href="{{ route('tenants.services.stay-extension') }}?request=1" class="bg-[#F7860F] hover:bg-[#E57700] text-white rounded-lg py-2 text-xs font-semibold inline-flex items-center justify-center gap-1.5 transition">
                                        <i class="fa-regular fa-calendar-plus"></i> Request extension
                                    </a>
                                @elseif ($room['has_reserved'])
                                    <button disabled
                                        class="bg-emerald-100 text-emerald-700 border border-emerald-200 rounded-lg py-2 text-xs font-semibold cursor-not-allowed text-center inline-flex items-center justify-center gap-1.5">
                                        <i class="fa-solid fa-check"></i> Reserved
                                    </button>
                                @elseif ($room['is_bookable'])
                                    <button type="button"
                                        class="open-reserve-modal-btn bg-[#02122c] hover:bg-[#0d2347] text-white rounded-lg py-2 text-xs font-semibold inline-flex items-center justify-center gap-1.5 transition"
                                        data-room="{{ json_encode($roomData) }}">
                                        <i class="fa-regular fa-calendar-check"></i> Reserve
                                    </button>
                                @else
                                    <button disabled
                                        class="bg-slate-100 text-slate-400 rounded-lg py-2 text-xs font-semibold cursor-not-allowed text-center inline-flex items-center justify-center gap-1.5">
                                        <i class="fa-solid fa-ban"></i> {{ $displayStatus }}
                                    </button>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
                    </div>
                </div>
                @endforeach
            </div>
        @endif
    </div>

    <div id="tenant-reservations-modals" data-user-name="{{ auth()->user()?->name }}" data-reservations='@json($reservations ?? [])'></div>

    {{-- Pay Now modal (opens from each bill's .open-payment-modal button, which carries its own data-invoice) --}}
    <div id="payment-modal-root"></div>

    {{-- ============ RESERVATION DETAILS MODAL (filled by the script below) ============ --}}
    {{-- Moved to <body> by the script so the sticky header can't cover it.
         Photo + title stay put, the details scroll, the footer is always visible.
         Phones: bottom sheet · ≥640px: centered card. --}}
    <div id="booking-details-modal" class="fixed inset-0 z-[1500] hidden" role="dialog" aria-modal="true" aria-labelledby="booking-details-title">
        <div class="absolute inset-0 bg-[#0F1A33]/55 backdrop-blur-sm" data-close-details></div>
        <div class="relative h-full flex items-end sm:items-center justify-center sm:p-6 pointer-events-none">
            <div class="pointer-events-auto w-full sm:max-w-[560px] max-h-[92dvh] sm:max-h-[min(760px,calc(100dvh-3rem))] flex flex-col bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl overflow-hidden">
                <div class="relative shrink-0 h-40 sm:h-48 bg-slate-200 hidden" data-field="img-wrap">
                    <img data-field="img" src="" alt="" class="w-full h-full object-cover">
                    <div class="absolute inset-0 bg-gradient-to-t from-black/45 via-transparent to-black/20" aria-hidden="true"></div>
                    <a data-field="tour" href="#" class="hidden absolute bottom-3 right-3 inline-flex items-center gap-1.5 h-9 px-3.5 rounded-full bg-[#0F1A33]/85 hover:bg-[#0F1A33] text-white text-[12px] font-bold backdrop-blur">
                        <i class="fa-solid fa-vr-cardboard" aria-hidden="true"></i> 360° tour
                    </a>
                </div>

                <div class="shrink-0 flex items-start justify-between gap-3 px-5 sm:px-6 pt-5 pb-4 border-b border-slate-100">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 id="booking-details-title" data-field="title" class="text-[17px] sm:text-[18px] font-bold text-slate-900 leading-snug"></h3>
                            <span data-field="status" class="inline-flex items-center h-6 px-2.5 rounded-full text-[11px] font-bold"></span>
                        </div>
                        <p class="text-[12.5px] text-slate-500 mt-1">Reference <span data-field="reference" class="font-semibold text-slate-700"></span></p>
                    </div>
                    <button type="button" data-close-details data-details-x aria-label="Close"
                        class="w-9 h-9 -mr-1.5 shrink-0 rounded-full flex items-center justify-center text-slate-500 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#E8710A]">
                        <i class="fa-solid fa-xmark text-[17px]" aria-hidden="true"></i>
                    </button>
                </div>

                <div class="flex-1 min-h-0 overflow-y-auto overscroll-contain px-5 sm:px-6 py-5 space-y-5" data-field="body"></div>

                <div class="shrink-0 flex justify-end px-5 sm:px-6 py-4 border-t border-slate-100 pb-[max(1rem,env(safe-area-inset-bottom))]">
                    <button type="button" data-close-details
                        class="w-full sm:w-auto inline-flex items-center justify-center h-11 sm:h-10 px-6 rounded-lg bg-[#0A1F44] hover:bg-[#13305f] text-white text-[13.5px] font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-[#0A1F44]">
                        Close
                    </button>
                </div>
            </div>
        </div>
    </div>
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
                console.log('[Live] Fetching new reservation and room data...');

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

                        // Re-render Rooms in real-time
                        if (data.rooms) {
                            console.log('[Live] Re-rendering rooms...');
                            renderRoomCards(data.rooms);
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

            // Re-renders the Available Rooms Grid
            function renderRoomCards(rooms) {
                const grid = document.getElementById('available-rooms-grid');
                const emptyState = document.getElementById('rooms-empty-state');
                const countText = document.getElementById('room-count-text');

                if (!grid) return;

                // Update count text
                if (countText) {
                    countText.textContent = `${rooms.length} room${rooms.length === 1 ? '' : 's'} available`;
                }

                if (!rooms || rooms.length === 0) {
                    if (emptyState) emptyState.classList.remove('hidden');
                    grid.classList.add('hidden');
                    grid.innerHTML = '';
                    return;
                }

                if (emptyState) emptyState.classList.add('hidden');
                grid.classList.remove('hidden');

                const currentPath = window.location.pathname;
                const fromPath = currentPath.startsWith('/') ? currentPath : '/' + currentPath;

                const renderCard = (room) => {
                    const roomData = {
                        id: room.id,
                        name: room.name,
                        roomNumber: 'ROOM ' + room.num,
                        floor: room.floor,
                        status: room.status,
                        is_bookable: room.is_bookable,
                        has_reserved: room.has_reserved,
                        is_current_room: room.is_current_room,
                        empty_beds: room.empty_beds,
                        occupied_beds: room.occupied_beds,
                        tenants: room.tenants,
                        price: room.price,
                        img: room.img,
                        pax: room.pax,
                        beds: room.beds,
                        total_beds: room.total_beds,
                        bath: room.bath,
                        description: room.desc,
                        estDate: room.estDate,
                        estApprox: room.estApprox,
                        tourId: room.tourId,
                        bed_slots: room.bed_slots,
                        is_female_only: room.is_female_only,
                        is_male_only: room.is_male_only
                    };

                    const tourUrl = `/tour/${room.tourId}?from=${encodeURIComponent(fromPath)}`;

                    let displayStatus = room.status;

                    // Status badges styling — show actual status only
                    let statusBadge = '';
                    let badgeClass = '';
                    if (displayStatus === 'Occupied') badgeClass = 'bg-rose-200 text-rose-700';
                    if (displayStatus === 'Available') badgeClass = 'bg-green-100 text-green-700';
                    if (displayStatus === 'Reserved') badgeClass = 'bg-amber-100 text-amber-700';
                    statusBadge =
                        `<span class="absolute top-3 left-3 text-[11px] font-bold px-3 py-1 rounded-full ${badgeClass}">${displayStatus}</span>`;

                    // Action button logic
                    let actionBtn = '';
                    if (room.is_current_room) {
                        actionBtn = `
                    <a href="/tenants/services/stay-extension?request=1" class="bg-[#F7860F] hover:bg-[#E57700] text-white rounded-lg py-2 text-xs font-semibold inline-flex items-center justify-center gap-1.5 transition">
                        <i class="fa-regular fa-calendar-plus"></i> Request extension
                    </a>`;
                    } else if (room.has_reserved) {
                        actionBtn = `
                    <button disabled class="bg-emerald-100 text-emerald-700 border border-emerald-200 rounded-lg py-2 text-xs font-semibold cursor-not-allowed text-center inline-flex items-center justify-center gap-1.5">
                        <i class="fa-solid fa-check"></i> Reserved
                    </button>`;
                    } else if (room.is_bookable) {
                        actionBtn = `
                    <button type="button" class="open-reserve-modal-btn bg-[#02122c] hover:bg-[#0d2347] text-white rounded-lg py-2 text-xs font-semibold inline-flex items-center justify-center gap-1.5 transition" data-room='${JSON.stringify(roomData)}'>
                        <i class="fa-regular fa-calendar-check"></i> Reserve
                    </button>`;
                    } else {
                        actionBtn = `
                    <button disabled class="bg-slate-100 text-slate-400 rounded-lg py-2 text-xs font-semibold cursor-not-allowed text-center inline-flex items-center justify-center gap-1.5">
                        <i class="fa-solid fa-ban"></i> ${room.status}
                    </button>`;
                    }

                    return `
                <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden flex flex-col shadow-sm">
                    <a href="${tourUrl}" aria-label="Open 360° tour for ${room.name}" class="relative h-52 block group cursor-pointer">
                        <img src="${room.img}" alt="Room ${room.num}" class="w-full h-full object-cover transition-transform duration-300 group-hover:scale-105">
                        ${statusBadge}
                        <span class="absolute top-3 right-3 bg-black/60 text-white text-[10px] font-semibold px-2.5 py-1 rounded-full backdrop-blur opacity-0 group-hover:opacity-100 transition-opacity duration-200 pointer-events-none">
                            <i class="fa-solid fa-camera mr-1"></i> View 360° Tour
                        </span>
                        <span class="absolute bottom-3 left-3 bg-blue-50 text-blue-600 text-[10px] font-extrabold uppercase px-2.5 py-1 rounded-md">
                            ROOM ${room.num}
                        </span>
                    </a>
                    <div class="p-4 flex flex-col gap-2.5 flex-1">
                        <div class="flex justify-between items-center">
                            <h4 class="text-[15px] font-bold">${room.name}</h4>
                            <div class="text-sm font-extrabold text-emerald-500">
                                ₱${Number(room.price).toLocaleString()}<span class="text-[11px] font-normal text-slate-500">/day</span>
                            </div>
                        </div>
                        <div class="flex gap-3.5 text-[11px] text-slate-500">
                            <span class="flex items-center gap-1"><i class="fa-solid fa-users"></i> ${room.pax}</span>
                            <span class="flex items-center gap-1"><i class="fa-solid fa-bed"></i> ${room.beds}</span>
                        </div>
                        ${room.status === 'Occupied' ? `
                        <div class="bg-rose-50 border border-rose-100 rounded-lg px-3 py-2 text-[11px] text-rose-700">
                            <i class="fa-regular fa-clock mr-1"></i> Estimated availability:
                            <strong>${room.estDate || 'To be announced'}</strong>
                            ${room.estApprox ? `<span class="text-rose-500">· ${room.estApprox}</span>` : ''}
                        </div>` : (room.status === 'Reserved' && room.nextBooking ? `
                        <div class="bg-amber-50 border border-amber-100 rounded-lg px-3 py-2 text-[11px] text-amber-700">
                            <i class="fa-regular fa-calendar mr-1"></i> Booked:
                            <strong>${room.nextBooking}</strong>
                            <span class="text-amber-600">· other dates available</span>
                        </div>` : '')}
                        <div class="grid grid-cols-2 gap-2.5 mt-1.5">
                            <button type="button" class="open-room-details-btn bg-white border border-slate-200 rounded-lg py-2 text-xs font-semibold inline-flex items-center justify-center gap-1.5 hover:bg-slate-50 transition" data-room='${JSON.stringify(roomData)}'>
                                <i class="fa-regular fa-eye"></i> Details
                            </button>
                            ${actionBtn}
                        </div>
                    </div>
                </div>
            `;
                };

                // Group like the landing page: Solo Rooms → Barkada Rooms → Bedspace
                const categoryOf = (type) => {
                    type = String(type || '');
                    if (type.includes('Solo')) return 'Solo Rooms';
                    if (type.includes('Barkada')) return 'Barkada Rooms';
                    if (type.includes('Bedspace')) return 'Bedspace';
                    return 'Other Rooms';
                };
                const order = ['Solo Rooms', 'Barkada Rooms', 'Bedspace', 'Other Rooms'];
                const groups = {};
                rooms.forEach(room => {
                    (groups[categoryOf(room.name)] ||= []).push(room);
                });

                grid.innerHTML = order
                    .filter(cat => groups[cat]?.length)
                    .map(cat => `
                <div class="room-category-group">
                    <div class="flex items-center gap-4 mb-4">
                        <h3 class="text-[15px] font-bold text-slate-900 whitespace-nowrap">${cat}</h3>
                        <div class="h-px flex-1 bg-slate-200"></div>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        ${groups[cat].map(renderCard).join('')}
                    </div>
                </div>
            `).join('');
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

            // ── View Details ──
            const modal = document.getElementById("booking-details-modal");
            document.body.appendChild(modal); // escape the content area's stacking context
            const field = (name) => modal.querySelector('[data-field="' + name + '"]');
            const esc = (v) => String(v ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
            let lastFocus = null;

            function openDetails(d) {
                field("title").textContent = d.title || "Reservation";
                field("reference").textContent = d.reference || "—";

                const hasImg = !!d.img;
                field("img-wrap").classList.toggle("hidden", !hasImg);
                if (hasImg) field("img").src = d.img;
                const tour = field("tour");
                tour.classList.toggle("hidden", !d.tourUrl);
                if (d.tourUrl) tour.href = d.tourUrl;

                const statusEl = field("status");
                statusEl.textContent = d.status || "";
                statusEl.className = "inline-flex items-center h-6 px-2.5 rounded-full text-[11px] font-bold " +
                    ({ Approved: "bg-emerald-50 text-emerald-700", Pending: "bg-amber-50 text-amber-700" }[d.status] || "bg-slate-100 text-slate-600");
                statusEl.classList.toggle("hidden", !d.status);

                const has = (v) => v !== null && v !== undefined && v !== "";
                const grid = (rows) => '<dl class="grid grid-cols-2 gap-x-4 gap-y-3.5">' +
                    rows.filter(([, v]) => has(v)).map(([k, v]) =>
                        '<div class="min-w-0"><dt class="text-[11.5px] text-slate-500">' + esc(k) + '</dt>' +
                        '<dd class="mt-0.5 text-[13.5px] font-semibold text-slate-900 break-words">' + esc(v) + '</dd></div>'
                    ).join("") + '</dl>';
                const section = (title, inner) =>
                    '<section><h4 class="mb-2.5 text-[11px] font-bold uppercase tracking-wider text-slate-400">' + esc(title) + '</h4>' + inner + '</section>';

                const payment = { full: "Full payment", half: "50% down payment" }[d.paymentOption] || d.paymentOption;
                const owes = parseFloat(String(d.remaining ?? "0").replace(/,/g, "")) > 0;
                const money = (k, v, strong) => has(v)
                    ? '<div class="flex items-center justify-between gap-3 py-1.5"><dt class="text-[13px] ' + (strong ? "font-semibold text-slate-900" : "text-slate-600") + '">' + esc(k) + '</dt>' +
                      '<dd class="text-[13.5px] font-bold tabular-nums ' + (strong ? (owes ? "text-[#E8710A]" : "text-emerald-600") : "text-slate-900") + '">₱' + esc(v) + '</dd></div>'
                    : "";

                field("body").innerHTML =
                    section("Room", grid([
                        ["Room type", d.roomType],
                        ["Room", d.roomNumber],
                        ["Floor", d.floor],
                        ["Bed", d.bed],
                        ["Daily rate", d.dailyRent ? "₱" + d.dailyRent : null],
                    ])) +
                    section("Stay", grid([
                        ["Check-in", d.checkIn],
                        ["Check-out", d.checkOut],
                        ["Length of stay", d.nights ? d.nights + (d.nights === 1 ? " day" : " days") : null],
                        ["Submitted", d.submitted],
                    ])) +
                    section("Payment",
                        '<div class="rounded-xl bg-slate-50 border border-slate-100 px-4 py-2.5">' +
                            (has(payment) ? '<p class="text-[12px] text-slate-500 pb-1.5 mb-1 border-b border-slate-200/70">Option: <span class="font-semibold text-slate-700">' + esc(payment) + '</span></p>' : "") +
                            '<dl>' + money("Total charges", d.total) + money("Paid upfront", d.paid) +
                            '<div class="border-t border-slate-200/70 mt-1 pt-1">' + money("Remaining balance", d.remaining, true) + '</div></dl>' +
                        '</div>') +
                    (d.note ? '<p class="bg-emerald-50 text-emerald-800 text-[12.5px] px-3.5 py-2.5 rounded-lg">' + esc(d.note) + '</p>' : "");
                field("body").scrollTop = 0;

                lastFocus = document.activeElement;
                modal.classList.remove("hidden");
                document.body.style.overflow = "hidden";
                modal.querySelector("[data-details-x]")?.focus();
            }

            function closeDetails() {
                modal.classList.add("hidden");
                document.body.style.overflow = "";
                lastFocus?.focus?.();
            }

            document.addEventListener("click", (e) => {
                const btn = e.target.closest(".open-booking-details-btn");
                if (btn) {
                    try {
                        openDetails(JSON.parse(btn.dataset.details || "{}"));
                    } catch (err) {
                        console.error("Invalid reservation details", err);
                    }
                    return;
                }
                if (e.target.closest("[data-close-details]")) closeDetails();
            });
            document.addEventListener("keydown", (e) => {
                if (e.key === "Escape" && !modal.classList.contains("hidden")) closeDetails();
            });
        })();
    </script>
@endpush
