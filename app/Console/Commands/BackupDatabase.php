<?php

namespace App\Console\Commands;

use App\Services\AuditLogger;
use App\Services\DatabaseBackup;
use Illuminate\Console\Command;

class BackupDatabase extends Command
{
    protected $signature = 'backup:database
        {--auto : Mark as an automatic (scheduled) backup}
        {--if-due : Only back up when an automatic backup is due (used by the scheduler every minute)}';

    protected $description = 'Take a database snapshot (mysqldump) into storage/app/backups';

    public function handle(): int
    {
        if ($this->option('if-due') && ! DatabaseBackup::autoDue()) {
            return self::SUCCESS; // nothing due this minute
        }

        $type  = $this->option('auto') ? 'auto' : 'manual';
        $entry = DatabaseBackup::run($type);

        AuditLogger::log([
            'action'      => 'CREATE',
            'module'      => 'SYSTEM',
            'description' => ($type === 'auto' ? 'Automatic' : 'Manual') . ' database backup '
                . ($entry['status'] === 'success' ? 'created: ' : 'failed: ') . $entry['name'],
            'status'      => $entry['status'] === 'success' ? 'success' : 'error',
        ]);

        if ($entry['status'] !== 'success') {
            $this->error('Backup failed: ' . $entry['error']);
            return self::FAILURE;
        }

        $this->info('Backup created: ' . $entry['name'] . ' (' . DatabaseBackup::mb($entry['size']) . ')');
        return self::SUCCESS;
    }
}
