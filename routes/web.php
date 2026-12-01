<?php
// routes/web.php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\LandingController;
use App\Http\Controllers\ChatbotController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\IdVerificationController;
use App\Http\Controllers\PublicTourViewerController;
use App\Http\Controllers\AdminNotificationController;
use App\Http\Controllers\TenantNotificationController;

// Admin Controllers
use App\Http\Controllers\Admin\AnnouncementController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BillingController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\HistoryController;
use App\Http\Controllers\Admin\MaintenanceController;
use App\Http\Controllers\Admin\MessageController;
use App\Http\Controllers\Admin\ReportsController;
use App\Http\Controllers\Admin\ReservationController;
use App\Http\Controllers\Admin\RoomChangeController;
use App\Http\Controllers\Admin\RoomController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\StayExtensionController;
use App\Http\Controllers\Admin\TenantController;
use App\Http\Controllers\Admin\TourHotspotController;
use App\Http\Controllers\Admin\TourSceneController;
use App\Http\Controllers\Admin\VirtualTourController;

// Tenant Controllers
use App\Http\Controllers\Tenant\TenantAnnouncementController;
use App\Http\Controllers\Tenant\TenantHomeController;
use App\Http\Controllers\Tenant\TenantHistoryController;
use App\Http\Controllers\Tenant\TenantMaintenanceController;
use App\Http\Controllers\Tenant\TenantMessageController;
use App\Http\Controllers\Tenant\TenantReservationController;
use App\Http\Controllers\Tenant\TenantRoomChangeController;
use App\Http\Controllers\Tenant\TenantSettingsController;
use App\Http\Controllers\Tenant\TenantStayExtensionController;

use App\Models\TourScene;
use App\Models\VirtualTour;

// ============================================================
// PUBLIC ROUTES
// ============================================================

Route::get('/', [LandingController::class, 'index'])
    ->middleware('prevent.back.cache')
    ->name('landing');

// Landing-page FAQ chatbot (public, rate-limited)
Route::prefix('chatbot')->name('chatbot.')->middleware('throttle:60,1')->group(function () {
    Route::get('/',                    [ChatbotController::class, 'bootstrap'])->name('bootstrap');
    Route::post('/ask',                [ChatbotController::class, 'ask'])->name('ask');
    Route::get('/category/{category}', [ChatbotController::class, 'category'])->name('category');
    Route::get('/faq/{faq}',           [ChatbotController::class, 'faq'])->name('faq');
});

// Landing-page contact form → emails the admin inbox (public, rate-limited)
Route::post('/contact', [ContactController::class, 'send'])
    ->middleware('throttle:5,1')
    ->name('contact.send');

Route::get('/tour/{virtualTour}',[PublicTourViewerController::class, 'show'])
    ->name('tour.viewer');

Route::get('/tour-scene-data/{scene}', function (TourScene $scene) {
    return response()->json([
        'scene'    => $scene,
        'hotspots' => $scene->hotspots,
    ]);
})->name('tour.scene-data');


// ============================================================
// AUTHENTICATION (guest)
// ============================================================

