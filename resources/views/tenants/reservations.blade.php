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
                <h2 class="text-xl font-bold">Reserve a Room</h2>
                <p class="text-[13px] text-slate-500">Browse available rooms and submit a reservation request</p>
            </div>
        </div>

        {{-- ============ HOW IT WORKS ============ --}}
        <div class="bg-blue-50 rounded-xl px-4 sm:px-5 py-4 flex items-start gap-3 mb-6 md:mb-7">
            <i class="fa-solid fa-circle-info text-blue-500 mt-0.5"></i>
            <p class="text-[13px] text-blue-800 leading-relaxed">
                <strong>How Reservations Work</strong><br>
                Browse available rooms below, view the 360° virtual tour, then submit your reservation details.
                <strong>Your reservation will be reviewed by the admin. You'll be notified once approved.</strong>
            </p>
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
                    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4 md:gap-5">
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
                            <div class="flex justify-between items-start gap-3">
                                <h4 class="text-[15px] font-bold min-w-0 break-words">{{ $room['name'] }}</h4>
                                <div class="text-sm font-extrabold text-emerald-500 shrink-0">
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
         Hero + reference bar stay put, the details scroll, the footer is always visible.
         Phones: bottom sheet · ≥640px: centered card. Body is filled by openDetails(). --}}
    <div id="booking-details-modal" class="fixed inset-0 z-[1500] hidden" role="dialog" aria-modal="true" aria-labelledby="booking-details-title">
        <div class="absolute inset-0 bg-[#0F1A33]/55 backdrop-blur-sm" data-close-details></div>
        <div class="relative h-full flex items-end sm:items-center justify-center sm:p-6 pointer-events-none">
            <div class="pointer-events-auto w-full sm:max-w-[580px] max-h-[92dvh] sm:max-h-[min(800px,calc(100dvh-3rem))] flex flex-col bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl overflow-hidden">

                {{-- Hero: room photo (or navy placeholder) with status + title on top --}}
                <div class="relative shrink-0 h-44 sm:h-52 bg-gradient-to-br from-[#0A1F44] via-[#13305f] to-[#0F1A33] overflow-hidden">
                    <img data-field="img" src="" alt="" class="absolute inset-0 w-full h-full object-cover hidden">
                    <div data-field="img-placeholder" class="absolute inset-0 flex items-center justify-center" aria-hidden="true">
                        <i class="fa-solid fa-bed text-[88px] text-white/10"></i>
                    </div>
                    <div class="absolute inset-0 bg-gradient-to-t from-[#0F1A33]/90 via-[#0F1A33]/25 to-[#0F1A33]/10" aria-hidden="true"></div>

                    <span class="sm:hidden absolute top-2 left-1/2 -translate-x-1/2 w-10 h-1 rounded-full bg-white/50" aria-hidden="true"></span>
                    <button type="button" data-close-details data-details-x aria-label="Close"
                        class="absolute top-3 right-3 w-9 h-9 rounded-full flex items-center justify-center bg-black/30 hover:bg-black/45 text-white backdrop-blur transition focus:outline-none focus-visible:ring-2 focus-visible:ring-[#E8710A]">
                        <i class="fa-solid fa-xmark text-[16px]" aria-hidden="true"></i>
                    </button>

                    <div class="absolute inset-x-0 bottom-0 px-5 sm:px-6 pb-4 flex items-end justify-between gap-3">
                        <div class="min-w-0">
                            <span data-field="status" class="inline-flex items-center gap-1 h-6 px-2.5 rounded-full text-[11px] font-bold"></span>
                            <h3 id="booking-details-title" data-field="title" class="mt-2 text-[19px] sm:text-[21px] font-bold text-white leading-tight drop-shadow-sm"></h3>
                        </div>
                        <a data-field="tour" href="#" class="hidden shrink-0 inline-flex items-center gap-1.5 h-9 px-3.5 rounded-full bg-white/95 hover:bg-white text-[#0A1F44] text-[12px] font-bold shadow-sm transition">
                            <i class="fa-solid fa-vr-cardboard" aria-hidden="true"></i> 360° tour
                        </a>
                    </div>
                </div>

                {{-- Reference bar --}}
                <div class="shrink-0 flex flex-wrap items-center justify-between gap-x-4 gap-y-1.5 px-5 sm:px-6 py-3 bg-slate-50 border-b border-slate-100 text-[12.5px]">
                    <div class="flex items-center gap-2 min-w-0 text-slate-500">
                        <i class="fa-solid fa-hashtag text-slate-400" aria-hidden="true"></i>
                        <span>Reference</span>
                        <span data-field="reference" class="font-bold text-slate-800 tracking-wide truncate"></span>
                        <button type="button" data-copy-reference aria-label="Copy reference number"
                            class="w-7 h-7 -my-1 rounded-md flex items-center justify-center text-slate-400 hover:text-[#0A1F44] hover:bg-white transition focus:outline-none focus-visible:ring-2 focus-visible:ring-[#E8710A]">
                            <i class="fa-regular fa-copy" aria-hidden="true"></i>
                        </button>
                    </div>
                    <div class="text-slate-500">
                        <i class="fa-regular fa-calendar text-slate-400 mr-1" aria-hidden="true"></i>
                        Submitted <span data-field="submitted" class="font-semibold text-slate-700"></span>
                    </div>
                </div>

                <div class="flex-1 min-h-0 overflow-y-auto overscroll-contain px-5 sm:px-6 py-5 space-y-6" data-field="body"></div>

                <div class="shrink-0 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-2.5 px-5 sm:px-6 py-4 border-t border-slate-100 pb-[max(1rem,env(safe-area-inset-bottom))]">
                    <a href="{{ route('tenants.messages') }}"
                        class="inline-flex items-center justify-center gap-2 h-11 sm:h-10 px-4 rounded-lg text-[13px] font-semibold text-slate-600 hover:text-[#0A1F44] hover:bg-slate-50 transition">
                        <i class="fa-regular fa-comment-dots" aria-hidden="true"></i> Questions? Message us
                    </a>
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
                        <div class="flex justify-between items-start gap-3">
                            <h4 class="text-[15px] font-bold min-w-0 break-words">${room.name}</h4>
                            <div class="text-sm font-extrabold text-emerald-500 shrink-0">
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
                    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4 md:gap-5">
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

            // Same badge look as the "My Reservations" list
            const STATUS_BADGE = {
                Approved: ["bg-emerald-50 text-emerald-700 border border-emerald-200", "fa-regular fa-circle-check"],
                Pending:  ["bg-amber-50 text-amber-700 border border-amber-200", "fa-regular fa-clock"],
            };
            const has = (v) => v !== null && v !== undefined && v !== "" && v !== "—";
            const num = (v) => parseFloat(String(v ?? "0").replace(/,/g, "")) || 0;
            const peso = (v) => "₱" + esc(v);

            const section = (icon, title, inner) =>
                '<section><h4 class="mb-3 flex items-center gap-2 text-[11px] font-bold uppercase tracking-wider text-slate-400">' +
                    '<i class="' + icon + ' text-[12px]" aria-hidden="true"></i>' + esc(title) + '</h4>' + inner + '</section>';

            /** Requested → Under review → Confirmed */
            function progress(status) {
                const steps = [
                    ["Requested", "fa-solid fa-paper-plane"],
                    ["Under review", "fa-solid fa-magnifying-glass"],
                    ["Confirmed", "fa-solid fa-check"],
                ];
                const done = status === "Approved" ? 3 : 1; // steps completed
                const items = steps.map(([label, icon], i) => {
                    const isDone = i < done;
                    const isNow = i === done;
                    const dot = isDone
                        ? "bg-emerald-500 text-white"
                        : isNow ? "bg-amber-50 text-amber-600 ring-2 ring-amber-300" : "bg-slate-100 text-slate-400";
                    const line = i < steps.length - 1
                        ? '<span class="flex-1 h-[3px] mx-1.5 rounded-full ' + (i + 1 < done ? "bg-emerald-500" : "bg-slate-200") + '" aria-hidden="true"></span>'
                        : "";
                    return '<li class="flex items-center ' + (line ? "flex-1" : "") + '">' +
                        '<div class="flex flex-col items-center gap-1.5 w-[74px] text-center">' +
                            '<span class="w-9 h-9 rounded-full flex items-center justify-center text-[13px] ' + dot + '">' +
                                '<i class="' + (isNow ? "fa-solid fa-hourglass-half" : icon) + '" aria-hidden="true"></i></span>' +
                            '<span class="text-[11.5px] font-semibold ' + (isDone || isNow ? "text-slate-800" : "text-slate-400") + '">' + esc(label) + '</span>' +
                        '</div>' + line + '</li>';
                }).join("");
                const hint = status === "Approved"
                    ? "Your stay is confirmed. We look forward to welcoming you!"
                    : "We're reviewing your request. You'll be notified as soon as it's approved.";
                return '<div class="rounded-xl border border-slate-200 px-4 pt-4 pb-3.5">' +
                    '<ol class="flex items-start" aria-label="Reservation progress">' + items + '</ol>' +
                    '<p class="mt-3 text-[12.5px] text-slate-500 text-center">' + esc(hint) + '</p></div>';
            }

            /** "Nov 24, 2026 · 2:00 PM" → date + time, shown as a check-in → check-out timeline */
            function stay(d) {
                const split = (v) => { const [date, time] = String(v || "—").split(" · "); return [date, time || ""]; };
                const [inDate, inTime] = split(d.checkIn);
                const [outDate, outTime] = split(d.checkOut);
                const end = (icon, color, label, date, time, right) =>
                    '<div class="min-w-0 ' + (right ? "text-right" : "") + '">' +
                        '<p class="flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wide text-slate-400 ' + (right ? "justify-end" : "") + '">' +
                            '<i class="' + icon + ' ' + color + '" aria-hidden="true"></i>' + label + '</p>' +
                        '<p class="mt-1 text-[15px] font-bold text-slate-900 leading-snug">' + esc(date) + '</p>' +
                        (time ? '<p class="text-[12px] text-slate-500">' + esc(time) + '</p>' : "") +
                    '</div>';
                const length = d.nights ? d.nights + (Number(d.nights) === 1 ? " day" : " days") : (outDate === "Open-ended" ? "Open" : "");
                return '<div class="grid grid-cols-[1fr_auto_1fr] items-center gap-3 rounded-xl border border-slate-200 p-4">' +
                    end("fa-solid fa-right-to-bracket", "text-emerald-500", "Check-in", inDate, inTime, false) +
                    '<div class="flex flex-col items-center gap-1.5 text-slate-300" aria-hidden="true">' +
                        (length ? '<span class="px-2.5 py-1 rounded-full bg-[#0A1F44]/5 text-[#0A1F44] text-[11px] font-bold whitespace-nowrap">' + esc(length) + '</span>' : "") +
                        '<span class="flex items-center gap-1"><span class="w-6 border-t-2 border-dashed border-slate-300"></span><i class="fa-solid fa-chevron-right text-[10px]"></i></span>' +
                    '</div>' +
                    end("fa-solid fa-right-from-bracket", "text-[#E8710A]", "Check-out", outDate, outTime, true) +
                '</div>';
            }

            function room(d) {
                const tiles = [
                    ["fa-solid fa-door-open", "Room", d.roomNumber],
                    ["fa-solid fa-house", "Room type", d.roomType],
                    ["fa-solid fa-layer-group", "Floor", has(d.floor) ? "Floor " + d.floor : null],
                    ["fa-solid fa-bed", "Bed", d.bed],
                    ["fa-solid fa-tag", "Daily rate", has(d.dailyRent) ? "₱" + d.dailyRent : null],
                ].filter(([, , v]) => has(v));
                if (!tiles.length) return "";
                return '<dl class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">' + tiles.map(([icon, k, v]) =>
                    '<div class="flex items-start gap-2.5 rounded-xl bg-slate-50 border border-slate-100 p-3 min-w-0">' +
                        '<span class="w-8 h-8 shrink-0 rounded-lg bg-white shadow-sm flex items-center justify-center text-[#0A1F44] text-[13px]">' +
                            '<i class="' + icon + '" aria-hidden="true"></i></span>' +
                        '<div class="min-w-0"><dt class="text-[11px] text-slate-500">' + esc(k) + '</dt>' +
                        '<dd class="text-[13px] font-bold text-slate-900 break-words leading-snug">' + esc(v) + '</dd></div>' +
                    '</div>'
                ).join("") + '</dl>';
            }

            function payment(d) {
                const option = { full: "Full payment", half: "50% down payment" }[d.paymentOption] || d.paymentOption;
                const total = num(d.total), paid = num(d.paid), owes = num(d.remaining) > 0;
                const pct = total > 0 ? Math.min(100, Math.round((paid / total) * 100)) : 0;
                const row = (k, v) => has(v)
                    ? '<div class="flex items-center justify-between gap-3 py-1"><dt class="text-[13px] text-slate-600">' + esc(k) + '</dt>' +
                      '<dd class="text-[13.5px] font-bold text-slate-900 tabular-nums">' + peso(v) + '</dd></div>'
                    : "";
                return '<div class="rounded-xl border border-slate-200 overflow-hidden">' +
                    '<div class="px-4 pt-4 pb-3">' +
                        (has(option) ? '<span class="inline-flex items-center gap-1.5 h-6 px-2.5 rounded-full bg-[#0A1F44]/5 text-[#0A1F44] text-[11px] font-bold mb-3">' +
                            '<i class="fa-solid fa-wallet" aria-hidden="true"></i>' + esc(option) + '</span>' : "") +
                        (total > 0
                            ? '<div class="flex items-center justify-between text-[12px] mb-1.5"><span class="text-slate-500">' + peso(d.paid) + ' of ' + peso(d.total) + ' paid</span>' +
                              '<span class="font-bold text-slate-700">' + pct + '%</span></div>' +
                              '<div class="h-2 rounded-full bg-slate-100 overflow-hidden" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' + pct + '">' +
                                '<div class="h-full rounded-full bg-emerald-500 transition-all" style="width:' + pct + '%"></div></div>'
                            : "") +
                        '<dl class="mt-3">' + row("Total charges", d.total) +
                            // Down payment paid at booking, then everything paid so far
                            (has(d.upfront) && num(d.upfront) !== paid ? row("Paid upfront", d.upfront) : "") +
                            row("Total paid", d.paid) + '</dl>' +
                    '</div>' +
                    '<div class="flex items-center justify-between gap-3 px-4 py-3 ' + (owes ? "bg-orange-50" : "bg-emerald-50") + '">' +
                        '<span class="flex items-center gap-2 text-[13px] font-semibold ' + (owes ? "text-orange-800" : "text-emerald-800") + '">' +
                            '<i class="' + (owes ? "fa-solid fa-circle-exclamation" : "fa-solid fa-circle-check") + '" aria-hidden="true"></i>' +
                            (owes ? "Remaining balance" : "Fully paid") + '</span>' +
                        '<span class="text-[17px] font-extrabold tabular-nums ' + (owes ? "text-[#E8710A]" : "text-emerald-600") + '">' + peso(d.remaining ?? "0.00") + '</span>' +
                    '</div>' +
                '</div>';
            }

            function note(text) {
                if (!text) return "";
                return '<div class="flex items-start gap-3 rounded-xl bg-emerald-50 border border-emerald-100 px-4 py-3">' +
                    '<span class="w-8 h-8 shrink-0 rounded-full bg-white flex items-center justify-center text-emerald-600 shadow-sm">' +
                        '<i class="fa-regular fa-message" aria-hidden="true"></i></span>' +
                    '<div class="min-w-0"><p class="text-[11px] font-bold uppercase tracking-wider text-emerald-700">Note from management</p>' +
                    '<p class="mt-0.5 text-[13px] text-emerald-900 break-words">' + esc(text) + '</p></div></div>';
            }

            function openDetails(d) {
                field("title").textContent = d.title || "Reservation";
                field("reference").textContent = d.reference || "—";
                field("submitted").textContent = d.submitted || "—";
                modal.querySelector("[data-copy-reference]").dataset.ref = d.reference || "";

                const img = field("img");
                img.classList.toggle("hidden", !d.img);
                field("img-placeholder").classList.toggle("hidden", !!d.img);
                if (d.img) { img.src = d.img; img.alt = d.title || ""; } else { img.removeAttribute("src"); }
                const tour = field("tour");
                tour.classList.toggle("hidden", !d.tourUrl);
                if (d.tourUrl) tour.href = d.tourUrl;

                const statusEl = field("status");
                const [badgeCls, badgeIcon] = STATUS_BADGE[d.status] || ["bg-slate-100 text-slate-600 border border-slate-200", "fa-regular fa-circle"];
                statusEl.className = "inline-flex items-center gap-1 h-6 px-2.5 rounded-full text-[11px] font-bold " + badgeCls;
                statusEl.innerHTML = '<i class="' + badgeIcon + '" aria-hidden="true"></i> ' + esc(d.status || "");
                statusEl.classList.toggle("hidden", !d.status);

                field("body").innerHTML =
                    note(d.note) +
                    section("fa-solid fa-route", "Status", progress(d.status)) +
                    section("fa-regular fa-calendar-check", "Your stay", stay(d)) +
                    (room(d) ? section("fa-solid fa-door-open", "Room", room(d)) : "") +
                    section("fa-solid fa-receipt", "Payment", payment(d));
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
                const copyBtn = e.target.closest("[data-copy-reference]");
                if (copyBtn && copyBtn.dataset.ref) {
                    navigator.clipboard?.writeText(copyBtn.dataset.ref).then(() => {
                        const icon = copyBtn.querySelector("i");
                        icon.className = "fa-solid fa-check text-emerald-600";
                        copyBtn.setAttribute("aria-label", "Copied");
                        setTimeout(() => {
                            icon.className = "fa-regular fa-copy";
                            copyBtn.setAttribute("aria-label", "Copy reference number");
                        }, 1500);
                    }).catch(() => {});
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
