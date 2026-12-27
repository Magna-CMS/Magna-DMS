<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Illuminate\Database\Eloquent\Builder;
use Magna\Dms\Models\Assignment;
use Magna\Dms\Models\Document;
use Magna\Dms\Models\Folder;
use Magna\Dms\Support\AssignableType;
use Magna\Dms\Support\ModelId;
use Magna\Dms\Tenancy\CurrentWorkspace;
use Magna\Users\User;

/**
 * What one person can see in a workspace, as ids that constrain a query.
 * Owner and admin see everything; a member sees the subtrees of the folders
 * granted to them (expired grants already dropped) plus single granted files.
 * Search, the summary and the reports use this so they cannot leak what the
 * tree itself would hide.
 */
final class Visibility
{
    public function __construct(
        private readonly CurrentWorkspace $workspaces,
        private readonly FolderTree $tree,
    ) {}

    public function for(User $user, string $workspaceId): VisibleNodes
    {
        $role = $this->workspaces->roleIn($user, $workspaceId);

        if ($role === null) {
            return new VisibleNodes($workspaceId, false, [], []);
        }

        $refs = $this->workspaces->allowedClientRefs($user, $workspaceId);

        if ($role->managesAll()) {
            return $refs === null ? new VisibleNodes($workspaceId, true, [], []) : $this->withoutOtherClients(new VisibleNodes($workspaceId, true, [], []), $refs);
        }

        $grants = Assignment::acrossAllWorkspaces()
            ->where('workspace_id', $workspaceId)
            ->where('user_id', ModelId::of($user))
            ->where(static fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->get();

        $folders = [];
        $documents = [];

        foreach ($grants as $grant) {
            if ($grant->assignable_type === AssignableType::Folder) {
                $folders[] = $grant->assignable_id;
            } else {
                $documents[] = $grant->assignable_id;
            }
        }

        $visible = new VisibleNodes($workspaceId, false, $this->tree->withDescendants($workspaceId, $folders), $documents);

        return $refs === null ? $visible : $this->withoutOtherClients($visible, $refs);
    }

    /**
     * Takes every client tree the person is not limited to out of what they see;
     * top-level folders without a client reference stay.
     *
     * @param  list<string>  $allowedRefs
     */
    private function withoutOtherClients(VisibleNodes $visible, array $allowedRefs): VisibleNodes
    {
        $roots = Folder::acrossAllWorkspaces()->where('workspace_id', $visible->workspaceId)->whereNull('parent_id');
        $forbiddenRoots = $this->ids((clone $roots)->whereNotNull('client_ref')->whereNotIn('client_ref', $allowedRefs));
        $forbidden = $this->tree->withDescendants($visible->workspaceId, $forbiddenRoots);

        if ($visible->all) {
            $open = $this->ids((clone $roots)->whereNotIn('id', $forbiddenRoots));

            return new VisibleNodes($visible->workspaceId, false, $this->tree->withDescendants($visible->workspaceId, $open), []);
        }

        $documents = $visible->documentIds === [] ? [] : $this->ids(Document::acrossAllWorkspaces()
            ->where('workspace_id', $visible->workspaceId)
            ->whereIn('id', $visible->documentIds)
            ->whereNotIn('folder_id', $forbidden));

        return new VisibleNodes($visible->workspaceId, false, array_values(array_diff($visible->folderIds, $forbidden)), $documents);
    }

    /**
     * @param  Builder<Folder>|Builder<Document>  $query
     * @return list<string>
     */
    private function ids(Builder $query): array
    {
        return array_values(array_filter($query->pluck('id')->all(), 'is_string'));
    }

    /**
     * Folders the person may open, as a query.
     *
     * @return Builder<Folder>
     */
    public function folders(VisibleNodes $visible): Builder
    {
        $query = Folder::acrossAllWorkspaces()->where('workspace_id', $visible->workspaceId);

        return $visible->all ? $query : $query->whereIn('id', $visible->folderIds);
    }

    /** @return Builder<Document> */
    public function documents(VisibleNodes $visible): Builder
    {
        $query = Document::acrossAllWorkspaces()->where('workspace_id', $visible->workspaceId);

        if ($visible->all) {
            return $query;
        }

        return $query->where(static fn (Builder $q) => $q
            ->whereIn('folder_id', $visible->folderIds)
            ->orWhereIn('id', $visible->documentIds));
    }
}
