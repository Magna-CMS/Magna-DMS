<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Illuminate\Support\Carbon;
use Magna\Dms\Models\Folder;

/**
 * Folders and documents whose `expires_at` falls from today to N days ahead,
 * soonest first, limited to what the person may see. Lapsed items are not
 * "expiring soon" and are left out.
 */
final class ExpiringItems
{
    public function __construct(private readonly Visibility $visibility) {}

    /**
     * @return list<array{type: string, id: string, name: string, folder_id: string|null, client_ref: string|null, expires_at: string, days_left: int}>
     */
    public function within(VisibleNodes $visible, int $days, int $limit): array
    {
        $today = Carbon::today();
        $until = $today->copy()->addDays($days);
        $rows = [];

        $folders = $this->visibility->folders($visible)
            ->whereNotNull('expires_at')
            ->whereDate('expires_at', '>=', $today->toDateString())
            ->whereDate('expires_at', '<=', $until->toDateString())
            ->orderBy('expires_at')
            ->limit($limit)
            ->get();

        foreach ($folders as $folder) {
            $rows[] = $this->row('folder', $folder->id, $folder->name, $folder->parent_id, $folder->client_ref, $folder->expires_at, $today);
        }

        $documents = $this->visibility->documents($visible)
            ->whereNotNull('expires_at')
            ->whereDate('expires_at', '>=', $today->toDateString())
            ->whereDate('expires_at', '<=', $until->toDateString())
            ->orderBy('expires_at')
            ->limit($limit)
            ->get();

        $clientRefs = Folder::acrossAllWorkspaces()->whereIn('id', $documents->pluck('folder_id')->all())->pluck('client_ref', 'id')->all();

        foreach ($documents as $document) {
            $ref = $clientRefs[$document->folder_id] ?? null;
            $rows[] = $this->row('document', $document->id, $document->title, $document->folder_id, is_string($ref) ? $ref : null, $document->expires_at, $today);
        }

        usort($rows, static fn (array $a, array $b): int => [$a['expires_at'], $a['name']] <=> [$b['expires_at'], $b['name']]);

        return array_slice($rows, 0, $limit);
    }

    /** @return array{type: string, id: string, name: string, folder_id: string|null, client_ref: string|null, expires_at: string, days_left: int} */
    private function row(string $type, string $id, string $name, ?string $folderId, ?string $clientRef, ?Carbon $expires, Carbon $today): array
    {
        $date = $expires ?? $today;

        return [
            'type' => $type,
            'id' => $id,
            'name' => $name,
            'folder_id' => $folderId,
            'client_ref' => $clientRef,
            'expires_at' => $date->toDateString(),
            'days_left' => (int) $today->diffInDays($date->copy()->startOfDay(), false),
        ];
    }
}
