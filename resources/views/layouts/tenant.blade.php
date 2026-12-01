{{-- resources/views/layouts/tenant.blade.php --}}
@php
    $user = auth()->user();
    $profilePic = $user?->personalInformation?->profile_picture ?? $user?->profile_picture;
    $avatarUrl = $profilePic
        ? (str_starts_with($profilePic, 'http') ? $profilePic : asset('storage/' . $profilePic))
        : null;
    $isTenant = \App\Models\Tenant::isApproved();

    $hasPendingReservation = false;
    $hasUnpaidInvoice = false;
    if ($user) {
        $hasPendingReservation = \App\Models\Reservation::where('user_id', $user->id)
            ->whereIn('status', ['Pending'])
            ->exists();

        $tenantId = $user->tenant?->id;
        if ($tenantId) {
            $hasUnpaidInvoice = \App\Models\Invoice::where('tenant_id', $tenantId)
                ->whereIn('status', ['Unpaid', 'Partial', 'Overdue'])
                ->exists();
        }
    }

    $broadcastConfig = [
        'key'     => env('PUSHER_APP_KEY', ''),
        'cluster' => env('PUSHER_APP_CLUSTER', 'ap1'),
    ];

    // Top navbar (React): resources/js/components/tenant/TenantNavbar.jsx
    $navbarProps = json_encode([
        'active'               => $active ?? 'home',
        'userEmail'            => $user?->email ?? '',
        'userName'             => $user?->personalInformation?->full_name ?? ($user?->name ?? 'Tenant'),
        'userRole'             => $isTenant ? 'Tenant' : 'New Tenant',
        'avatar'               => $avatarUrl,
        'isTenant'             => $isTenant,
        // Services nav: shown only during an active, fully paid stay
        'servicesAvailable'    => $user ? \App\Models\Tenant::canUseServices($user->id) : false,
        // Live badges (kept current over Pusher by the navbar itself)
        'badges'               => $user ? \App\Services\SidebarState::tenant($user)['badges'] : [],
        'hasActiveReservation' => ($hasPendingReservation || $hasUnpaidInvoice),
        'hasPastReservations'  => $isTenant ? true : false,
    ]);
@endphp

<!DOCTYPE html>
<html lang="en" class="h-full w-full overflow-hidden">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'Tenant Portal') — JLM Cozy Cabin</title>
    @include('partials.favicon')

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <script>
        window.__appConfig = {
            userId: {{ $user?->id ?? 'null' }},
            role: @json($user?->role ?? 'guest'),
            isTenant: {{ $user?->isTenant() ? 'true' : 'false' }},
            csrf: @json(csrf_token()),
            broadcast: @json($broadcastConfig),
            tenantId: {{ $user?->tenant?->id ?? 'null' }},
            // Admin → Settings → Security → Session Timeout (idle minutes, applies to tenants too)
            sessionTimeout: {{ $user?->isTenant() ? \App\Services\SecuritySettings::sessionTimeout() : 'null' }},
            heartbeatUrl: @json($user?->isTenant() ? route('tenants.session.heartbeat') : null),
            loginUrl: @json(route('login')),
        };
    </script>

    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.jsx'])
    @stack('styles')
</head>

<body class="bg-slate-50 flex h-full w-full overflow-hidden text-slate-800">

    {{-- MAIN CONTENT AREA (scroll container; the navbar sticks to its top) --}}
    <div class="flex-1 flex flex-col min-w-0 h-full overflow-y-auto relative">

        {{-- TOP NAVBAR (React). Id kept as tenant-header-root: sticky offsets measure it. --}}
        <div id="tenant-header-root" data-react="tenant-navbar"
            data-props="{!! htmlspecialchars($navbarProps, ENT_QUOTES, 'UTF-8') !!}"
            class="sticky top-0 z-[100] min-h-[72px] bg-[#001d4c]"></div>

        @include('layouts.partials.shell-restore', ['ids' => ['tenant-header-root']])

        <main class="flex-1">
            @if (session('error'))
                <div class="w-full max-w-[1440px] mx-auto px-4 md:px-6 xl:px-8 mt-4"><div class="flex items-start gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-[13px] text-amber-800" role="alert">
                    <i class="fa-solid fa-circle-exclamation mt-0.5"></i>
                    <span>{{ session('error') }}</span>
                </div></div>
            @endif
            @yield('content')
        </main>
    </div>

    {{-- CRITICAL: This stack was missing! It tells Blade where to inject @push('scripts') --}}
    @stack('scripts')
</body>
</html>