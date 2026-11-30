<?php
// app/Http/Controllers/Admin/SettingsController.php

namespace App\Http\Controllers\Admin;

use App\Support\InputRules;
use App\Http\Controllers\Controller;
use App\Mail\SettingsVerificationCodeMail;
use App\Models\Announcement;
use App\Models\Invoice;
use App\Models\MaintenanceRequest;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DatabaseBackup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class SettingsController extends Controller
{
    /**
     * Redirect back to settings page preserving the active tab.
     */
    protected function backToTab(string $tab, string $key = 'success', string $message = '')
    {
        return redirect()
            ->route('admin.settings')
            ->withFragment('tab=' . $tab)
            ->with($key, $message);
    }

    /**
     * Display the admin settings page.
     */
    public function index()
    {
        /** @var User $user */
        $user = Auth::user();
        $personalInfo = $user->personalInformation;

        // Calculate Data Management Stats dynamically
        $stats = [
            'tenants'     => Tenant::count(),
            'rooms'       => Room::count(),
            'billing'     => Invoice::count(),
            'maintenance' => MaintenanceRequest::count(),
        ];

        // Real archive candidate counts (for the archive checkboxes)
        $archiveCandidates = [
            'maintenance' => MaintenanceRequest::where('status', 'Completed')
                                ->where('updated_at', '<', now()->subMonths(6))
                                ->count(),
            'reservations' => Reservation::where('status', 'Approved')
                                ->where('updated_at', '<', now()->subYear())
                                ->count(),
            'billing'      => Invoice::where('status', 'Paid')
                                ->where('updated_at', '<', now()->subYears(2))
                                ->count(),
            'announcements' => Announcement::where('is_published', false)
                                ->where('created_at', '<', now()->subDays(90))
                                ->count(),
        ];

        // Database backups (Data Management → Backup Database)
        $backups        = DatabaseBackup::list();
        $backupSummary  = DatabaseBackup::summary($backups);
        $backupSettings = DatabaseBackup::settings();

        return view('admin.settings', compact(
            'user', 'personalInfo', 'stats', 'backups', 'backupSummary', 'backupSettings', 'archiveCandidates'
        ));
    }

    /**
     * Data Management → Backup Database card data (live refresh).
     */
    public function backupState()
    {
        $backups = DatabaseBackup::list();

        return response()->json([
            'summary'  => DatabaseBackup::summary($backups),
            'settings' => DatabaseBackup::settings(),
            'backups'  => array_map(fn ($b) => [
                'name'         => $b['name'],
                'type'         => $b['type'],
                'status'       => $b['status'],
                'error'        => $b['error'] ?? null,
                'date'         => $b['date'],
                'time'         => $b['time'],
                'size_label'   => $b['size_label'],
                'download_url' => $b['downloadable'] ? route('admin.settings.download-backup', $b['name']) : null,
            ], $backups),
        ]);
    }

    /**
     * Data Management → Automatic Backups (on/off, frequency, retention).
     */
    public function updateBackupSettings(Request $request)
    {
        $validated = $request->validate([
            'auto_enabled'   => ['required', 'boolean'],
            'frequency'      => ['required', \Illuminate\Validation\Rule::in(array_keys(DatabaseBackup::FREQUENCIES))],
            'retention_days' => ['required', 'integer', \Illuminate\Validation\Rule::in(array_keys(DatabaseBackup::RETENTIONS))],
        ]);

        $s = DatabaseBackup::saveSettings([
            'auto_enabled'   => (bool) $validated['auto_enabled'],
            'frequency'      => $validated['frequency'],
            'retention_days' => (int) $validated['retention_days'],
        ]);

        AuditLogger::log([
            'action'      => 'UPDATE',
            'module'      => 'SYSTEM',
            'description' => $s['auto_enabled']
                ? 'Automatic backups on: ' . DatabaseBackup::FREQUENCIES[$s['frequency']][0]
                    . ', keep ' . DatabaseBackup::RETENTIONS[$s['retention_days']]
                : 'Automatic backups turned off',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Backup settings saved.',
        ]);
    }

    /**
     * Update the admin's profile (Name and Profile Picture only).
     * Email and Phone are handled via OTP in requestVerification.
     */
    /**
     * Security Options → Session Timeout (idle minutes before auto-logout).
     * One system-wide value: applies to every admin AND tenant session.
     */
    public function updateSecurity(Request $request)
    {
        $validated = $request->validate([
            'session_timeout' => ['required', 'integer', \Illuminate\Validation\Rule::in(User::SESSION_TIMEOUTS)],
        ]);

        $minutes = \App\Services\SecuritySettings::setSessionTimeout((int) $validated['session_timeout']);

        /** @var User $user */
        $user = $request->user();
        // Kept in step for anything still reading the old per-admin column
        $user->update(['session_timeout' => $minutes]);

        // The new timeout counts from now
        $request->session()->put(\App\Http\Middleware\EnforceSessionTimeout::SESSION_KEY, now()->timestamp);

        AuditLogger::log([
            'action'       => 'UPDATE',
            'module'       => 'AUTHENTICATION',
            'description'  => 'Changed session timeout to ' . $minutes . ' minutes (all admin and tenant sessions).',
            'subject_type' => User::class,
            'subject_id'   => $user->id,
        ]);

        return response()->json([
            'success'         => true,
            'message'         => 'Security options updated. The new timeout applies to all admin and tenant sessions.',
            'session_timeout' => $minutes,
        ]);
    }

    /**
     * Preferences → Email Notifications / SMS Alerts.
     */
    public function updatePreferences(Request $request)
    {
        $validated = $request->validate([
            'email_notifications' => ['required', 'boolean'],
            'sms_notifications'   => ['required', 'boolean'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $user->update($validated);

        AuditLogger::log([
            'action'       => 'UPDATE',
            'module'       => 'AUTHENTICATION',
            'description'  => 'Updated notification preferences (email: '
                . ($user->email_notifications ? 'on' : 'off') . ', SMS: '
                . ($user->sms_notifications ? 'on' : 'off') . ').',
            'subject_type' => User::class,
            'subject_id'   => $user->id,
        ]);

        return response()->json([
            'success'             => true,
            'message'             => 'Preferences saved.',
            'email_notifications' => $user->email_notifications,
            'sms_notifications'   => $user->sms_notifications,
        ]);
    }

    public function updateProfile(Request $request)
    {
        /** @var User $user */
        $user = Auth::user();

        $validated = $request->validate([
            'name'            => InputRules::name(),
            'profile_picture' => InputRules::image(false, InputRules::AVATAR_KB),
        ]);

        $user->update(['name' => $validated['name']]);

        // Update or create Personal Information record
        /** @var \App\Models\PersonalInformation $personalInfo */
        $personalInfo = $user->personalInformation()->firstOrCreate(
            ['user_id' => $user->id],
            [
                'full_name'      => $user->name,
                'email'          => $user->email,
                'contact_number' => $user->phone,
            ]
        );

        $personalInfo->full_name = $validated['name'];

        // Handle Profile Picture Upload
        if ($request->hasFile('profile_picture')) {
            if ($personalInfo->profile_picture && Storage::disk('public')->exists($personalInfo->profile_picture)) {
                Storage::disk('public')->delete($personalInfo->profile_picture);
            }

            $path = $request->file('profile_picture')->store('profiles/' . $user->id, 'public');
            $personalInfo->profile_picture = $path;
        }

        $personalInfo->save();

        AuditLogger::log([
            'action'       => 'UPDATE',
            'module'       => 'SETTINGS',
            'description'  => 'Updated Admin Profile settings',
            'subject_type' => User::class,
            'subject_id'   => $user->id,
        ]);

        return $this->backToTab('profile', 'success', 'Profile updated successfully!');
    }

    /**
     * Request an OTP for changing Email, Phone, or Password.
     */
    public function requestVerification(Request $request)
    {
        /** @var User $user */
        $user = Auth::user();
        $request->validate(['action_type' => ['required', \Illuminate\Validation\Rule::in(['email', 'phone', 'password'])]]);
        $actionType = $request->input('action_type'); // email, phone, password

        $rules = [];
        if ($actionType === 'email') {
            $rules['email'] = [...InputRules::email(), 'unique:users,email,' . $user->id];
        } elseif ($actionType === 'phone') {
            $rules['phone'] = InputRules::phone();
        } elseif ($actionType === 'password') {
            $rules['current_password'] = ['required', 'string', 'max:255', 'current_password'];
            $rules['password'] = InputRules::newPassword();
        } else {
            abort(400);
        }

        $validated = $request->validate($rules);

        if ($actionType === 'password' && Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => 'New password must be different from your current password.']);
        }

        // Generate 6-digit code
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $payload = [];
        if ($actionType === 'email') $payload['email'] = $validated['email'];
        if ($actionType === 'phone') $payload['phone'] = $validated['phone'];
        if ($actionType === 'password') $payload['password'] = Hash::make($validated['password']);

        // Store in Cache for 15 minutes instead of database
        Cache::put("settings_verify_{$user->id}", [
            'code' => $code,
            'action_type' => $actionType,
            'payload' => $payload
        ], now()->addMinutes(15));

        // Send to CURRENT email
        Mail::to($user->email)->send(new SettingsVerificationCodeMail($code, $user->name, ucfirst($actionType)));

        return response()->json([
            'success' => true,
            'message' => 'Verification code sent to your current email.',
        ]);
    }

    /**
     * Confirm the OTP and apply the changes.
     */
    public function confirmVerification(Request $request)
    {
        $request->validate(['code' => InputRules::otp()]);
        
        /** @var User $user */
        $user = Auth::user();

        $cachedData = Cache::get("settings_verify_{$user->id}");

        if (!$cachedData || $cachedData['code'] !== $request->code) {
            return response()->json(['message' => 'Invalid or expired code.'], 422);
        }

        $payload = $cachedData['payload'];
        $actionType = $cachedData['action_type'];
        $msg = 'Settings updated successfully!';

        switch ($actionType) {
            case 'email':
                $user->update(['email' => $payload['email']]);
                $personalInfo = $user->personalInformation;
                if ($personalInfo) {
                    $personalInfo->update(['email' => $payload['email']]);
                }
                $msg = 'Email updated successfully!';
                break;

            case 'phone':
                $user->update(['phone' => $payload['phone']]);
                $personalInfo = $user->personalInformation;
                if ($personalInfo) {
                    $personalInfo->update(['contact_number' => $payload['phone']]);
                }
                $msg = 'Phone number updated successfully!';
                break;

            case 'password':
                $user->update(['password' => $payload['password']]);
                $msg = 'Password updated successfully!';
                break;
        }

        // Remove the code from cache so it can't be reused
        Cache::forget("settings_verify_{$user->id}");

        AuditLogger::log([
            'action'       => 'UPDATE',
            'module'       => 'SETTINGS',
            'description'  => "Updated {$actionType} for {$user->name} via email verification",
            'subject_type' => User::class,
            'subject_id'   => $user->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => $msg,
        ]);
    }

    /**
     * Create a database backup snapshot.
     */
    public function backupDatabase()
    {
        @set_time_limit(600);
        $entry = DatabaseBackup::run('manual');

        AuditLogger::log([
            'action'      => 'CREATE',
            'module'      => 'SYSTEM',
            'description' => 'Manual database backup '
                . ($entry['status'] === 'success' ? 'created: ' : 'failed: ') . $entry['name'],
            'status'      => $entry['status'] === 'success' ? 'success' : 'error',
        ]);

        return $entry['status'] === 'success'
            ? $this->backToTab('data', 'success', 'Database backup created: ' . $entry['name'] . ' (' . DatabaseBackup::mb($entry['size']) . ').')
            : $this->backToTab('data', 'error', 'Backup failed: ' . $entry['error']);
    }

    /**
     * Download a specific database backup.
     */
    public function downloadBackup($filename)
    {
        // Security: strip any path traversal attempts
        $filename = basename($filename);
        $path = DatabaseBackup::dir() . DIRECTORY_SEPARATOR . $filename;

        if (!str_ends_with($filename, '.sql') || !File::exists($path)) {
            abort(404, 'Backup file not found.');
        }

        return response()->download($path);
    }

    /**
     * Export system data (supports CSV, JSON, XLSX placeholder).
     */
    public function exportData(Request $request)
    {
        $module = $request->query('module', 'tenants');
        $format = $request->query('format', 'csv');

        // Defense-in-depth: reject unknown module/format at the controller level
        abort_unless(in_array($module, ['tenants', 'rooms', 'billing', 'maintenance'], true), 404);
        abort_unless(in_array($format, ['csv', 'xlsx', 'json'], true), 404);

        $filename = 'export-' . $module . '-' . now()->format('Y-m-d_His');

        AuditLogger::log([
            'action'       => 'EXPORT',
            'module'       => 'SYSTEM',
            'description'  => 'Exported ' . ucfirst($module) . ' data as ' . strtoupper($format),
            'status'       => 'success',
        ]);

        // 1. Handle JSON Export
        if ($format === 'json') {
            $data = [];
            if ($module === 'tenants') {
                $data = Tenant::with(['user', 'room'])->get()->map(fn($t) => [
                    'ID' => $t->id,
                    'Name' => $t->user->name ?? '—',
                    'Email' => $t->user->email ?? '—',
                    'Phone' => $t->user->phone ?? '—',
                    'Room' => $t->room->room_number ?? '—',
                    'Status' => $t->status,
                    'Joined' => $t->created_at?->format('Y-m-d'),
                ]);
            } elseif ($module === 'rooms') {
                $data = Room::all()->map(fn($r) => [
                    'ID' => $r->id,
                    'Room Number' => $r->room_number,
                    'Type' => $r->room_type,
                    'Floor' => $r->floor,
                    'Beds' => $r->total_beds,
                    'Daily Rate' => $r->daily_rent,
                    'Status' => $r->status
                ]);
            } elseif ($module === 'billing') {
                $data = Invoice::latest()->get()->map(fn($inv) => [
                    'Transaction No' => $inv->transaction_no,
                    'Tenant' => $inv->tenant_name,
                    'Total Amount' => $inv->total_amount,
                    'Paid' => $inv->amount_paid,
                    'Balance' => $inv->balance,
                    'Status' => $inv->status,
                    'Due Date' => $inv->due_date
                ]);
            } elseif ($module === 'maintenance') {
                $data = MaintenanceRequest::with(['tenant.user', 'room'])->latest()->get()->map(fn($req) => [
                    'ID' => $req->id,
                    'Title' => $req->title,
                    'Category' => $req->category,
                    'Priority' => $req->priority,
                    'Status' => $req->status,
                    'Tenant' => $req->tenant->user->name ?? '—',
                    'Room' => $req->room->room_number ?? '—',
                    'Date' => $req->created_at?->format('Y-m-d')
                ]);
            }

            return response()->json($data, 200, [
                'Content-Disposition' => 'attachment; filename="' . $filename . '.json"',
            ]);
        }

        // 2. Handle CSV Export (Default) — xlsx falls through to CSV for now
        $filename .= '.csv';

        return response()->streamDownload(function () use ($module) {
            $handle = fopen('php://output', 'w');

            if ($module === 'tenants') {
                fputcsv($handle, ['ID', 'Name', 'Email', 'Phone', 'Room', 'Status', 'Joined']);
                $tenants = Tenant::with(['user', 'room'])->get();
                foreach ($tenants as $t) {
                    fputcsv($handle, [
                        $t->id,
                        $t->user->name ?? '—',
                        $t->user->email ?? '—',
                        $t->user->phone ?? '—',
                        $t->room->room_number ?? '—',
                        $t->status,
                        $t->created_at?->format('Y-m-d'),
                    ]);
                }
            } elseif ($module === 'rooms') {
                fputcsv($handle, ['ID', 'Room Number', 'Type', 'Floor', 'Beds', 'Daily Rate', 'Status']);
                $rooms = Room::all();
                foreach ($rooms as $r) {
                    fputcsv($handle, [
                        $r->id, $r->room_number, $r->room_type, $r->floor, $r->total_beds, $r->daily_rent, $r->status
                    ]);
                }
            } elseif ($module === 'billing') {
                fputcsv($handle, ['Transaction No', 'Tenant', 'Total Amount', 'Paid', 'Balance', 'Status', 'Due Date']);
                $invoices = Invoice::latest()->get();
                foreach ($invoices as $inv) {
                    fputcsv($handle, [
                        $inv->transaction_no, $inv->tenant_name, $inv->total_amount, $inv->amount_paid, $inv->balance, $inv->status, $inv->due_date
                    ]);
                }
            } elseif ($module === 'maintenance') {
                fputcsv($handle, ['ID', 'Title', 'Category', 'Priority', 'Status', 'Tenant', 'Room', 'Date']);
                $requests = MaintenanceRequest::with(['tenant.user', 'room'])->latest()->get();
                foreach ($requests as $req) {
                    fputcsv($handle, [
                        $req->id, $req->title, $req->category, $req->priority, $req->status,
                        $req->tenant->user->name ?? '—',
                        $req->room->room_number ?? '—',
                        $req->created_at?->format('Y-m-d'),
                    ]);
                }
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * Archive old records (soft-mark instead of hard-delete).
     */
    public function archiveRecords(Request $request)
    {
        $request->validate([
            'types'   => ['nullable', 'array', 'max:10'],
            'types.*' => ['string', 'max:30'],
        ]);
        $types = $request->input('types', []);

        if (empty($types)) {
            return $this->backToTab('data', 'error', 'No records selected for archiving.');
        }

        $count = 0;

        DB::beginTransaction();
        try {
            if (in_array('maintenance', $types, true)) {
                $count += MaintenanceRequest::where('status', 'Completed')
                    ->where('updated_at', '<', now()->subMonths(6))
                    ->update(['status' => 'Archived']);
            }
            if (in_array('reservations', $types, true)) {
                $count += Reservation::where('status', 'Approved')
                    ->where('updated_at', '<', now()->subYear())
                    ->update(['status' => 'Archived']);
            }
            if (in_array('billing', $types, true)) {
                // Soft-archive: mark status instead of deleting
                $count += Invoice::where('status', 'Paid')
                    ->where('updated_at', '<', now()->subYears(2))
                    ->update(['status' => 'Archived']);
            }
            if (in_array('announcements', $types, true)) {
                // Soft-archive: unpublish (adjust to is_archived column if added)
                $count += Announcement::where('is_published', false)
                    ->where('created_at', '<', now()->subDays(90))
                    ->update(['is_published' => false]);
            }

            AuditLogger::log([
                'action'       => 'ARCHIVE',
                'module'       => 'SYSTEM',
                'description'  => 'Archived ' . $count . ' old records',
                'status'       => 'success',
            ]);

            DB::commit();
            return $this->backToTab('data', 'success', $count . ' records archived successfully.');
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);
            return $this->backToTab('data', 'error', 'Archiving failed: ' . $e->getMessage());
        }
    }
}