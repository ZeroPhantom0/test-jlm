{{--
    "Room Information" card body (Reservations page). Rendered on page load and
    by TenantReservationController@data for live refreshes.
      $roomInfo — TenantReservationController::roomInfo() (null = no active stay)
--}}
@php
    $btnOutline = 'inline-flex items-center justify-center gap-2 h-9 px-4 rounded-lg border border-slate-300 bg-white text-[12.5px] font-semibold text-slate-700 hover:bg-slate-50 transition';
    $btnNavy = 'inline-flex items-center justify-center gap-2 h-9 px-4 rounded-lg bg-[#0A1F44] hover:bg-[#13305f] text-white text-[12.5px] font-semibold transition';
    $peso = fn ($v) => '₱' . number_format((float) $v, (float) $v == floor((float) $v) ? 0 : 2);
@endphp

@if (! $roomInfo)
    <div class="px-4 sm:px-6 py-10 text-center">
        <div class="w-12 h-12 mx-auto rounded-full bg-slate-100 text-slate-400 flex items-center justify-center text-lg mb-3">
            <i class="fa-solid fa-door-closed" aria-hidden="true"></i>
        </div>
        <p class="text-[14px] font-semibold text-slate-700">You don't have a room yet</p>
        <p class="text-[12.5px] text-slate-500 mt-1">Once your reservation is approved, your room details will show up here.</p>
        <a href="{{ route('tenants.home') }}#browse-rooms" class="{{ $btnNavy }} mt-4">
            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Explore Rooms
        </a>
    </div>
