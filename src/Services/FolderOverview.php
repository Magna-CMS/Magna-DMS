<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Illuminate\Database\Eloquent\Builder;
use Magna\Dms\Models\AccessLogEntry;
use Magna\Dms\Models\Assignment;
use Magna\Dms\Models\Comment;
use Magna\Dms\Models\Document;
use Magna\Dms\Models\Folder;
use Magna\Dms\Support\AssignableType;

/**
 * The extras beside a folder's own fields on a project page: who has access
 * (granted here or inherited from above), how much lives under it and how many
 * comments its documents carry.
 */
final class FolderOverview
{
    private const ACTIVITY_LIMIT = 10;

    public function __construct(
        private readonly DocumentAccess $access,
        private readonly FolderTree $tree,
        private readonly UserNames $names,
    ) {}

    /**
     * @return array{
     *     people: list<array{user_id: string, name: string|null, role: string, expires_at: string|null, expired: bool, inherited: bool}>,
     *     documents: int,
     *     documents_direct: int,
     *     folders: int,
     *     comments: int,
     *     recent_activity: list<array{action: string, document_id: string|null, document_title: string|null, user_id: string|null, user_name: string|null, at: string|null}>
     * }
     */
    public function for(Folder $folder): array
    {
        $chain = $this->access->folderChain($folder);
        $subtree = $this->tree->withDescendants($folder->workspace_id, [$folder->id]);

        $documentIds = Document::acrossAllWorkspaces()->where('workspace_id', $folder->workspace_id)->whereIn('folder_id', $subtree)->select('id');

        return [
            'people' => $this->people($folder, $chain),
            'documents' => Document::acrossAllWorkspaces()->where('workspace_id', $folder->workspace_id)->whereIn('folder_id', $subtree)->count(),
            'documents_direct' => Document::acrossAllWorkspaces()->where('workspace_id', $folder->workspace_id)->where('folder_id', $folder->id)->count(),
            'folders' => count($subtree) - 1,
            'comments' => Comment::acrossAllWorkspaces()
                ->where('workspace_id', $folder->workspace_id)
                ->where(static fn ($q) => $q->whereIn('document_id', $documentIds)->orWhereIn('folder_id', $subtree))
                ->count(),
            'recent_activity' => $this->activity($folder->workspace_id, $documentIds),
        ];
    }

    /**
     * The last changes to documents under the folder; plain views are not news.
     *
     * @param  Builder<Document>  $documentIds
     * @return list<array{action: string, document_id: string|null, document_title: string|null, user_id: string|null, user_name: string|null, at: string|null}>
     */
    private function activity(string $workspaceId, $documentIds): array
    {
        $entries = AccessLogEntry::acrossAllWorkspaces()
            ->where('workspace_id', $workspaceId)
            ->where('action', '!=', AccessLogger::VIEW)
            ->whereIn('document_id', $documentIds)
            ->orderByDesc('created_at')
            ->limit(self::ACTIVITY_LIMIT)
            ->get();

        $titles = Document::acrossAllWorkspaces()->withTrashed()->whereIn('id', $entries->pluck('document_id')->filter()->all())->pluck('title', 'id')->all();
        $people = $this->names->for($entries->pluck('user_id')->all());

        return array_values($entries->map(static fn (AccessLogEntry $e): array => [
            'action' => $e->action,
            'document_id' => $e->document_id,
            'document_title' => is_string($title = $titles[$e->document_id] ?? null) ? $title : null,
            'user_id' => $e->user_id,
            'user_name' => $e->user_id === null ? null : ($people[$e->user_id] ?? null),
            'at' => $e->created_at?->toIso8601String(),
        ])->all());
    }

    /**
     * @param  list<string>  $chain  the folder and its ancestors
     * @return list<array{user_id: string, name: string|null, role: string, expires_at: string|null, expired: bool, inherited: bool}>
     */
    private function people(Folder $folder, array $chain): array
    {
        $grants = Assignment::acrossAllWorkspaces()
            ->where('workspace_id', $folder->workspace_id)
            ->where('assignable_type', AssignableType::Folder->value)
            ->whereIn('assignable_id', $chain)
            ->orderBy('created_at')
            ->get();

        $people = $this->names->for($grants->pluck('user_id')->all());
        $best = [];

        // One row per person: the grant on the nearest folder wins, as it does for access.
        foreach ($grants as $grant) {
            $rank = array_search($grant->assignable_id, $chain, true);
            $held = $best[$grant->user_id] ?? null;

            if ($held === null || $rank < $held['rank']) {
                $best[$grant->user_id] = ['rank' => (int) $rank, 'grant' => $grant];
            }
        }

        $rows = [];

        foreach ($best as $userId => $entry) {
            $grant = $entry['grant'];
            $rows[] = [
                'user_id' => (string) $userId,
                'name' => $people[$userId] ?? null,
                'role' => match ($grant->permission->value) {
                    'edit' => 'editor',
                    'manage' => 'manager',
                    default => 'viewer',
                },
                'expires_at' => $grant->expires_at?->toIso8601String(),
                'expired' => $grant->expires_at !== null && $grant->expires_at->isPast(),
                'inherited' => $grant->assignable_id !== $folder->id,
            ];
        }

        return $rows;
    }
}