Route::middleware('guest')->group(function () {
    // --- ADMIN LOGIN ---
    Route::get('/admin/login',  [AuthController::class, 'showAdminLogin'])->name('admin.login');
    Route::post('/admin/login', [AuthController::class, 'adminLogin']);

    Route::middleware('prevent.back.cache')->group(function () {
        Route::get('/admin/login/verify',  [AuthController::class, 'showAdminVerify'])->name('admin.login.verify');
        Route::post('/admin/login/verify', [AuthController::class, 'adminVerify'])->name('admin.login.verify.submit');
    });

    Route::post('/admin/login/resend', [AuthController::class, 'adminResendCode'])->name('admin.login.resend');
    Route::post('/admin/login/cancel', [AuthController::class, 'adminCancelVerification'])->name('admin.login.cancel');

    // --- TENANT LOGIN ---
    Route::get('/login',  [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);

    Route::get('/signup',  [AuthController::class, 'showSignup'])->name('signup');
    Route::post('/signup', [AuthController::class, 'signup']);

    Route::get('/auth/google',          [AuthController::class, 'redirectToGoogle'])->name('auth.google');
    Route::get('/auth/google/callback', [AuthController::class, 'handleGoogleCallback'])->name('auth.google.callback');

    // 🔑 Google Terms gate for brand-new signups
    Route::get('/auth/google/terms',         [AuthController::class, 'showGoogleTerms'])->name('auth.google.terms');
    Route::post('/auth/google/terms',        [AuthController::class, 'acceptGoogleTerms'])->name('auth.google.terms.accept');
    Route::post('/auth/google/terms/cancel', [AuthController::class, 'cancelGoogleTerms'])->name('auth.google.terms.cancel');

    Route::middleware('prevent.back.cache')->group(function () {
        Route::get('/login/verify',  [AuthController::class, 'showVerify'])->name('login.verify');
        Route::post('/login/verify', [AuthController::class, 'verify'])->name('login.verify.submit');
    });

    Route::post('/login/resend', [AuthController::class, 'resendCode'])->name('login.resend');
    Route::post('/login/cancel', [AuthController::class, 'cancelVerification'])->name('login.cancel');

    // ---------- PASSWORD RESET ----------
    Route::get('/forgot-password',        [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password',       [AuthController::class, 'sendPasswordResetLink'])->name('password.email');
    Route::get('/password/reset/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/password/reset',        [AuthController::class, 'resetPassword'])->name('password.update');
});

Route::post('/logout', [AuthController::class, 'logout'])->name('logout');


// ============================================================
// ONBOARDING
// Open to a PENDING sign-up (no account yet) or a logged-in user who
// never finished; EnsureOnboardingStep decides. The account itself is
// only created when identity verification is submitted.
// ============================================================

Route::post('/signup/cancel', [AuthController::class, 'cancelSignup'])->name('signup.cancel');
Route::get('/signup/file/{field}', [AuthController::class, 'pendingSignupFile'])->name('signup.file');

Route::group([], function () {
    Route::get('/personal-information', [AuthController::class, 'showPersonalInformation'])
        ->middleware('onboarding.step:personal')
        ->name('personal-information');

    Route::post('/personal-information', [AuthController::class, 'storePersonalInformation'])
        ->middleware('onboarding.step:personal');

    Route::get('/identity-verification', [AuthController::class, 'showIdentityVerification'])
        ->middleware('onboarding.step:identity')
        ->name('identity-verification');

    Route::post('/identity-verification', [AuthController::class, 'storeIdentityVerification'])
        ->middleware('onboarding.step:identity');

    // ID scanner (PhilippineIdScanner): checks the text OCR'd in the browser
    Route::post('/api/id-verification/verify', [IdVerificationController::class, 'verify'])
        ->middleware(['onboarding.step:identity', 'throttle:15,1'])
        ->name('id-verification.verify');
});


// ============================================================
// TENANT PORTAL
// ============================================================

Route::middleware(['auth', 'onboarding.complete', 'prevent.back.cache'])
    ->prefix('tenants')
    ->name('tenants.')
    ->group(function () {

        // ---------- Home ----------
        Route::get('/',           [TenantHomeController::class, 'index'])->name('home');
        Route::get('/home/rooms', [TenantHomeController::class, 'rooms'])->name('home.rooms');
        
        // Payment processing (moved from Billing)
        Route::post('/home/pay',            [TenantHomeController::class, 'pay'])->name('home.pay');
        Route::post('/home/cancel-payment', [TenantHomeController::class, 'cancelPayment'])->name('home.cancel-payment');
        // Inline GCash receipt check (OCR.space): limited, each scan costs API quota
        Route::post('/home/parse-receipt',  [TenantHomeController::class, 'parseReceipt'])
            ->middleware('throttle:20,1')->name('home.parse-receipt');

        // Keeps the idle-timeout clock alive while the tenant is actually using the page
        Route::post('/session/heartbeat', fn () => response()->json(['ok' => true]))->name('session.heartbeat');

        Route::get('/notifications/feed', [TenantNotificationController::class, 'index'])
            ->name('notifications.feed');
        // Live sidebar state (badges + Services lock), refetched on Pusher events
        Route::get('/sidebar/state', fn () => response()->json(\App\Services\SidebarState::tenant(\Illuminate\Support\Facades\Auth::user())))
            ->name('sidebar.state');
        Route::post('/notifications/message-read', [TenantNotificationController::class, 'markMessageRead'])
            ->name('notifications.message-read');
        Route::post('/notifications/read',     [TenantNotificationController::class, 'markRead'])->name('notifications.read');
        Route::post('/notifications/read-all', [TenantNotificationController::class, 'markAllRead'])->name('notifications.read-all');

        Route::post('/reservations/parse-receipt', [TenantReservationController::class, 'parseReceipt'])->middleware('throttle:20,1')
            ->name('reservations.parse-receipt');

        // ---------- Reservations ----------
        Route::get('/reservations/data',                  [TenantReservationController::class, 'data'])->name('reservations.data');
        Route::get('/reservations',                       [TenantReservationController::class, 'index'])->name('reservations');
        Route::post('/reservations',                      [TenantReservationController::class, 'store'])->name('reservations.store');
        Route::post('/reservations/{reservation}/cancel', [TenantReservationController::class, 'cancel'])->name('reservations.cancel');

        // ---------- Messages ----------
        Route::get('/messages',                                 [TenantMessageController::class, 'index'])->name('messages');
        Route::post('/messages',                                [TenantMessageController::class, 'store'])->name('messages.store');
        Route::get('/messages/{conversation}',                  [TenantMessageController::class, 'show'])->name('messages.show');
        Route::post('/messages/{conversation}/reply',           [TenantMessageController::class, 'reply'])->name('messages.reply');
        Route::delete('/messages/conversation/{conversation}',  [TenantMessageController::class, 'destroyConversation'])->name('messages.conversation.delete');
        Route::delete('/messages/{message}',                    [TenantMessageController::class, 'destroyMessage'])->name('messages.delete');
        Route::post('/messages/{message}/react',                [TenantMessageController::class, 'react'])->name('messages.react');

        // ---------- Announcements / History ----------
        Route::get('/announcements/data', [TenantAnnouncementController::class, 'data'])->name('announcements.data');
        Route::get('/announcements',      [TenantAnnouncementController::class, 'index'])->name('announcements');
        Route::get('/history',            [TenantHistoryController::class, 'index'])->name('history');
        Route::get('/history/export',     [TenantHistoryController::class, 'export'])->name('history.export');
        Route::get('/history/export-pdf', [TenantHistoryController::class, 'exportPdf'])->name('history.export-pdf');

        // ---------- Settings ----------
        Route::get('/settings',         [TenantSettingsController::class, 'index'])->name('settings');
        Route::put('/settings/profile', [TenantSettingsController::class, 'updateProfile'])->name('settings.update');
        Route::put('/settings/preferences', [TenantSettingsController::class, 'updatePreferences'])->name('settings.preferences');

        // Verification Routes for OTP flow
        Route::post('/settings/request-verification', [TenantSettingsController::class, 'requestVerification'])->name('settings.request-verification');
        Route::post('/settings/confirm-verification', [TenantSettingsController::class, 'confirmVerification'])->name('settings.confirm-verification');

        // ---------- Services ----------
        Route::prefix('services')->name('services.')->middleware(\App\Http\Middleware\EnsureBalanceSettled::class)->group(function () {

            // Maintenance
            Route::get('/maintenance/data',                         [TenantMaintenanceController::class, 'data'])->name('maintenance.data');
            Route::get('/maintenance',                              [TenantMaintenanceController::class, 'index'])->name('maintenance');
            Route::post('/maintenance',                             [TenantMaintenanceController::class, 'store'])->name('maintenance.store');
            Route::post('/maintenance/{maintenanceRequest}/cancel', [TenantMaintenanceController::class, 'cancel'])->name('maintenance.cancel');

            // Room change
            Route::get('/room-change/data',                        [TenantRoomChangeController::class, 'data'])->name('room-change.data');
            Route::get('/room-change',                             [TenantRoomChangeController::class, 'index'])->name('room-change');
            Route::post('/room-change',                            [TenantRoomChangeController::class, 'store'])->name('room-change.store');
            Route::post('/room-change/{roomChangeRequest}/cancel', [TenantRoomChangeController::class, 'cancel'])->name('room-change.cancel');

            // Stay extension
            Route::get('/stay-extension/data',                           [TenantStayExtensionController::class, 'data'])->name('stay-extension.data');
            Route::get('/stay-extension',                                [TenantStayExtensionController::class, 'index'])->name('stay-extension');
            Route::post('/stay-extension',                               [TenantStayExtensionController::class, 'store'])->name('stay-extension.store');
            Route::post('/stay-extension/{stayExtensionRequest}/cancel', [TenantStayExtensionController::class, 'cancel'])->name('stay-extension.cancel');
        });
    });


// ============================================================
// ADMIN PORTAL
// ============================================================

Route::middleware(['auth', 'admin', 'prevent.back.cache'])->prefix('admin')->name('admin.')->group(function () {

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/data', [DashboardController::class, 'data'])->name('dashboard.data');

    // ---------- Notifications ----------
    Route::get('/notifications/feed',          [AdminNotificationController::class, 'index'])->name('notifications.feed');
    // Live sidebar badges (refetched on Pusher events)
    Route::get('/sidebar/state', fn () => response()->json(\App\Services\SidebarState::admin()))->name('sidebar.state');
    Route::post('/notifications/message-read', [AdminNotificationController::class, 'markMessageRead'])->name('notifications.message-read');
    Route::post('/notifications/read',         [AdminNotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('/notifications/read-all',     [AdminNotificationController::class, 'markAllRead'])->name('notifications.read-all');

    // ---------- Rooms ----------
    Route::get('/rooms',           [RoomController::class, 'index'])->name('rooms');
    Route::post('/rooms',          [RoomController::class, 'store'])->name('rooms.store');
    Route::get('/rooms/{room}',    [RoomController::class, 'show'])->name('rooms.show');
    Route::put('/rooms/{room}',    [RoomController::class, 'update'])->name('rooms.update');
    Route::delete('/rooms/{room}', [RoomController::class, 'destroy'])->name('rooms.destroy');

    // ---------- Tenants ----------
    Route::get('/tenants',          [TenantController::class, 'index'])->name('tenants');
    Route::put('/tenants/{tenant}', [TenantController::class, 'update'])->name('tenants.update');
    Route::delete('/tenants/{tenant}', [TenantController::class, 'destroy'])->name('tenants.destroy');

    // ---------- Billing ----------
    Route::get('/billing/data', [BillingController::class, 'data'])->name('billing.data');
    Route::get('/billing',      [BillingController::class, 'index'])->name('billing');
    Route::post('/billing',     [BillingController::class, 'store'])->name('billing.store');

    Route::get('/billing/{invoice:transaction_no}',                      [BillingController::class, 'show'])->name('billing.show');
    Route::put('/billing/{invoice:transaction_no}',                      [BillingController::class, 'update'])->name('billing.update');
    Route::delete('/billing/{invoice:transaction_no}',                   [BillingController::class, 'destroy'])->name('billing.destroy');
    Route::post('/billing/{invoice:transaction_no}/mark-paid',           [BillingController::class, 'markPaid'])->name('billing.mark-paid');
    Route::post('/billing/{invoice:transaction_no}/remind',              [BillingController::class, 'sendReminder'])->name('billing.remind');
    Route::post('/billing/{invoice:transaction_no}/verify-payment',      [BillingController::class, 'verifyPayment'])->name('billing.verify-payment');
    Route::post('/billing/{invoice:transaction_no}/reject-payment',      [BillingController::class, 'rejectPayment'])->name('billing.reject-payment');
    Route::post('/billing/{invoice:transaction_no}/send-overdue-notice', [BillingController::class, 'sendOverdueNotice'])->name('billing.send-overdue-notice');

    // ---------- Reservations ----------
    Route::get('/reservations/data',                   [ReservationController::class, 'data'])->name('reservations.data');
    Route::get('/reservations',                        [ReservationController::class, 'index'])->name('reservations');
    Route::post('/reservations',                       [ReservationController::class, 'store'])->name('reservations.store');
    Route::get('/reservations/{reservation}',          [ReservationController::class, 'show'])->name('reservations.show');
    Route::put('/reservations/{reservation}',          [ReservationController::class, 'update'])->name('reservations.update');
    Route::delete('/reservations/{reservation}',       [ReservationController::class, 'destroy'])->name('reservations.destroy');
    Route::post('/reservations/{reservation}/approve', [ReservationController::class, 'approve'])->name('reservations.approve');
    Route::post('/reservations/{reservation}/reject',  [ReservationController::class, 'reject'])->name('reservations.reject');

    // ---------- Announcements ----------
    Route::get('/announcements/data',                       [AnnouncementController::class, 'data'])->name('announcements.data');
    Route::get('/announcements',                            [AnnouncementController::class, 'index'])->name('announcements');
    Route::post('/announcements',                           [AnnouncementController::class, 'store'])->name('announcements.store');
    Route::get('/announcements/{announcement}',             [AnnouncementController::class, 'show'])->name('announcements.show');
    Route::put('/announcements/{announcement}',             [AnnouncementController::class, 'update'])->name('announcements.update');
    Route::delete('/announcements/{announcement}',          [AnnouncementController::class, 'destroy'])->name('announcements.destroy');
    Route::post('/announcements/{announcement}/toggle-pin', [AnnouncementController::class, 'togglePin'])->name('announcements.toggle-pin');

    // ---------- Messages ----------
    Route::get('/messages',                                [MessageController::class, 'index'])->name('messages');
    Route::post('/messages',                               [MessageController::class, 'store'])->name('messages.store');
    Route::get('/messages/{conversation}',                 [MessageController::class, 'show'])->name('messages.show');
    Route::post('/messages/{conversation}/reply',          [MessageController::class, 'reply'])->name('messages.reply');
    Route::delete('/messages/conversation/{conversation}', [MessageController::class, 'destroyConversation'])->name('messages.conversation.delete');
    Route::delete('/messages/{message}',                   [MessageController::class, 'destroyMessage'])->name('messages.delete');
    Route::post('/messages/{message}/react',               [MessageController::class, 'react'])->name('messages.react');

    // ---------- History / Reports ----------
    Route::get('/history',            [HistoryController::class, 'index'])->name('history');
    Route::get('/history/export',     [HistoryController::class, 'export'])->name('history.export');
    Route::get('/reports',            [ReportsController::class, 'index'])->name('reports');
    Route::get('/reports/export',     [ReportsController::class, 'export'])->name('reports.export');
    Route::get('/reports/export-pdf', [ReportsController::class, 'exportPdf'])->name('reports.export-pdf');

    // ---------- Audit Logs ----------
    Route::get('/audit-logs',        [AuditLogController::class, 'index'])->name('audit-logs');
    Route::get('/audit-logs/data',   [AuditLogController::class, 'data'])->name('audit-logs.data');
    Route::get('/audit-logs/export', [AuditLogController::class, 'export'])->name('audit-logs.export');

    // ---------- Settings ----------
    Route::get('/settings',         [SettingsController::class, 'index'])->name('settings');
    Route::put('/settings/profile', [SettingsController::class, 'updateProfile'])->name('settings.profile');
    Route::put('/settings/security',    [SettingsController::class, 'updateSecurity'])->name('settings.security');
    Route::put('/settings/preferences', [SettingsController::class, 'updatePreferences'])->name('settings.preferences');

    // Keeps the idle-timeout clock alive while the admin is actually using the page
    Route::post('/session/heartbeat', fn () => response()->json(['ok' => true]))->name('session.heartbeat');

    // Verification Routes for OTP flow
    Route::post('/settings/request-verification', [SettingsController::class, 'requestVerification'])->name('settings.request-verification');
    Route::post('/settings/confirm-verification', [SettingsController::class, 'confirmVerification'])->name('settings.confirm-verification');

    // ---------- Data Management ----------
    Route::post('/settings/backup', [SettingsController::class, 'backupDatabase'])->name('settings.backup');
    Route::get('/settings/backup-state', [SettingsController::class, 'backupState'])->name('settings.backup-state');
    Route::put('/settings/backup-settings', [SettingsController::class, 'updateBackupSettings'])->name('settings.backup-settings');

    // No ".sql" in the URL: hosts/WAFs commonly deny *.sql requests with a 403
    Route::get('/settings/backup/{name}/download', [SettingsController::class, 'downloadBackup'])
        ->where('name', '[A-Za-z0-9_\-]+')
        ->name('settings.download-backup');

    Route::get('/settings/export',   [SettingsController::class, 'exportData'])->name('settings.export');
    Route::post('/settings/archive', [SettingsController::class, 'archiveRecords'])->name('settings.archive');
    Route::post('/settings/archive/restore', [SettingsController::class, 'restoreArchived'])->name('settings.archive.restore');

    // ============================================================
    // SERVICES
    // ============================================================
    Route::prefix('services')->name('services.')->group(function () {

        Route::get('/', fn() => redirect()->route('admin.services.maintenance'))->name('index');

        // Maintenance
        Route::get('/maintenance/data',                    [MaintenanceController::class, 'data'])->name('maintenance.data');
        Route::get('/maintenance',                         [MaintenanceController::class, 'index'])->name('maintenance');
        Route::post('/maintenance',                        [MaintenanceController::class, 'store'])->name('maintenance.store');
        Route::get('/maintenance/{maintenanceRequest}',    [MaintenanceController::class, 'show'])->name('maintenance.show');
        Route::put('/maintenance/{maintenanceRequest}',    [MaintenanceController::class, 'update'])->name('maintenance.update');
        Route::delete('/maintenance/{maintenanceRequest}', [MaintenanceController::class, 'destroy'])->name('maintenance.destroy');

        // Room change
        Route::get('/room-change/data',                         [RoomChangeController::class, 'data'])->name('room-change.data');
        Route::get('/room-change',                              [RoomChangeController::class, 'index'])->name('room-change');
        Route::post('/room-change',                             [RoomChangeController::class, 'store'])->name('room-change.store');
        Route::get('/room-change/{roomChangeRequest}',          [RoomChangeController::class, 'show'])->name('room-change.show');
        Route::put('/room-change/{roomChangeRequest}',          [RoomChangeController::class, 'update'])->name('room-change.update');
        Route::delete('/room-change/{roomChangeRequest}',       [RoomChangeController::class, 'destroy'])->name('room-change.destroy');
        Route::post('/room-change/{roomChangeRequest}/approve', [RoomChangeController::class, 'approve'])->name('room-change.approve');
        Route::post('/room-change/{roomChangeRequest}/reject',  [RoomChangeController::class, 'reject'])->name('room-change.reject');

        // Stay extension
        Route::get('/stay-extension/data',                            [StayExtensionController::class, 'data'])->name('stay-extension.data');
        Route::get('/stay-extension',                                 [StayExtensionController::class, 'index'])->name('stay-extension');
        Route::post('/stay-extension',                                [StayExtensionController::class, 'store'])->name('stay-extension.store');
        Route::get('/stay-extension/{stayExtensionRequest}',          [StayExtensionController::class, 'show'])->name('stay-extension.show');
        Route::put('/stay-extension/{stayExtensionRequest}',          [StayExtensionController::class, 'update'])->name('stay-extension.update');
        Route::delete('/stay-extension/{stayExtensionRequest}',       [StayExtensionController::class, 'destroy'])->name('stay-extension.destroy');
        Route::post('/stay-extension/{stayExtensionRequest}/approve', [StayExtensionController::class, 'approve'])->name('stay-extension.approve');
        Route::post('/stay-extension/{stayExtensionRequest}/reject',  [StayExtensionController::class, 'reject'])->name('stay-extension.reject');
    });

    // ============================================================
    // VIRTUAL TOUR
    // ============================================================
    Route::prefix('virtual-tour')->name('virtual-tour.')->group(function () {

        Route::get('/',                       [VirtualTourController::class, 'index'])->name('index');
        Route::post('/',                      [VirtualTourController::class, 'store'])->name('store');
        Route::put('/{virtualTour}',          [VirtualTourController::class, 'update'])->name('update');
        Route::delete('/{virtualTour}',       [VirtualTourController::class, 'destroy'])->name('destroy');
        Route::patch('/{virtualTour}/status', [VirtualTourController::class, 'toggleStatus'])->name('status');

        Route::get('/{virtualTour}/builder', function (VirtualTour $virtualTour) {
            return view('admin.virtual-tour-builder', compact('virtualTour'));
        })->name('builder');

        Route::prefix('{virtualTour}/builder')->name('builder.')->group(function () {
            Route::get('/data',                [TourHotspotController::class, 'getTourData'])->name('data');
            Route::post('/hotspots',           [TourHotspotController::class, 'store'])->name('save-hotspot');
            Route::match(['POST', 'PUT'], '/hotspots/{hotspot}', [TourHotspotController::class, 'update'])->name('update-hotspot');
            Route::match(['POST', 'DELETE'], '/hotspots/{hotspot}', [TourHotspotController::class, 'destroy'])->name('delete-hotspot');
        });

        Route::prefix('{virtualTour}/scenes')->name('scenes.')->group(function () {
            Route::get('/',                       [TourSceneController::class, 'index'])->name('index');
            Route::post('/',                      [TourSceneController::class, 'store'])->name('store');
            Route::put('/{scene}',                [TourSceneController::class, 'update'])->name('update');
            Route::delete('/{scene}',             [TourSceneController::class, 'destroy'])->name('destroy');
            Route::patch('/{scene}/set-starting', [TourSceneController::class, 'setStarting'])->name('set-starting');
        });
    });
});