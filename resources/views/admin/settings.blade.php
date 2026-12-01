@extends('layouts.admin', ['active' => 'settings', 'pageTitle' => 'Settings'])
@section('title', 'Settings')

@section('content')
    <div class="p-4 md:p-8 max-w-[1400px] mx-auto space-y-6">
        <div id="admin-settings-modals"></div>

        {{-- Page Header --}}
        <div class="flex items-center gap-3.5 min-w-0">
            <div class="w-11 h-11 shrink-0 rounded-xl bg-slate-100 text-slate-600 flex items-center justify-center text-lg">
                <i class="fa-solid fa-gear"></i>
            </div>
            <div class="min-w-0">
                <h2 class="text-xl font-bold text-slate-900 truncate">System Settings</h2>
                <p class="text-[13px] text-slate-500 mt-0.5">Configure building management preferences</p>
            </div>
        </div>

        {{-- Success/Error Messages --}}
        @if (session('success'))
            <div
                class="bg-emerald-50 border border-emerald-200 text-emerald-800 text-[13px] rounded-lg px-4 py-3 flex items-center gap-2">
                <i class="fa-solid fa-circle-check"></i>
                {{ session('success') }}
            </div>
        @endif
        @if (session('error'))
            <div
                class="bg-rose-50 border border-rose-200 text-rose-800 text-[13px] rounded-lg px-4 py-3 flex items-center gap-2">
                <i class="fa-solid fa-circle-exclamation"></i>
                {{ session('error') }}
            </div>
        @endif
        @if ($errors->any())
            <div
                class="bg-rose-50 border border-rose-200 text-rose-800 text-[13px] rounded-lg px-4 py-3 flex items-start gap-2">
                <i class="fa-solid fa-circle-exclamation mt-0.5"></i>
                <ul class="list-disc list-inside space-y-0.5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-[240px_1fr] gap-6 items-start">

            {{-- Left Nav Tabs --}}
            <div id="settings-tabs"
                class="bg-white rounded-xl border border-slate-200 shadow-sm p-2 lg:p-3
                        flex flex-row lg:flex-col gap-1
                        overflow-x-auto lg:overflow-visible
                        lg:sticky lg:top-20
                        scrollbar-thin">
                <button data-tab="profile"
                    class="settings-tab active whitespace-nowrap shrink-0 flex items-center justify-between gap-2 px-3.5 py-2.5 lg:py-3 rounded-lg text-[13px] lg:text-[13.5px] font-semibold bg-[#02122b] text-white">
                    <div class="flex items-center gap-2.5">
                        <i class="fa-regular fa-user text-sm"></i>
                        <span>Profile</span>
                    </div>
                    <i class="fa-solid fa-chevron-right text-[11px] hidden lg:inline"></i>
                </button>

                <button data-tab="security"
                    class="settings-tab whitespace-nowrap shrink-0 flex items-center justify-between gap-2 px-3.5 py-2.5 lg:py-3 rounded-lg text-[13px] lg:text-[13.5px] font-semibold text-slate-600 hover:bg-slate-50 transition">
                    <div class="flex items-center gap-2.5">
                        <i class="fa-solid fa-lock text-sm"></i>
                        <span>Security</span>
                    </div>
                </button>

                <button data-tab="preferences"
                    class="settings-tab whitespace-nowrap shrink-0 flex items-center justify-between gap-2 px-3.5 py-2.5 lg:py-3 rounded-lg text-[13px] lg:text-[13.5px] font-semibold text-slate-600 hover:bg-slate-50 transition">
                    <div class="flex items-center gap-2.5">
                        <i class="fa-solid fa-palette text-sm"></i>
                        <span>Preferences</span>
                    </div>
                </button>

                <button data-tab="data"
                    class="settings-tab whitespace-nowrap shrink-0 flex items-center justify-between gap-2 px-3.5 py-2.5 lg:py-3 rounded-lg text-[13px] lg:text-[13.5px] font-semibold text-slate-600 hover:bg-slate-50 transition">
                    <div class="flex items-center gap-2.5">
                        <i class="fa-solid fa-database text-sm"></i>
                        <span>Data Management</span>
                    </div>
                </button>
            </div>

            {{-- Right Panels --}}
            <div class="min-w-0 space-y-6">

                {{-- PROFILE (Merged with General) --}}
                <div class="settings-panel" data-panel="profile">
                    <form action="{{ route('admin.settings.profile') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        @method('PUT')

                        <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 sm:p-6 mb-6">
                            <h3 class="text-base font-bold text-slate-900 mb-1">Personal Information</h3>
                            <p class="text-[12.5px] text-slate-500 mb-5">Update your profile details</p>

                            @php
                                $avatarSrc = $personalInfo?->profile_picture
                                    ? (str_starts_with($personalInfo->profile_picture, 'http')
                                        ? $personalInfo->profile_picture
                                        : asset('storage/' . $personalInfo->profile_picture))
                                    : null;
                            @endphp

                            <div class="flex flex-col sm:flex-row sm:items-center gap-4 mb-6">
                                @if ($avatarSrc)
                                    <img id="profile-preview" src="{{ $avatarSrc }}" alt="Avatar"
                                        class="w-16 h-16 rounded-full object-cover border border-slate-200 shrink-0">
                                @else
                                    <div id="profile-preview-fallback"
                                        class="w-16 h-16 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center border border-slate-200 text-2xl shrink-0">
                                        <i class="fa-solid fa-user"></i>
                                    </div>
                                    <img id="profile-preview" src=""
                                        class="w-16 h-16 rounded-full object-cover border border-slate-200 hidden"
                                        alt="Avatar">
                                @endif

                                <div class="min-w-0">
                                    <h4 class="text-[15px] font-bold text-slate-900 truncate">{{ $user->name }}</h4>
                                    <p class="text-xs text-slate-500 mb-1">Admin</p>
                                    <label for="profile-photo-input"
                                        class="text-emerald-500 text-xs font-semibold cursor-pointer hover:underline">
                                        Change photo
                                    </label>
                                    <input type="file" id="profile-photo-input" name="profile_picture" accept="image/*"
                                        class="hidden">
                                </div>
                            </div>

                            <div class="mb-4">
                                <label class="block text-[12.5px] font-medium text-slate-800 mb-1.5">Full Name</label>
                                <input type="text" maxlength="{{ \App\Support\InputRules::NAME }}" name="name" value="{{ old('name', $user->name) }}" required data-name-input data-label="Full name"
                                    class="w-full border border-slate-200 rounded-lg px-3.5 py-2.5 text-[13px] outline-none focus:border-slate-400">
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                                <div>
                                    <div class="flex items-center justify-between mb-1.5">
                                        <label class="block text-[12.5px] font-medium text-slate-800">Email Address</label>
                                        <button type="button"
                                            class="text-[11px] font-bold text-emerald-600 hover:underline"
                                            onclick="openAdminSettingsModal('email')">Change</button>
                                    </div>
                                    <input readonly value="{{ $user->email }}"
                                        class="w-full border border-slate-200 bg-slate-50 text-slate-500 rounded-lg px-3.5 py-2.5 text-[13px] outline-none cursor-not-allowed">
                                </div>
                                <div>
                                    <div class="flex items-center justify-between mb-1.5">
                                        <label class="block text-[12.5px] font-medium text-slate-800">Phone Number</label>
                                        <button type="button"
                                            class="text-[11px] font-bold text-emerald-600 hover:underline"
                                            onclick="openAdminSettingsModal('phone')">Change</button>
                                    </div>
                                    <input readonly value="{{ $user->phone ?? 'Not set' }}"
                                        class="w-full border border-slate-200 bg-slate-50 text-slate-500 rounded-lg px-3.5 py-2.5 text-[13px] outline-none cursor-not-allowed">
                                </div>
                            </div>

                            <div class="mb-4">
                                <label class="block text-[12.5px] font-medium text-slate-800 mb-1.5">Role</label>
                                <input type="text" value="Admin" disabled
                                    class="w-full border border-slate-200 bg-slate-50 text-slate-500 rounded-lg px-3.5 py-2.5 text-[13px] outline-none cursor-not-allowed">
                            </div>
                        </div>

                        <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 sm:p-6">
                            <h3 class="text-base font-bold text-slate-900 mb-1">Building Information</h3>
                            <p class="text-[12.5px] text-slate-500 mb-5">Basic information about your property</p>

                            <div class="mb-4">
                                <label class="block text-[12.5px] font-medium text-slate-800 mb-1.5">Building Name</label>
                                <input type="text" value="JLM Cozy Cabin" disabled
                                    class="w-full border border-slate-200 bg-slate-50 rounded-lg px-3.5 py-2.5 text-[13px] outline-none cursor-not-allowed text-slate-500">
                            </div>

                            <div class="mb-4">
                                <label class="block text-[12.5px] font-medium text-slate-800 mb-1.5">Address</label>
                                <input type="text" value="1517 M.H. Del Pilar St., Ermita, Manila" disabled
                                    class="w-full border border-slate-200 bg-slate-50 rounded-lg px-3.5 py-2.5 text-[13px] outline-none cursor-not-allowed text-slate-500">
                            </div>

                            <div class="flex justify-end mt-5">
                                <button type="submit"
                                    class="bg-[#02122b] text-white px-5 py-2.5 rounded-lg text-[13px] font-semibold inline-flex items-center gap-2 hover:bg-[#092042] transition">
                                    <i class="fa-regular fa-floppy-disk"></i> Save Profile
                                </button>
                            </div>
                        </div>
                    </form>
                </div>

                {{-- SECURITY --}}
                <div class="settings-panel hidden" data-panel="security">
                    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 sm:p-6 mb-6">
                        <h3 class="text-base font-bold text-slate-900 mb-1">Security Settings</h3>
                        <p class="text-[12.5px] text-slate-500 mb-5">Manage your account password</p>

                        <div class="bg-slate-50 border border-slate-100 rounded-xl p-5 flex items-center justify-between">
                            <div class="flex items-center gap-3">
                                <div
                                    class="w-10 h-10 rounded-full bg-white border border-slate-200 flex items-center justify-center text-slate-600">
                                    <i class="fa-solid fa-key"></i>
                                </div>
                                <div>
                                    <div class="text-[14px] font-bold text-slate-900">Password</div>
                                    <div class="text-[12px] text-slate-500">Update your password securely</div>
                                </div>
                            </div>
                            <button type="button" onclick="openAdminSettingsModal('password')"
                                class="bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 px-4 py-2 rounded-lg text-[13px] font-semibold transition">
                                Change Password
                            </button>
                        </div>
                    </div>

                    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 sm:p-6">
                        <h3 class="text-base font-bold text-slate-900 mb-1">Security Options</h3>
                        <p class="text-[12.5px] text-slate-500 mb-5">Manage advanced security features</p>

                        <form id="security-options-form" data-settings-save data-url="{{ route('admin.settings.security') }}">
                            <div class="mb-4 md:w-1/2">
                                <label for="session-timeout" class="block text-[12.5px] font-medium text-slate-800 mb-1.5">Session Timeout</label>
                                <select id="session-timeout" name="session_timeout"
                                    class="w-full border border-slate-200 rounded-lg px-3.5 py-2.5 text-[13px] outline-none focus:border-slate-400 bg-white">
                                    @foreach ([30 => '30 minutes', 60 => '1 hour', 120 => '2 hours'] as $mins => $label)
                                        <option value="{{ $mins }}" @selected(\App\Services\SecuritySettings::sessionTimeout() === $mins)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <p class="text-[11.5px] text-slate-500 mt-1.5">
                                    Applies to <strong class="font-semibold text-slate-700">all admin and tenant accounts</strong>:
                                    anyone signed in is logged out automatically after this long without activity.
                                </p>
                            </div>

                            <div class="flex items-center justify-end gap-3 pt-2">
                                <span class="settings-save-status text-[12px]" aria-live="polite"></span>
                                <button type="submit"
                                    class="bg-[#02122b] hover:bg-[#092042] disabled:opacity-60 text-white px-5 py-2.5 rounded-lg text-[13px] font-semibold inline-flex items-center gap-2 transition">
                                    <i class="fa-regular fa-floppy-disk"></i> Update
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                {{-- PREFERENCES --}}
                <div class="settings-panel hidden" data-panel="preferences">
                    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 sm:p-6">
                        <h3 class="text-base font-bold text-slate-900 mb-1">Preferences</h3>
                        <p class="text-[12.5px] text-slate-500 mb-5">Customize your boarding house experience</p>

                        <form id="preferences-form" data-settings-save data-url="{{ route('admin.settings.preferences') }}">
                        @foreach ([['id' => 'email_notifications', 'label' => 'Email Notifications', 'desc' => 'Receive updates via email', 'icon' => 'fa-regular fa-envelope', 'default' => $user->email_notifications ?? true], ['id' => 'sms_notifications', 'label' => 'SMS Alerts', 'desc' => 'Get text message updates', 'icon' => 'fa-regular fa-comment-dots', 'default' => $user->sms_notifications ?? true]] as $pref)
                            <div
                                class="flex items-center justify-between gap-3 py-3 border-b border-slate-100 last:border-b-0">
                                <div class="flex items-start gap-3 min-w-0">
                                    <i class="{{ $pref['icon'] }} text-[15px] text-slate-900 mt-0.5 shrink-0"></i>
                                    <div class="min-w-0">
                                        <div class="text-[13.5px] font-semibold text-slate-900">{{ $pref['label'] }}</div>
                                        <div class="text-xs text-slate-500">{{ $pref['desc'] }}</div>
                                    </div>
                                </div>
                                <label class="relative inline-flex items-center w-11 h-6 cursor-pointer shrink-0">
                                    <input type="checkbox" name="{{ $pref['id'] }}" @if ($pref['default']) checked @endif
                                        class="peer sr-only">
                                    <span
                                        class="absolute inset-0 bg-slate-200 rounded-full transition peer-checked:bg-emerald-500"></span>
                                    <span
                                        class="absolute left-[2px] top-[2px] bg-white w-5 h-5 rounded-full shadow transition-transform peer-checked:translate-x-5"></span>
                                </label>
                            </div>
                        @endforeach

                            <div class="flex items-center justify-end gap-3 pt-5">
                                <span class="settings-save-status text-[12px]" aria-live="polite"></span>
                                <button type="submit"
                                    class="bg-[#02122b] hover:bg-[#092042] disabled:opacity-60 text-white px-5 py-2.5 rounded-lg text-[13px] font-semibold inline-flex items-center gap-2 transition">
                                    <i class="fa-regular fa-floppy-disk"></i> Save Preferences
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                {{-- DATA MANAGEMENT --}}
                <div class="settings-panel hidden" data-panel="data">
                    {{-- BACKUP DATABASE --}}
                    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 sm:p-6 mb-6">
                        <h3 class="text-base font-bold text-slate-900 mb-1">Backup Database</h3>
                        <p class="text-[12.5px] text-slate-500 pb-5 mb-5 border-b border-slate-200">
                            Create and manage database snapshots to protect your data</p>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4 mb-5">
                            {{-- Manual backup: one click takes a snapshot right now --}}
                            <form action="{{ route('admin.settings.backup') }}" method="POST" id="backup-now-form" class="h-full">
                                @csrf
                                <button type="submit" id="backup-now-btn" title="Take a manual backup now"
                                    class="group w-full h-full min-h-[76px] bg-[#02122b] hover:bg-[#092042] hover:shadow-lg hover:-translate-y-0.5 active:translate-y-0 disabled:opacity-70 disabled:cursor-wait disabled:translate-y-0 text-white rounded-xl px-4 py-4 flex items-center gap-3.5 text-left transition">
                                    <i id="backup-now-icon" class="fa-regular fa-hard-drive text-[17px] shrink-0"></i>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-[14px] font-semibold" id="backup-now-label">Backup Now</span>
                                        <span class="block text-[12px] text-white/70">Manual snapshot</span>
                                    </span>
                                    <i class="fa-solid fa-arrow-right text-[12px] text-white/60 group-hover:text-white group-hover:translate-x-0.5 transition shrink-0"></i>
                                </button>
                            </form>

                            <div class="min-h-[76px] bg-amber-50 border border-amber-300 rounded-xl px-4 py-4 flex items-center gap-3.5">
                                <i class="fa-regular fa-circle-check text-[17px] text-amber-500 shrink-0"></i>
                                <div class="min-w-0">
                                    <div class="text-[14px] font-semibold text-amber-600">Last Backup</div>
                                    <div class="text-[12px] text-amber-500 truncate" id="backup-last">
                                        {{ $backupSummary['last'] ?? 'No backups yet' }}
                                    </div>
                                </div>
                            </div>

                            <div class="min-h-[76px] bg-slate-50 border border-slate-200 rounded-xl px-4 py-4 flex items-center gap-3.5">
                                <i class="fa-solid fa-database text-[17px] text-slate-500 shrink-0"></i>
                                <div class="min-w-0">
                                    <div class="text-[14px] font-semibold text-slate-900">Total Backups</div>
                                    <div class="text-[12px] text-slate-500" id="backup-total">
                                        {{ $backupSummary['count'] }} {{ Str::plural('snapshot', $backupSummary['count']) }} &bull; {{ $backupSummary['total_label'] }}
                                    </div>
                                </div>
                            </div>
                        </div>

                        @php $scheduler = \App\Services\DatabaseBackup::schedulerStatus(); @endphp
                        @if ($backupSettings['auto_enabled'] && ! $scheduler['running'])
                            <div class="bg-amber-50 border border-amber-200 rounded-[10px] p-4 flex gap-3.5 mb-6" role="alert">
                                <i class="fa-solid fa-triangle-exclamation text-amber-600 text-base mt-0.5 shrink-0"></i>
                                <div class="text-[13px] text-amber-900 leading-relaxed">
                                    <strong>Automatic backups are not running.</strong>
                                    The server's scheduler
                                    {{ $scheduler['last_run_label'] ? 'last ran ' . $scheduler['last_run_label'] : 'has never run' }}.
                                    Add a cron job on the hosting that runs every minute:
                                    <code class="block mt-1.5 bg-white/70 border border-amber-200 rounded px-2 py-1 text-[12px] break-all">cd {{ base_path() }} &amp;&amp; php artisan schedule:run &gt;&gt; /dev/null 2&gt;&amp;1</code>
                                    <span class="block mt-1 text-amber-800/80">Manual backups still work in the meantime.</span>
                                </div>
                            </div>
                        @endif

                        @if ($backupSettings['auto_enabled'])
                            @php
                                $lastAuto = \App\Services\DatabaseBackup::lastAuto();
                                $lastAutoAt = $lastAuto ? \Illuminate\Support\Carbon::parse($lastAuto['created_at'])->timezone(config('app.timezone'))->format('M j, Y g:i A') : null;
                                $nextAuto = \App\Services\DatabaseBackup::nextAutoLabel();
                            @endphp
                            @if ($lastAuto && ($lastAuto['status'] ?? '') === 'failed')
                                <div class="bg-rose-50 border border-rose-200 rounded-[10px] p-4 flex gap-3.5 mb-6" role="alert">
                                    <i class="fa-solid fa-circle-xmark text-rose-600 text-base mt-0.5 shrink-0"></i>
                                    <div class="text-[13px] text-rose-900 leading-relaxed min-w-0">
                                        <strong>The last automatic backup failed</strong> ({{ $lastAutoAt }}).
                                        <code class="block mt-1.5 bg-white/70 border border-rose-200 rounded px-2 py-1 text-[12px] break-all">{{ $lastAuto['error'] ?: 'Unknown error' }}</code>
                                        <span class="block mt-1 text-rose-800/80">It will try again at the next scheduled time{{ $nextAuto ? ' (' . $nextAuto . ')' : '' }}.</span>
                                    </div>
                                </div>
                            @endif
                            <p class="text-[12.5px] text-slate-500 -mt-2 mb-4">
                                <i class="fa-regular fa-clock mr-1"></i>
                                Last automatic backup: <strong class="text-slate-700">{{ $lastAutoAt ?? 'none yet' }}</strong>
                                @if ($nextAuto) · Next: <strong class="text-slate-700">{{ $nextAuto }}</strong> @endif
                            </p>
                        @endif

                        <form id="backup-settings-form" data-settings-save data-url="{{ route('admin.settings.backup-settings') }}">
                            <div class="border border-slate-200 rounded-xl px-5 py-4 mb-6">
                                <div class="flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="text-[14px] font-bold text-slate-900">Automatic Backups</div>
                                        <div class="text-[12px] text-slate-500">Schedule regular database snapshots</div>
                                    </div>
                                    <label class="relative inline-flex items-center w-11 h-6 cursor-pointer shrink-0">
                                        <input type="checkbox" name="auto_enabled" id="backup-auto-toggle"
                                            @checked($backupSettings['auto_enabled']) class="peer sr-only">
                                        <span class="absolute inset-0 bg-slate-200 rounded-full transition peer-checked:bg-emerald-500"></span>
                                        <span class="absolute left-[2px] top-[2px] bg-white w-5 h-5 rounded-full shadow transition-transform peer-checked:translate-x-5"></span>
                                    </label>
                                </div>

                                <div id="backup-auto-options"
                                    class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-4 pt-4 border-t border-slate-100 {{ $backupSettings['auto_enabled'] ? '' : 'hidden' }}">
                                    <div>
                                        <label for="backup-frequency" class="block text-[12.5px] font-medium text-slate-800 mb-1.5">Frequency</label>
                                        <select id="backup-frequency" name="frequency"
                                            class="w-full border border-slate-200 rounded-lg px-3.5 py-2.5 text-[13px] outline-none focus:border-slate-400 bg-white">
                                            @foreach (\App\Services\DatabaseBackup::FREQUENCIES as $key => [$label])
                                                <option value="{{ $key }}" @selected($backupSettings['frequency'] === $key)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label for="backup-retention" class="block text-[12.5px] font-medium text-slate-800 mb-1.5">Retention Period</label>
                                        <select id="backup-retention" name="retention_days"
                                            class="w-full border border-slate-200 rounded-lg px-3.5 py-2.5 text-[13px] outline-none focus:border-slate-400 bg-white">
                                            @foreach (\App\Services\DatabaseBackup::RETENTIONS as $days => $label)
                                                <option value="{{ $days }}" @selected($backupSettings['retention_days'] === $days)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <h4 class="text-[14px] font-bold text-slate-900 mb-3">Recent Backups</h4>
                            <div class="border border-slate-200 rounded-xl overflow-x-auto">
                                <table class="w-full min-w-[560px] text-left">
                                    <thead class="bg-slate-50 border-b border-slate-200">
                                        <tr class="text-[11.5px] font-semibold text-slate-500 uppercase tracking-wide">
                                            <th class="px-5 py-3">File</th>
                                            <th class="px-3 py-3">Date</th>
                                            <th class="px-3 py-3">Size</th>
                                            <th class="px-3 py-3">Status</th>
                                            <th class="px-3 py-3">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-200" id="backup-tbody" data-url="{{ route('admin.settings.backup-state') }}">
                                        @forelse ($backups as $b)
                                            <tr class="text-[13px]">
                                                <td class="px-5 py-4">
                                                    <div class="flex items-center gap-3 min-w-0">
                                                        <i class="fa-regular fa-hard-drive text-slate-400 shrink-0"></i>
                                                        <div class="min-w-0">
                                                            <div class="font-medium text-slate-900 truncate max-w-[200px]" title="{{ $b['name'] }}">{{ $b['name'] }}</div>
                                                            <div class="text-[12px] text-slate-400">{{ $b['type'] === 'auto' ? 'Auto' : 'Manual' }}</div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="px-3 py-4 text-slate-500 leading-snug">{{ $b['date'] }}<br>{{ $b['time'] }}</td>
                                                <td class="px-3 py-4 text-slate-500">{{ $b['size_label'] }}</td>
                                                <td class="px-3 py-4">
                                                    @if ($b['status'] === 'success')
                                                        <span class="inline-flex items-center gap-1.5 bg-emerald-50 text-emerald-600 text-[12px] font-semibold px-2.5 py-1 rounded-full whitespace-nowrap">
                                                            <i class="fa-regular fa-circle-check"></i> Success
                                                        </span>
                                                    @else
                                                        <span class="inline-flex items-center gap-1.5 bg-rose-50 text-rose-600 text-[12px] font-semibold px-2.5 py-1 rounded-full whitespace-nowrap"
                                                            @if (!empty($b['error'])) title="{{ $b['error'] }}" @endif>
                                                            <i class="fa-solid fa-triangle-exclamation"></i> Failed
                                                        </span>
                                                    @endif
                                                </td>
                                                <td class="px-3 py-4">
                                                    @if ($b['downloadable'])
                                                        <a href="{{ route('admin.settings.download-backup', pathinfo($b['name'], PATHINFO_FILENAME)) }}" download
                                                            class="inline-flex items-center gap-1.5 text-emerald-600 hover:text-emerald-700 font-medium whitespace-nowrap">
                                                            <i class="fa-solid fa-download"></i> Download
                                                        </a>
                                                    @endif
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="5" class="px-5 py-8 text-center text-[13px] text-slate-400">
                                                    <i class="fa-regular fa-hard-drive text-xl block mb-2"></i>
                                                    No backups yet. Click <span class="font-semibold text-slate-600">Backup Now</span> to create one.
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>

                            <div class="flex items-center justify-end gap-3 mt-6">
                                <span class="settings-save-status text-[12px]" aria-live="polite"></span>
                                <button type="submit"
                                    class="bg-[#02122b] hover:bg-[#092042] disabled:opacity-60 text-white px-5 py-2.5 rounded-lg text-[13px] font-semibold inline-flex items-center gap-2 transition">
                                    <i class="fa-regular fa-floppy-disk"></i> Save Backup Settings
                                </button>
                            </div>
                        </form>
                    </div>

                    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 sm:p-6 mb-6">
                        <h3 class="text-base font-bold text-slate-900 mb-1">Export System Data</h3>
                        <p class="text-[12.5px] text-slate-500 mb-5">Download records for reporting, compliance, or
                            migration</p>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4 mb-5">
                            <label
                                class="export-format-card selected border-2 border-emerald-500 bg-emerald-50 rounded-[10px] p-4 text-center cursor-pointer transition"
                                data-format="csv">
                                <input type="radio" name="export_format" value="csv" checked class="hidden">
                                <i class="fa-solid fa-file-csv text-[20px] text-emerald-500 mb-1.5 block"></i>
                                <span class="block text-[13px] font-bold text-emerald-500">CSV</span>
                                <span class="block text-[11px] text-slate-500 mt-0.5">Spreadsheet friendly</span>
                            </label>

                            <label
                                class="export-format-card border border-slate-200 bg-white rounded-[10px] p-4 text-center cursor-pointer transition hover:border-slate-300"
                                data-format="xlsx">
                                <input type="radio" name="export_format" value="xlsx" class="hidden">
                                <i class="fa-solid fa-file-excel text-[20px] text-slate-400 mb-1.5 block"></i>
                                <span class="block text-[13px] font-bold text-slate-900">Excel (.xlsx)</span>
                                <span class="block text-[11px] text-slate-500 mt-0.5">Formatted workbook</span>
                            </label>

                            <label
                                class="export-format-card border border-slate-200 bg-white rounded-[10px] p-4 text-center cursor-pointer transition hover:border-slate-300"
                                data-format="json">
                                <input type="radio" name="export_format" value="json" class="hidden">
                                <i class="fa-solid fa-code text-[20px] text-slate-400 mb-1.5 block"></i>
                                <span class="block text-[13px] font-bold text-slate-900">JSON</span>
                                <span class="block text-[11px] text-slate-500 mt-0.5">Raw structured data</span>
                            </label>
                        </div>

                        <h4 class="text-[13.5px] font-bold text-slate-900 mb-3">Select Modules to Export</h4>
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                            <a href="{{ route('admin.settings.export', ['module' => 'tenants', 'format' => 'csv']) }}"
                                class="module-export-box border border-slate-200 bg-white rounded-lg px-3 py-3 cursor-pointer transition hover:border-slate-400 block text-left"
                                data-module="tenants" data-base-url="{{ route('admin.settings.export') }}" download>
                                <i class="fa-solid fa-users text-[14px] text-slate-500 mb-1 block"></i>
                                <div class="text-[12px] font-semibold text-slate-900">Tenants</div>
                                <div class="text-[11px] text-slate-500">{{ $stats['tenants'] }} records</div>
                            </a>

                            <a href="{{ route('admin.settings.export', ['module' => 'rooms', 'format' => 'csv']) }}"
                                class="module-export-box border border-slate-200 bg-white rounded-lg px-3 py-3 cursor-pointer transition hover:border-slate-400 block text-left"
                                data-module="rooms" data-base-url="{{ route('admin.settings.export') }}" download>
                                <i class="fa-solid fa-bed text-[14px] text-slate-500 mb-1 block"></i>
                                <div class="text-[12px] font-semibold text-slate-900">Rooms</div>
                                <div class="text-[11px] text-slate-500">{{ $stats['rooms'] }} profiles</div>
                            </a>

                            <a href="{{ route('admin.settings.export', ['module' => 'billing', 'format' => 'csv']) }}"
                                class="module-export-box border border-slate-200 bg-white rounded-lg px-3 py-3 cursor-pointer transition hover:border-slate-400 block text-left"
                                data-module="billing" data-base-url="{{ route('admin.settings.export') }}" download>
                                <i class="fa-solid fa-credit-card text-[14px] text-slate-500 mb-1 block"></i>
                                <div class="text-[12px] font-semibold text-slate-900">Billing</div>
                                <div class="text-[11px] text-slate-500">{{ $stats['billing'] }} invoices</div>
                            </a>

                            <a href="{{ route('admin.settings.export', ['module' => 'maintenance', 'format' => 'csv']) }}"
                                class="module-export-box border border-slate-200 bg-white rounded-lg px-3 py-3 cursor-pointer transition hover:border-slate-400 block text-left"
                                data-module="maintenance" data-base-url="{{ route('admin.settings.export') }}" download>
                                <i class="fa-solid fa-wrench text-[14px] text-slate-500 mb-1 block"></i>
                                <div class="text-[12px] font-semibold text-slate-900">Maintenance</div>
                                <div class="text-[11px] text-slate-500">{{ $stats['maintenance'] }} requests</div>
                            </a>
                        </div>
                    </div>

                    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 sm:p-6 mb-6">
                        <h3 class="text-base font-bold text-slate-900 mb-1">Archive Records</h3>
                        <p class="text-[12.5px] text-slate-500 mb-5">Tidy the admin lists by hiding old, finished records</p>

                        <div class="bg-sky-50 border border-sky-200 rounded-[10px] p-4 flex gap-3.5 mb-6">
                            <i class="fa-solid fa-circle-info text-sky-600 text-base mt-0.5 shrink-0"></i>
                            <div class="text-[13px] text-sky-900 leading-relaxed">
                                Archiving <strong>does not delete or change anything</strong>. Archived records keep their
                                status, still count in revenue, reports and History, and are only hidden from the Billing,
                                Maintenance and Announcements lists. You can restore them any time below.
                                <span class="block mt-1 text-sky-800/80">Archiving is not a backup: to recover lost data, use
                                    Backup Database.</span>
                            </div>
                        </div>

                        <form action="{{ route('admin.settings.archive') }}" method="POST">
                            @csrf
                            <div class="flex flex-col gap-3">
                                @foreach (\App\Services\RecordArchive::TITLES as $arcKey => $arcTitle)
                                    @php $arc = ['key' => $arcKey, 'title' => $arcTitle, 'count' => $archiveCandidates[$arcKey] ?? 0]; @endphp
                                    @php $isEmpty = $arc['count'] === 0; @endphp
                                    <label
                                        class="archive-item flex items-center justify-between gap-3 px-4 sm:px-5 py-4 rounded-xl bg-white border-[1.5px] border-slate-200 transition {{ $isEmpty ? 'cursor-not-allowed opacity-70' : 'cursor-pointer hover:border-slate-300' }}">
                                        <div class="flex items-center gap-3 sm:gap-4 min-w-0">
                                            <input type="checkbox" name="types[]" value="{{ $arc['key'] }}"
                                                data-count="{{ $arc['count'] }}"
                                                class="archive-checkbox w-5 h-5 rounded-[5px] border-2 border-slate-300 text-emerald-500 focus:ring-emerald-500 shrink-0"
                                                @if ($isEmpty) disabled @endif>
                                            <div class="min-w-0">
                                                <div
                                                    class="archive-title text-sm font-semibold text-slate-900 break-words">
                                                    {{ $arc['title'] }}</div>
                                                <div class="archive-sub text-[12.5px] text-slate-500">{{ $arc['count'] }}
                                                    records @if ($isEmpty)
                                                        <span class="text-slate-400">• nothing to archive</span>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    </label>
                                @endforeach
                            </div>

                            <div
                                class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mt-6 pt-4 border-t border-slate-200">
                                <div class="text-[13px] text-slate-500">
                                    <span class="font-semibold text-slate-900" id="archive-count">0</span> records
                                    selected for archiving
                                </div>
                                <button type="submit" id="archive-submit-btn"
                                    class="bg-[#f97316] hover:bg-[#ea580c] text-white rounded-lg px-5 py-2.5 text-[13px] font-semibold inline-flex items-center justify-center gap-2 transition disabled:opacity-50 disabled:cursor-not-allowed w-full sm:w-auto"
                                    disabled>
                                    <i class="fa-solid fa-box-archive"></i> Archive Selected
                                </button>
                            </div>
                        </form>
                    </div>

                    {{-- Archived Records: see and restore what was archived --}}
                    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 sm:p-6">
                        <h3 class="text-base font-bold text-slate-900 mb-1">Archived Records</h3>
                        <p class="text-[12.5px] text-slate-500 mb-5">Restore puts a record back in its active list, exactly as
                            it was.</p>

                        @php $arcLabels = ['maintenance' => 'Maintenance', 'reservations' => 'Reservations', 'billing' => 'Billing', 'announcements' => 'Announcements']; @endphp
                        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-5">
                            @foreach ($arcLabels as $arcKey => $arcName)
                                @php $n = $archivedCounts[$arcKey] ?? 0; @endphp
                                <div class="rounded-xl border border-slate-200 px-4 py-3">
                                    <div class="text-[12px] font-semibold text-slate-500">{{ $arcName }}</div>
                                    <div class="text-lg font-bold text-slate-900">{{ number_format($n) }}</div>
                                    @if ($n > 0)
                                        <form action="{{ route('admin.settings.archive.restore') }}" method="POST"
                                            onsubmit="return confirm('Restore all {{ $n }} archived {{ strtolower($arcName) }} record(s)?')">
                                            @csrf
                                            <input type="hidden" name="type" value="{{ $arcKey }}">
                                            <button type="submit"
                                                class="text-[12px] font-semibold text-[#ea580c] hover:underline">Restore all</button>
                                        </form>
                                    @else
                                        <div class="text-[12px] text-slate-400">None archived</div>
                                    @endif
                                </div>
                            @endforeach
                        </div>

                        @if ($archivedRecords->isEmpty())
                            <p class="text-[13px] text-slate-500 bg-slate-50 rounded-lg px-4 py-3">No archived records.</p>
                        @else
                            <ul class="divide-y divide-slate-100 border border-slate-200 rounded-xl max-h-[360px] overflow-y-auto">
                                @foreach ($archivedRecords as $rec)
                                    <li class="flex items-center justify-between gap-3 px-4 py-3">
                                        <div class="min-w-0">
                                            <div class="text-[13px] font-semibold text-slate-900 truncate">{{ $rec['label'] }}</div>
                                            <div class="text-[12px] text-slate-500">{{ $rec['detail'] }} · archived {{ $rec['archived'] }}</div>
                                        </div>
                                        <form action="{{ route('admin.settings.archive.restore') }}" method="POST" class="shrink-0">
                                            @csrf
                                            <input type="hidden" name="type" value="{{ $rec['type'] }}">
                                            <input type="hidden" name="id" value="{{ $rec['id'] }}">
                                            <button type="submit"
                                                class="border border-slate-300 hover:border-slate-400 rounded-lg px-3 py-1.5 text-[12px] font-semibold text-slate-700 inline-flex items-center gap-1.5">
                                                <i class="fa-solid fa-rotate-left"></i> Restore
                                            </button>
                                        </form>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        window.openAdminSettingsModal = function(action) {
            window.dispatchEvent(new CustomEvent('admin-settings:open-modal', {
                detail: {
                    action
                }
            }));
        };

        (function() {
            // 1. TAB SWITCHING
            const tabs = document.querySelectorAll('.settings-tab');
            const panels = document.querySelectorAll('.settings-panel');

            function activateTab(tab) {
                tabs.forEach(t => {
                    t.classList.remove('active', 'bg-[#02122b]', 'text-white');
                    t.classList.add('text-slate-600', 'hover:bg-slate-50');
                    t.querySelectorAll('.fa-chevron-right').forEach(c => c.remove());
                });

                tab.classList.add('active', 'bg-[#02122b]', 'text-white');
                tab.classList.remove('text-slate-600', 'hover:bg-slate-50');

                const arrow = document.createElement('i');
                arrow.className = 'fa-solid fa-chevron-right text-[11px] hidden lg:inline';
                tab.appendChild(arrow);

                panels.forEach(p => p.classList.add('hidden'));
                const target = document.querySelector(`.settings-panel[data-panel="${tab.dataset.tab}"]`);
                if (target) target.classList.remove('hidden');
            }

            tabs.forEach(tab => {
                tab.addEventListener('click', () => activateTab(tab));
            });

            // 2. RESTORE ACTIVE TAB
            (function restoreTab() {
                const hash = window.location.hash.replace(/^#/, '');
                let wanted = null;
                if (hash.startsWith('tab=')) {
                    wanted = hash.slice(4);
                } else if (hash && document.querySelector(`.settings-tab[data-tab="${hash}"]`)) {
                    wanted = hash;
                }
                if (wanted) {
                    const tab = document.querySelector(`.settings-tab[data-tab="${wanted}"]`);
                    if (tab) activateTab(tab);
                }
            })();

            // 3. CHANGE PHOTO PREVIEW
            const photoInput = document.getElementById('profile-photo-input');
            if (photoInput) {
                photoInput.addEventListener('change', () => {
                    const file = photoInput.files?.[0];
                    if (file) {
                        const img = document.getElementById('profile-preview');
                        const fallback = document.getElementById('profile-preview-fallback');
                        if (img) {
                            img.src = URL.createObjectURL(file);
                            img.classList.remove('hidden');
                        }
                        if (fallback) fallback.classList.add('hidden');
                    }
                });
            }

            // 4. EXPORT FORMAT SELECTION
            const formatCards = document.querySelectorAll('.export-format-card');
            let selectedFormat = 'csv';

            formatCards.forEach(card => {
                card.addEventListener('click', () => {
                    formatCards.forEach(c => {
                        c.classList.remove('selected', 'border-2', 'border-emerald-500',
                            'bg-emerald-50');
                        c.classList.add('border', 'border-slate-200', 'bg-white');
                        const icon = c.querySelector('i');
                        const title = c.querySelector('span:first-of-type');
                        if (icon) {
                            icon.classList.remove('text-emerald-500');
                            icon.classList.add('text-slate-400');
                        }
                        if (title) {
                            title.classList.remove('text-emerald-500');
                            title.classList.add('text-slate-900');
                        }
                    });

                    card.classList.add('selected', 'border-2', 'border-emerald-500', 'bg-emerald-50');
                    card.classList.remove('border', 'border-slate-200', 'bg-white');
                    const icon = card.querySelector('i');
                    const title = card.querySelector('span:first-of-type');
                    if (icon) {
                        icon.classList.remove('text-slate-400');
                        icon.classList.add('text-emerald-500');
                    }
                    if (title) {
                        title.classList.remove('text-slate-900');
                        title.classList.add('text-emerald-500');
                    }

                    selectedFormat = card.dataset.format;
                    updateExportLinks();
                });
            });

            function updateExportLinks() {
                document.querySelectorAll('.module-export-box').forEach(link => {
                    const module = link.dataset.module;
                    const base = link.dataset.baseUrl;
                    if (module && base) {
                        link.href =
                            `${base}?module=${encodeURIComponent(module)}&format=${encodeURIComponent(selectedFormat)}`;
                    }
                });
            }
            updateExportLinks();

            // 5. ARCHIVE SELECTION COUNTER
            const archiveItems = document.querySelectorAll('.archive-item');
            const archiveCountEl = document.getElementById('archive-count');
            const archiveSubmitBtn = document.getElementById('archive-submit-btn');

            function updateArchiveCount() {
                let total = 0;
                document.querySelectorAll('.archive-item input[type="checkbox"]:checked').forEach(cb => {
                    total += parseInt(cb.dataset.count || '0', 10);
                });
                if (archiveCountEl) archiveCountEl.textContent = total.toLocaleString();
                if (archiveSubmitBtn) archiveSubmitBtn.disabled = total === 0;
            }

            archiveItems.forEach(item => {
                const checkbox = item.querySelector('input[type="checkbox"]');
                if (checkbox && !checkbox.disabled) {
                    checkbox.addEventListener('change', () => {
                        if (checkbox.checked) {
                            item.classList.add('border-emerald-500', 'bg-emerald-50');
                        } else {
                            item.classList.remove('border-emerald-500', 'bg-emerald-50');
                        }
                        updateArchiveCount();
                    });
                }
            });

            updateArchiveCount();

            // 6. BACKUP DATABASE
            const autoToggle = document.getElementById('backup-auto-toggle');
            const autoOptions = document.getElementById('backup-auto-options');
            if (autoToggle && autoOptions) {
                autoToggle.addEventListener('change', () => {
                    autoOptions.classList.toggle('hidden', !autoToggle.checked);
                });
            }

            // Live backup list: a manual / automatic backup finishing anywhere
            // (scheduler, another admin) refreshes the stats and the table
            const backupTbody = document.getElementById('backup-tbody');
            if (backupTbody) {
                const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({
                    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
                }[c]));

                const rowHtml = (b) => `
                    <tr class="text-[13px]">
                        <td class="px-5 py-4">
                            <div class="flex items-center gap-3 min-w-0">
                                <i class="fa-regular fa-hard-drive text-slate-400 shrink-0"></i>
                                <div class="min-w-0">
                                    <div class="font-medium text-slate-900 truncate max-w-[200px]" title="${esc(b.name)}">${esc(b.name)}</div>
                                    <div class="text-[12px] text-slate-400">${b.type === 'auto' ? 'Auto' : 'Manual'}</div>
                                </div>
                            </div>
                        </td>
                        <td class="px-3 py-4 text-slate-500 leading-snug">${esc(b.date)}<br>${esc(b.time)}</td>
                        <td class="px-3 py-4 text-slate-500">${esc(b.size_label)}</td>
                        <td class="px-3 py-4">
                            ${b.status === 'success'
                                ? `<span class="inline-flex items-center gap-1.5 bg-emerald-50 text-emerald-600 text-[12px] font-semibold px-2.5 py-1 rounded-full whitespace-nowrap"><i class="fa-regular fa-circle-check"></i> Success</span>`
                                : `<span class="inline-flex items-center gap-1.5 bg-rose-50 text-rose-600 text-[12px] font-semibold px-2.5 py-1 rounded-full whitespace-nowrap" ${b.error ? `title="${esc(b.error)}"` : ''}><i class="fa-solid fa-triangle-exclamation"></i> Failed</span>`}
                        </td>
                        <td class="px-3 py-4">
                            ${b.download_url ? `<a href="${esc(b.download_url)}" download class="inline-flex items-center gap-1.5 text-emerald-600 hover:text-emerald-700 font-medium whitespace-nowrap"><i class="fa-solid fa-download"></i> Download</a>` : ''}
                        </td>
                    </tr>`;

                const emptyHtml = `
                    <tr><td colspan="5" class="px-5 py-8 text-center text-[13px] text-slate-400">
                        <i class="fa-regular fa-hard-drive text-xl block mb-2"></i>
                        No backups yet. Click <span class="font-semibold text-slate-600">Backup Now</span> to create one.
                    </td></tr>`;

                let inFlight = false;
                const refreshBackups = async () => {
                    if (inFlight) return;
                    inFlight = true;
                    try {
                        const res = await fetch(backupTbody.dataset.url, {
                            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            credentials: 'same-origin',
                        });
                        if (!res.ok) return;
                        const data = await res.json();
                        const s = data.summary || {};
                        const last = document.getElementById('backup-last');
                        const total = document.getElementById('backup-total');
                        if (last) last.textContent = s.last || 'No backups yet';
                        if (total) total.textContent = `${s.count} ${s.count === 1 ? 'snapshot' : 'snapshots'} • ${s.total_label}`;
                        backupTbody.innerHTML = (data.backups || []).length
                            ? data.backups.map(rowHtml).join('')
                            : emptyHtml;
                    } catch (_) {
                        // best-effort
                    } finally {
                        inFlight = false;
                    }
                };

                let timer;
                const onEvent = () => { clearTimeout(timer); timer = setTimeout(refreshBackups, 300); };
                // Echo is set up by the app bundle (a deferred module) → subscribe once it ran
                const subscribe = () => { try { window.LiveAdminChannels?.backups?.(onEvent); } catch (_) {} };
                if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', subscribe);
                else subscribe();
                document.addEventListener('echo:connected', onEvent);
                // Fallback: the socket is down, or a scheduled backup ran while away
                setInterval(() => {
                    if (document.visibilityState === 'visible' && window.__liveAvailable !== true) refreshBackups();
                }, 20000);
                document.addEventListener('visibilitychange', () => {
                    if (document.visibilityState === 'visible') onEvent();
                });
            }

            const backupForm = document.getElementById('backup-now-form');
            if (backupForm) {
                backupForm.addEventListener('submit', () => {
                    const btn = document.getElementById('backup-now-btn');
                    const icon = document.getElementById('backup-now-icon');
                    const label = document.getElementById('backup-now-label');
                    if (btn) btn.disabled = true;
                    if (icon) icon.className = 'fa-solid fa-spinner fa-spin text-[17px] shrink-0';
                    if (label) label.textContent = 'Backing up…';
                });
            }
        })();
    </script>
@endpush
