<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\Invoice;
use App\Models\MaintenanceRequest;
use App\Models\Reservation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Settings → Archive Records.
 *
 * Archiving only stamps `archived_at` on old, finished records. Nothing is
 * deleted, moved or changed: the record keeps its status, still counts in
 * revenue / reports / History, and can be restored at any time (which just
 * clears `archived_at`). Archived records only drop out of the admin
 * working lists (Billing, Services → Maintenance, Announcements).
 */
final class RecordArchive
{
    public const TYPES = ['maintenance', 'reservations', 'billing', 'announcements'];

    /** Checkbox titles, in the order the Settings page lists them. */
    public const TITLES = [
        'maintenance'   => 'Resolved Maintenance Requests (>6 months)',
        'reservations'  => 'Finished Reservations (>1 year)',
        'billing'       => 'Paid Billing Records (>2 years)',
        'announcements' => 'Unpublished Announcements (>90 days)',
    ];

    /** Model class per type. */
    private static function model(string $type): string
    {
        return match ($type) {
            'maintenance'   => MaintenanceRequest::class,
            'reservations'  => Reservation::class,
            'billing'       => Invoice::class,
            'announcements' => Announcement::class,
        };
    }

    /** Not-yet-archived records that are old and finished enough to archive. */
    public static function eligible(string $type): Builder
    {
        return match ($type) {
            // Completed or cancelled, untouched for 6 months
            'maintenance' => MaintenanceRequest::query()->notArchived()
                ->whereIn('status', ['Completed', 'Cancelled'])
                ->where('updated_at', '<', now()->subMonths(6)),

            // Stays that ENDED over a year ago (an approved booking with a
            // check-out date more than a year back; open-ended stays never
            // qualify), plus bookings that never became a stay.
            'reservations' => Reservation::query()->notArchived()
                ->where(function ($q) {
                    $q->where(function ($q) {
                        $q->where('status', 'Approved')
                          ->whereNotNull('check_out')
                          ->whereDate('check_out', '<', now()->subYear()->toDateString());
                    })->orWhere(function ($q) {
                        $q->whereIn('status', ['Rejected', 'Cancelled', 'Expired'])
                          ->where('updated_at', '<', now()->subYear());
                    });
                }),

            // Fully paid, untouched for 2 years
            'billing' => Invoice::query()->notArchived()
                ->where('status', 'Paid')
                ->where('updated_at', '<', now()->subYears(2)),

            // Unpublished (draft / taken down) for 90+ days
            'announcements' => Announcement::query()->notArchived()
                ->where('is_published', false)
                ->where('updated_at', '<', now()->subDays(90)),
        };
    }

    /** @return array<string,int> */
    public static function candidateCounts(): array
    {
        return collect(self::TYPES)->mapWithKeys(fn ($t) => [$t => self::eligible($t)->count()])->all();
    }

    /** @return array<string,int> */
    public static function archivedCounts(): array
    {
        return collect(self::TYPES)->mapWithKeys(fn ($t) => [$t => self::model($t)::query()->onlyArchived()->count()])->all();
    }

    /** Archive every eligible record of $type. Returns how many. */
    public static function archive(string $type): int
    {
        return self::eligible($type)->update(['archived_at' => now()]);
    }

    /** Restore one archived record ($id) or all of $type ($id null). */
    public static function restore(string $type, ?int $id = null): int
    {
        return self::model($type)::query()->onlyArchived()
            ->when($id, fn ($q) => $q->whereKey($id))
            ->update(['archived_at' => null]);
    }

    /**
     * The most recently archived records, for the "Archived records" list.
     *
     * @return Collection<int, array{type:string,id:int,label:string,detail:string,archived:string}>
     */
    public static function recent(int $limit = 50): Collection
    {
        $rows = collect();

        foreach (MaintenanceRequest::onlyArchived()->latest('archived_at')->limit($limit)->get() as $m) {
            $rows->push(self::row('maintenance', $m, 'Maintenance · ' . ($m->title ?? $m->category ?? '#' . $m->id), $m->status));
        }
        foreach (Reservation::onlyArchived()->latest('archived_at')->limit($limit)->get() as $r) {
            $rows->push(self::row('reservations', $r, 'Reservation ' . $r->reference_no . ' · ' . $r->tenant_name, $r->status));
        }
        foreach (Invoice::onlyArchived()->latest('archived_at')->limit($limit)->get() as $i) {
            $rows->push(self::row('billing', $i, 'Invoice ' . $i->transaction_no . ' · ' . $i->tenant_name,
                $i->status . ' · ₱' . number_format((float) $i->total_amount, 2)));
        }
        foreach (Announcement::onlyArchived()->latest('archived_at')->limit($limit)->get() as $a) {
            $rows->push(self::row('announcements', $a, 'Announcement · ' . $a->title, 'Unpublished'));
        }

        return $rows->sortByDesc('sort')->take($limit)->values();
    }

    private static function row(string $type, $model, string $label, ?string $detail): array
    {
        return [
            'type'     => $type,
            'id'       => $model->id,
            'label'    => trim($label, ' ·'),
            'detail'   => (string) $detail,
            'archived' => $model->archived_at?->format('M j, Y · g:i A') ?? '',
            'sort'     => $model->archived_at?->timestamp ?? 0,
        ];
    }
}
