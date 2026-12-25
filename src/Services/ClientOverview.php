<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Illuminate\Support\Carbon;
use Magna\Dms\Models\AccessLogEntry;
use Magna\Dms\Models\Document;
use Magna\Dms\Models\DocumentVersion;
use Magna\Dms\Models\Folder;

/**
 * One client at a glance, for the header of its page: how much lives under the
 * client folder, how long the relationship has run and what needs attention.
 * The caller has already been authorised on the client folder, and a grant on
 * it covers everything beneath, so the whole subtree is counted.
 *
 * @phpstan-type Overview array{
 *     client_ref: string|null,
 *     name: string,
 *     folder_id: string,
 *     since: string|null,
 *     folders: int,
 *     documents: int,
 *     storage_bytes: int,
 *     last_activity_at: string|null,
 *     expiring_soon: int
 * }
 */
final class ClientOverview
{
    public const EXPIRY_DAYS = 30;

    public function __construct(private readonly FolderTree $tree) {}

    /** @return Overview */
    public function for(Folder $client): array
    {
        $workspaceId = $client->workspace_id;
        $subtree = $this->tree->withDescendants($workspaceId, [$client->id]);

        $folders = Folder::acrossAllWorkspaces()->where('workspace_id', $workspaceId)->whereIn('id', $subtree);
        $documents = Document::acrossAllWorkspaces()->where('workspace_id', $workspaceId)->whereIn('folder_id', $subtree);
        $documentIds = (clone $documents)->select('id');

        $today = Carbon::today()->toDateString();
        $until = Carbon::today()->addDays(self::EXPIRY_DAYS)->toDateString();
        $soon = static fn ($query) => $query->whereNotNull('expires_at')->whereDate('expires_at', '>=', $today)->whereDate('expires_at', '<=', $until);

        $since = (clone $folders)->whereNotNull('starts_at')->min('starts_at');
        $last = AccessLogEntry::acrossAllWorkspaces()
            ->where('workspace_id', $workspaceId)
            ->whereIn('document_id', $documentIds)
            ->max('created_at');

        return [
            'client_ref' => $client->client_ref,
            'name' => $client->client_name ?? $client->name,
            'folder_id' => $client->id,
            'since' => is_string($since) ? Carbon::parse($since)->toDateString() : null,
            'folders' => count($subtree) - 1,
            'documents' => (clone $documents)->count(),
            'storage_bytes' => (int) DocumentVersion::acrossAllWorkspaces()->where('workspace_id', $workspaceId)->whereIn('document_id', $documentIds)->sum('file_size'),
            'last_activity_at' => is_string($last) ? Carbon::parse($last)->toIso8601String() : null,
            'expiring_soon' => $soon(clone $folders)->count() + $soon(clone $documents)->count(),
        ];
    }
}
