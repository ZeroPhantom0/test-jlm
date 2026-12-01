{{-- resources/views/layouts/admin.blade.php --}}
@php
    $user = auth()->user();
    $profilePic = $user?->personalInformation?->profile_picture ?? $user?->profile_picture;
    $avatarUrl = $profilePic
        ? (str_starts_with($profilePic, 'http')
            ? $profilePic
            : asset('storage/' . $profilePic))
        : null;

    $headerProps = json_encode([
        'title' => $pageTitle ?? 'Dashboard',
        'userName' => $user?->personalInformation?->full_name ?? ($user?->name ?? 'Administrator'),
        'userRole' => 'Admin',
        'userEmail' => $user?->email ?? '',
        'avatar' => $avatarUrl,
        'showHamburger' => true,
    ]);

    $broadcastConfig = [
        'key' => env('PUSHER_APP_KEY', ''),
        'cluster' => env('PUSHER_APP_CLUSTER', 'ap1'),
    ];
@endphp

<!DOCTYPE html>
<html lang="en" class="h-full w-full overflow-hidden">

<head>
    <meta charset="UTF-8">
    <meta name="viewport"
        content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'Admin Portal') — JLM Cozy Cabin</title>
    @include('partials.favicon')

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <script>
        window.__appConfig = {
            userId: {{ $user?->id ?? 'null' }},
            role: @json($user?->role ?? 'guest'),
            isAdmin: {{ $user?->isAdmin() ? 'true' : 'false' }},
            csrf: @json(csrf_token()),
            broadcast: @json($broadcastConfig),
            // Settings → Security → Session Timeout (idle minutes)
            sessionTimeout: {{ $user?->isAdmin() ? \App\Services\SecuritySettings::sessionTimeout() : 'null' }},
            heartbeatUrl: @json($user?->isAdmin() ? route('admin.session.heartbeat') : null),
        };
    </script>

    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.jsx'])
    @stack('styles')
</head>

<body class="bg-[#f4f6f9] text-slate-900 antialiased flex h-full w-full overflow-hidden">

    <div id="admin-sidebar-overlay" class="fixed inset-0 bg-slate-900/50 z-[999] hidden md:hidden backdrop-blur-sm"></div>

        {{-- SIDEBAR (React) --}}
    @php
        $sidebarProps = json_encode([
            'active'   => $active ?? 'dashboard',
            'userName' => $user?->personalInformation?->full_name ?? ($user?->name ?? 'Administrator'),
            'userRole' => 'Administrator',
            'avatar'   => $avatarUrl,
            // Live badges (kept current over Pusher by the sidebar itself)
            'badges'   => \App\Services\SidebarState::admin()['badges'],
        ]);
    @endphp
    <div 
        id="admin-sidebar-root" 
        data-props="{!! htmlspecialchars($sidebarProps, ENT_QUOTES, 'UTF-8') !!}"
    ></div>

    {{-- MAIN CONTENT AREA --}}
    <div class="flex-1 flex flex-col min-w-0 h-full overflow-y-auto relative">

        {{-- TOP HEADER (React) --}}
        <div id="admin-header-root" data-react="admin-top-header" data-props='{!! $headerProps !!}' class="sticky top-0 z-[100]"></div>

        @include('layouts.partials.shell-restore', ['ids' => ['admin-sidebar-root', 'admin-header-root']])

        <main class="flex-1">
            @yield('content')
        </main>
    </div>

    @stack('scripts')
</body>

</html>