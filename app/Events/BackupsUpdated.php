<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * "Database backups changed" (manual / automatic backup finished or failed,
 * settings saved, old backups pruned). Admin → Settings → Data Management
 * re-fetches its Backup Database card. Only a signal, no data.
 */
class BackupsUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function broadcastOn(): array
    {
        return [new PrivateChannel('admin.backups')];
    }

    public function broadcastAs(): string
    {
        return 'backups.updated';
    }

    public function broadcastWith(): array
    {
        return ['at' => now()->toIso8601String()];
    }

    /** Broadcasting must never break a backup. */
    public static function send(): void
    {
        try {
            event(new self());
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
