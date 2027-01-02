<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Magna\Dms\Models\Assignment;
use Magna\Dms\Models\Comment;
use Magna\Dms\Models\Document;
use Magna\Dms\Models\Folder;
use Magna\Dms\Support\AssignableType;
use Magna\Users\User;

/**
 * The extras beside a folder's own fields on a project page: who has access
 * (granted here or inherited from above), how much lives under it and how many
 * comments its documents carry. Counts and activity leave out whatever the
 * viewer's client limit hides under the folder.
 */
final class FolderOverview
{
    public function __construct(
        private readonly DocumentAccess $access,
        private readonly FolderTree $tree,
        private readonly UserNames $names,
        private readonly RecentActivity $recent,
        private readonly Visibility $visibility,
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
    public function for(Folder $folder, User $viewer): array
    {
        $chain = $this->access->folderChain($folder);
        $subtree = array_values(array_diff(
            $this->tree->withDescendants($folder->workspace_id, [$folder->id]),
            $this->visibility->hiddenFolderIds($viewer, $folder->workspace_id),
        ));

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
            'recent_activity' => $this->recent->for($folder->workspace_id, $documentIds),
        ];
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
