<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/**
 * Database snapshots (mysqldump) for Settings → Data Management.
 *
 * Files live in storage/app/backups (private, download via the admin route).
 * Next to them:
 *   settings.json  automatic backup on/off, frequency, retention
 *   history.json   one entry per attempt (manual or auto, success or failed)
 *
 * Automatic backups run from the scheduler (bootstrap/app.php), so keep
 * `php artisan schedule:work` running.
 */
class DatabaseBackup
{
    /** Frequency key => [label, cron expression] (server time, see APP_TIMEZONE) */
    public const FREQUENCIES = [
        'hourly'       => ['Every hour',                 '0 * * * *'],
        'every_6h'     => ['Every 6 hours',              '0 */6 * * *'],
        'every_12h'    => ['Every 12 hours (12 AM & 12 PM)', '0 0,12 * * *'],
        'daily_0000'   => ['Daily (12:00 AM)',           '0 0 * * *'],
        'daily_0200'   => ['Daily (2:00 AM)',            '0 2 * * *'],
        'daily_0400'   => ['Daily (4:00 AM)',            '0 4 * * *'],
        'weekly_sun'   => ['Weekly (Sunday, 2:00 AM)',   '0 2 * * 0'],
        'monthly_1st'  => ['Monthly (1st day, 2:00 AM)', '0 2 1 * *'],
    ];

    /** Days to keep backups; 0 = keep all */
    public const RETENTIONS = [
        7   => '7 days',
        14  => '14 days',
        30  => '30 days',
        60  => '60 days',
        90  => '90 days',
        365 => '1 year',
        0   => 'Keep all backups',
    ];

    private const DEFAULTS = [
        'auto_enabled'   => false,
        'frequency'      => 'daily_0200',
        'retention_days' => 30,
    ];

    public static function dir(): string
    {
        return storage_path('app/backups');
    }

    // ───────────────────────── Settings ─────────────────────────

    public static function settings(): array
    {
        $saved = self::readJson('settings.json');
        $s = array_merge(self::DEFAULTS, is_array($saved) ? $saved : []);

        if (! isset(self::FREQUENCIES[$s['frequency']])) $s['frequency'] = self::DEFAULTS['frequency'];
        if (! array_key_exists((int) $s['retention_days'], self::RETENTIONS)) $s['retention_days'] = self::DEFAULTS['retention_days'];
        $s['auto_enabled']   = (bool) $s['auto_enabled'];
        $s['retention_days'] = (int) $s['retention_days'];

        return $s;
    }

    public static function saveSettings(array $settings): array
    {
        $s = array_merge(self::settings(), array_intersect_key($settings, self::DEFAULTS));
        self::writeJson('settings.json', $s);
        \App\Events\BackupsUpdated::send();

        return self::settings();
    }

    /** Cron expression for the scheduler, or null when automatic backups are off. */
    public static function cron(): ?string
    {
        $s = self::settings();

        return $s['auto_enabled'] ? self::FREQUENCIES[$s['frequency']][1] : null;
    }

    // ───────────────────────── Backups ─────────────────────────

