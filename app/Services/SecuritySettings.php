<?php
// app/Services/SecuritySettings.php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\File;

/**
 * System-wide security options (Admin → Settings → Security Options).
 *
 * The session timeout set here applies to EVERY signed-in account, admins
 * and tenants alike. Stored as JSON in storage/app/settings (like the backup
 * settings), so no migration is needed.
 */
class SecuritySettings
{
    public const DEFAULT_TIMEOUT = 120;

    private static ?array $cache = null;

    private static function path(): string
    {
        return storage_path('app/settings/security.json');
    }

    private static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $data = [];
        try {
            if (File::exists(self::path())) {
                $data = json_decode((string) File::get(self::path()), true) ?: [];
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return self::$cache = $data;
    }

    /** Idle minutes before any admin or tenant session is logged out. */
    public static function sessionTimeout(): int
    {
        $minutes = (int) (self::all()['session_timeout'] ?? 0);

        // Never saved yet: carry over what an admin picked before this was
        // system-wide (it used to be stored per admin account)
        if (! $minutes) {
            try {
                $minutes = (int) User::query()
                    ->where('role', 'admin')
                    ->whereNotNull('session_timeout')
                    ->orderByDesc('updated_at')
                    ->value('session_timeout');
            } catch (\Throwable $e) {
                $minutes = 0;
            }
        }

        return in_array($minutes, User::SESSION_TIMEOUTS, true) ? $minutes : self::DEFAULT_TIMEOUT;
    }

    public static function setSessionTimeout(int $minutes): int
    {
        $data = array_merge(self::all(), ['session_timeout' => $minutes]);

        File::ensureDirectoryExists(dirname(self::path()));
        File::put(self::path(), json_encode($data, JSON_PRETTY_PRINT));
        self::$cache = $data;

        return $minutes;
    }
}
