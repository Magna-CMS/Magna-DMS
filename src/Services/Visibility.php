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

        if ($role->managesAll()) {
            return new VisibleNodes($workspaceId, true, [], []);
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

        return new VisibleNodes($workspaceId, false, $this->tree->withDescendants($workspaceId, $folders), $documents);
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