    /**
     * Take a snapshot now.
     *
     * @param  'manual'|'auto'  $type
     * @return array the history entry (status 'success' or 'failed', plus 'error')
     */
    public static function run(string $type = 'manual'): array
    {
        File::ensureDirectoryExists(self::dir(), 0755);

        $at       = now();
        $filename = 'backup_' . $at->format('Ymd_His') . '.sql';
        $fullPath = self::dir() . DIRECTORY_SEPARATOR . $filename;
        $error    = null;

        $binary = self::mysqldump();
        if (! $binary) {
            $error = 'mysqldump was not found. Set MYSQLDUMP_PATH in .env.';
        } else {
            $db = config('database.connections.' . config('database.default'));
            // mysqldump writes its own errors here. Process output stays
            // disabled: on Windows reading it needs temp files in the system
            // temp folder, which web requests often cannot write to.
            $errorLog = self::dir() . DIRECTORY_SEPARATOR . 'last-error.log';
            File::delete($errorLog);

            $process = new Process([
                $binary,
                '--host=' . ($db['host'] ?? '127.0.0.1'),
                '--port=' . ($db['port'] ?? 3306),
                '--user=' . ($db['username'] ?? 'root'),
                '--single-transaction',
                '--quick',
                '--routines',
                '--triggers',
                '--default-character-set=utf8mb4',
                '--result-file=' . $fullPath,
                '--log-error=' . $errorLog,
                $db['database'],
            ], null, self::processEnv((string) ($db['password'] ?? '')), null, 600);
            $process->disableOutput();

            try {
                $process->run();
                if (! $process->isSuccessful()) {
                    $logged = File::exists($errorLog) ? trim(File::get($errorLog)) : '';
                    $error = $logged ?: 'mysqldump exited with code ' . $process->getExitCode();
                } elseif (! File::exists($fullPath) || File::size($fullPath) < 100) {
                    $error = 'The backup file is empty.';
                }
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
        }

        if ($error && File::exists($fullPath)) {
            File::delete($fullPath);
        }

        $entry = [
            'name'       => $filename,
            'type'       => $type,
            'status'     => $error ? 'failed' : 'success',
            'size'       => $error ? 0 : File::size($fullPath),
            'created_at' => $at->toIso8601String(),
            'error'      => $error ? mb_substr($error, 0, 500) : null,
        ];

        $history = self::readJson('history.json') ?: [];
        array_unshift($history, $entry);
        self::writeJson('history.json', array_slice($history, 0, 500));

        if (! $error) {
            self::prune();
        }

        // Live: Settings → Data Management refreshes its backup list
        \App\Events\BackupsUpdated::send();

        return $entry;
    }

    /** Delete backups older than the retention period (never the newest good one). */
    public static function prune(): int
    {
        $days = self::settings()['retention_days'];
        if ($days <= 0) return 0;

        $cutoff  = now()->subDays($days);
        $history = self::readJson('history.json') ?: [];
        $newestOk = collect($history)->firstWhere('status', 'success')['name'] ?? null;

        $removed = 0;
        $history = array_values(array_filter($history, function ($e) use ($cutoff, $newestOk, &$removed) {
            if (Carbon::parse($e['created_at'])->gte($cutoff) || $e['name'] === $newestOk) {
                return true;
            }
            $path = self::dir() . DIRECTORY_SEPARATOR . basename($e['name']);
            if (File::exists($path)) File::delete($path);
            $removed++;
            return false;
        }));

        self::writeJson('history.json', $history);

        return $removed;
    }

    /** Backups for the table, newest first. */
    public static function list(): array
    {
        $history = self::readJson('history.json') ?: [];
        $known = array_column($history, 'name');

        // .sql files that predate the history log count as manual backups
        if (File::isDirectory(self::dir())) {
            foreach (File::files(self::dir()) as $file) {
                if ($file->getExtension() !== 'sql' || in_array($file->getFilename(), $known, true)) continue;
                $history[] = [
                    'name'       => $file->getFilename(),
                    'type'       => 'manual',
                    'status'     => $file->getSize() < 100 ? 'failed' : 'success',
                    'size'       => $file->getSize(),
                    'created_at' => Carbon::createFromTimestamp($file->getMTime())->toIso8601String(),
                    'error'      => null,
                ];
            }
        }

        return collect($history)
            ->map(function ($e) {
                $at = Carbon::parse($e['created_at'])->timezone(config('app.timezone'));
                $exists = $e['status'] === 'success'
                    && File::exists(self::dir() . DIRECTORY_SEPARATOR . basename($e['name']));

                return $e + [
                    'date'         => $at->format('M j, Y'),
                    'time'         => $at->format('g:i A'),
                    'size_label'   => $e['size'] ? self::mb($e['size']) : '—',
                    'downloadable' => $exists,
                    'timestamp'    => $at->timestamp,
                ];
            })
            ->sortByDesc('timestamp')
            ->values()
            ->all();
    }

    public static function summary(array $list): array
    {
        $ok = array_values(array_filter($list, fn ($b) => $b['downloadable']));
        $last = $ok[0] ?? null;

        return [
            'last'        => $last ? $last['date'] . ' ' . $last['time'] : null,
            'count'       => count($ok),
            'total_label' => self::mb(array_sum(array_column($ok, 'size'))),
        ];
    }

    public static function mb(int $bytes): string
    {
        return number_format($bytes / 1048576, 1) . ' MB';
    }

    /**
     * Environment for mysqldump.
     *
     * On Windows a program cannot open a TCP socket without SystemRoot
     * (Winsock error 10106 "Can't create TCP/IP socket"). Web requests under
     * `php artisan serve` (and some IIS / Apache setups) run with a trimmed
     * environment that lacks it, so pass the Windows system variables
     * explicitly. The password goes via MYSQL_PWD, never on the command line.
     */
    private static function processEnv(string $password): array
    {
        $env = ['MYSQL_PWD' => $password];

        if (DIRECTORY_SEPARATOR === '\\') {
            $systemRoot = getenv('SystemRoot') ?: getenv('SYSTEMROOT') ?: getenv('windir')
                ?: ($_SERVER['SystemRoot'] ?? $_SERVER['SYSTEMROOT'] ?? 'C:\\Windows');

            $env += [
                'SystemRoot'  => $systemRoot,
                'SYSTEMROOT'  => $systemRoot,
                'windir'      => $systemRoot,
                'SystemDrive' => getenv('SystemDrive') ?: substr($systemRoot, 0, 2),
                'TEMP'        => getenv('TEMP') ?: sys_get_temp_dir(),
                'TMP'         => getenv('TMP') ?: sys_get_temp_dir(),
                'PATH'        => getenv('PATH') ?: ($systemRoot . '\\System32;' . $systemRoot),
            ];
        }

        return $env;
    }

    /** mysqldump binary: MYSQLDUMP_PATH, then PATH, then common Windows installs. */
    public static function mysqldump(): ?string
    {
        $configured = config('services.backup.mysqldump_path');
        if ($configured && is_file($configured)) return $configured;

        $exe = DIRECTORY_SEPARATOR === '\\' ? 'mysqldump.exe' : 'mysqldump';
        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $dir) {
            if ($dir !== '' && is_file($candidate = rtrim($dir, '\\/') . DIRECTORY_SEPARATOR . $exe)) {
                return $candidate;
            }
        }

        $guesses = array_merge(
            ['C:\\xampp\\mysql\\bin\\mysqldump.exe'],
            glob('C:\\laragon\\bin\\mysql\\*\\bin\\mysqldump.exe') ?: [],
            glob('C:\\wamp64\\bin\\mysql\\*\\bin\\mysqldump.exe') ?: [],
            glob('C:\\Program Files\\MySQL\\*\\bin\\mysqldump.exe') ?: [],
            ['/usr/bin/mysqldump', '/usr/local/bin/mysqldump', '/opt/homebrew/bin/mysqldump'],
        );
        foreach ($guesses as $g) {
            if (is_file($g)) return $g;
        }

        return null;
    }

    // ───────────────────────── JSON helpers ─────────────────────────

    private static function readJson(string $file): mixed
    {
        $path = self::dir() . DIRECTORY_SEPARATOR . $file;
        if (! File::exists($path)) return null;

        return json_decode(File::get($path), true);
    }

    private static function writeJson(string $file, mixed $data): void
    {
        File::ensureDirectoryExists(self::dir(), 0755);
        File::put(self::dir() . DIRECTORY_SEPARATOR . $file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), true);
    }
}
