<?php
// config/services.php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key'    => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel'              => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // ────────────────────────────────────────────────────────────
    // Google OAuth (Laravel Socialite)
    // ────────────────────────────────────────────────────────────
    'google' => [
        'client_id'     => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect'      => env('GOOGLE_REDIRECT_URI'),
    ],

    // ────────────────────────────────────────────────────────────
    // IPROG SMS Service
    // ────────────────────────────────────────────────────────────
    'iprog_sms' => [
        'token' => env('IPROG_SMS_API_TOKEN'),
    ],

    // ────────────────────────────────────────────────────────────
    // Remaining-balance SMS reminders (see BalanceReminderService)
    // ────────────────────────────────────────────────────────────
    // One-time production upgrade route (/admin/one-time-upgrade). Remove after use.
    'upgrade_token' => env('UPGRADE_TOKEN'),

    'balance_reminders' => [
        // Hours before time-in that the reminder goes out
        'hours_before' => (int) env('BALANCE_REMINDER_HOURS_BEFORE', 3),
        // Minimum time to pay after approval — a booking approved at/after its
        // check-in time gets this long instead of being cancelled instantly
        'grace_hours_after_approval' => (int) env('BALANCE_GRACE_HOURS_AFTER_APPROVAL', 3),
        // Minutes after a payment-policy cancellation that the tenant is notified
        'cancel_sms_delay_mins' => (int) env('BALANCE_CANCEL_SMS_DELAY_MINUTES', 5),
        // Used when a reservation has no check_in_time (24h HH:MM)
        'default_check_in_time' => env('DEFAULT_CHECK_IN_TIME', '14:00'),
        // Used when a reservation has no check_out_time (24h HH:MM)
        'default_check_out_time' => env('DEFAULT_CHECK_OUT_TIME', '12:00'),
    ],

    'id_verification' => [
        // ID photos are deleted once the scanner verifies an ID (RA 10173 data
        // minimisation); set true to keep them for admins anyway
        'keep_verified_photos' => (bool) env('ID_VERIFICATION_KEEP_PHOTOS', false),
    ],

];