@else
    @php
        $current = $roomInfo['phase'] === 'current';
        $tiles = array_filter([
            ['fa-solid fa-door-open', 'Room', $roomInfo['roomNumber'] ? 'Room ' . $roomInfo['roomNumber'] : null],
            ['fa-solid fa-house', 'Room type', $roomInfo['roomType']],
            ['fa-solid fa-layer-group', 'Floor', $roomInfo['floor'] !== null ? 'Floor ' . $roomInfo['floor'] : null],
            ['fa-solid fa-bed', 'Bed', $roomInfo['bed']],
            ['fa-solid fa-users', 'Capacity', $roomInfo['capacity'] ? $roomInfo['capacity'] . ' ' . \Illuminate\Support\Str::plural('person', (int) $roomInfo['capacity']) : null],
            ['fa-solid fa-tag', 'Daily rate', $roomInfo['dailyRent'] !== null ? $peso($roomInfo['dailyRent']) . '/day' : null],
        ], fn ($t) => filled($t[2]));
        $owes = $roomInfo['balance'] > 0.005;
        $pct = $roomInfo['total'] > 0 ? (int) min(100, round($roomInfo['paid'] / $roomInfo['total'] * 100)) : 100;
    @endphp

    <div class="p-4 sm:p-6 grid grid-cols-1 lg:grid-cols-[minmax(0,340px)_1fr] gap-5 lg:gap-6">

        {{-- Photo --}}
        <div class="relative rounded-xl overflow-hidden bg-gradient-to-br from-[#0A1F44] via-[#13305f] to-[#0F1A33] h-48 sm:h-56 lg:h-full lg:min-h-[240px]">
            @if ($roomInfo['img'])
                <img src="{{ $roomInfo['img'] }}" alt="{{ $roomInfo['title'] }}" class="absolute inset-0 w-full h-full object-cover" loading="lazy">
            @else
                <div class="absolute inset-0 flex items-center justify-center" aria-hidden="true">
                    <i class="fa-solid fa-bed text-[72px] text-white/10"></i>
                </div>
            @endif
            <div class="absolute inset-0 bg-gradient-to-t from-[#0F1A33]/85 via-transparent to-transparent" aria-hidden="true"></div>

            <span class="absolute top-3 left-3 inline-flex items-center gap-1.5 h-6 px-2.5 rounded-full text-[11px] font-bold
                {{ $current ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-700 border border-amber-200' }}">
                <i class="{{ $current ? 'fa-solid fa-key' : 'fa-regular fa-clock' }}" aria-hidden="true"></i>
                {{ $current ? 'Current stay' : 'Upcoming stay' }}
            </span>

            <div class="absolute inset-x-0 bottom-0 p-4 flex items-end justify-between gap-3">
                <div class="min-w-0">
                    <h4 class="text-[17px] font-bold text-white leading-tight drop-shadow-sm break-words">{{ $roomInfo['title'] }}</h4>
                    <p class="text-[11.5px] text-white/75 mt-0.5">Ref {{ $roomInfo['reference'] }}</p>
                </div>
                @if ($roomInfo['tourUrl'])
                    <a href="{{ $roomInfo['tourUrl'] }}" class="shrink-0 inline-flex items-center gap-1.5 h-8 px-3 rounded-full bg-white/95 hover:bg-white text-[#0A1F44] text-[11.5px] font-bold shadow-sm transition">
                        <i class="fa-solid fa-vr-cardboard" aria-hidden="true"></i> 360° tour
                    </a>
                @endif
            </div>
        </div>

        {{-- Details --}}
        <div class="min-w-0 space-y-5">

            {{-- Check-in → check-out --}}
            <div class="rounded-xl border border-slate-200 p-4">
                <div class="grid grid-cols-[1fr_auto_1fr] items-center gap-3">
                    <div class="min-w-0">
                        <p class="flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wide text-slate-400">
                            <i class="fa-solid fa-right-to-bracket text-emerald-500" aria-hidden="true"></i> Check-in
                        </p>
                        <p class="mt-1 text-[14.5px] font-bold text-slate-900 leading-snug">{{ $roomInfo['checkInDate'] ?? '—' }}</p>
                        @if ($roomInfo['checkInTime'])<p class="text-[12px] text-slate-500">{{ $roomInfo['checkInTime'] }}</p>@endif
                    </div>
                    <div class="flex flex-col items-center gap-1.5 text-slate-300" aria-hidden="true">
                        @if ($roomInfo['totalDays'])
                            <span class="px-2.5 py-1 rounded-full bg-[#0A1F44]/5 text-[#0A1F44] text-[11px] font-bold whitespace-nowrap">
                                {{ $roomInfo['totalDays'] }} {{ \Illuminate\Support\Str::plural('day', $roomInfo['totalDays']) }}
                            </span>
                        @endif
                        <span class="flex items-center gap-1"><span class="w-6 border-t-2 border-dashed border-slate-300"></span><i class="fa-solid fa-chevron-right text-[10px]"></i></span>
                    </div>
                    <div class="min-w-0 text-right">
                        <p class="flex items-center justify-end gap-1.5 text-[11px] font-bold uppercase tracking-wide text-slate-400">
                            <i class="fa-solid fa-right-from-bracket text-[#E8710A]" aria-hidden="true"></i> Check-out
                        </p>
                        <p class="mt-1 text-[14.5px] font-bold text-slate-900 leading-snug">{{ $roomInfo['checkOutDate'] ?? 'Open-ended' }}</p>
                        @if ($roomInfo['checkOutTime'])<p class="text-[12px] text-slate-500">{{ $roomInfo['checkOutTime'] }}</p>@endif
                    </div>
                </div>

                <div class="mt-4 pt-3.5 border-t border-slate-100">
                    @if ($current && $roomInfo['totalDays'])
                        <div class="flex items-center justify-between text-[12px] mb-1.5">
                            <span class="text-slate-500">Day <strong class="text-slate-800">{{ $roomInfo['dayNow'] }}</strong> of {{ $roomInfo['totalDays'] }}</span>
                            @if ($roomInfo['untilCheckOut'])<span class="font-semibold text-slate-700">Check-out {{ $roomInfo['untilCheckOut'] }}</span>@endif
                        </div>
                        <div class="h-2 rounded-full bg-slate-100 overflow-hidden" role="progressbar" aria-label="Stay progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $roomInfo['progress'] }}">
                            <div class="h-full rounded-full bg-emerald-500" style="width: {{ $roomInfo['progress'] }}%"></div>
                        </div>
                    @else
                        <p class="text-[12.5px] text-slate-600 flex items-center gap-2">
                            <i class="fa-regular fa-calendar text-amber-500" aria-hidden="true"></i>
                            Your stay starts <strong class="text-slate-800">{{ $roomInfo['untilCheckIn'] ?? 'soon' }}</strong>.
                        </p>
                    @endif
                </div>
            </div>

            {{-- Room facts --}}
            @if ($tiles)
                <dl class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
                    @foreach ($tiles as [$icon, $label, $value])
                        <div class="flex items-start gap-2.5 rounded-xl bg-slate-50 border border-slate-100 p-3 min-w-0">
                            <span class="w-8 h-8 shrink-0 rounded-lg bg-white shadow-sm flex items-center justify-center text-[#0A1F44] text-[13px]">
                                <i class="{{ $icon }}" aria-hidden="true"></i>
                            </span>
                            <div class="min-w-0">
                                <dt class="text-[11px] text-slate-500">{{ $label }}</dt>
                                <dd class="text-[13px] font-bold text-slate-900 break-words leading-snug">{{ $value }}</dd>
                            </div>
                        </div>
                    @endforeach
                </dl>
            @endif

            {{-- Payment --}}
            <div class="rounded-xl border border-slate-200 overflow-hidden">
                <div class="px-4 pt-3.5 pb-3">
                    <div class="flex items-center justify-between text-[12px] mb-1.5">
                        <span class="text-slate-500">{{ $peso($roomInfo['paid']) }} of {{ $peso($roomInfo['total']) }} paid</span>
                        <span class="font-bold text-slate-700">{{ $pct }}%</span>
                    </div>
                    <div class="h-2 rounded-full bg-slate-100 overflow-hidden" role="progressbar" aria-label="Payment progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $pct }}">
                        <div class="h-full rounded-full bg-emerald-500" style="width: {{ $pct }}%"></div>
                    </div>
                </div>
                <div class="flex items-center justify-between gap-3 px-4 py-3 {{ $owes ? 'bg-orange-50' : 'bg-emerald-50' }}">
                    <span class="flex items-center gap-2 text-[13px] font-semibold {{ $owes ? 'text-orange-800' : 'text-emerald-800' }}">
                        <i class="{{ $owes ? 'fa-solid fa-circle-exclamation' : 'fa-solid fa-circle-check' }}" aria-hidden="true"></i>
                        {{ $owes ? 'Remaining balance' : 'Fully paid' }}
                    </span>
                    <span class="text-[16px] font-extrabold tabular-nums {{ $owes ? 'text-[#E8710A]' : 'text-emerald-600' }}">{{ $peso($roomInfo['balance']) }}</span>
                </div>
            </div>

            {{-- Quick actions --}}
            <div class="flex flex-wrap gap-2">
                @if ($roomInfo['servicesAvailable'])
                    <a href="{{ route('tenants.services.maintenance') }}" class="{{ $btnOutline }}">
                        <i class="fa-solid fa-wrench text-slate-500" aria-hidden="true"></i> Request Maintenance
                    </a>
                    <a href="{{ route('tenants.services.stay-extension') }}" class="{{ $btnOutline }}">
                        <i class="fa-solid fa-calendar-plus text-slate-500" aria-hidden="true"></i> Extend Stay
                    </a>
                    <a href="{{ route('tenants.services.room-change') }}" class="{{ $btnOutline }}">
                        <i class="fa-solid fa-right-left text-slate-500" aria-hidden="true"></i> Change Room
                    </a>
                @endif
                <a href="{{ route('tenants.messages') }}" class="{{ $btnOutline }}">
                    <i class="fa-regular fa-comment-dots text-slate-500" aria-hidden="true"></i> Message Admin
                </a>
            </div>
        </div>
    </div>
@endif
