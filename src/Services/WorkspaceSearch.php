<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Illuminate\Database\Eloquent\Collection;
use Magna\Dms\Models\Document;
use Magna\Dms\Models\Folder;

/**
 * Name and description search across a workspace's folders and documents.
 * It queries through {@see Visibility}, so a member's results can never include
 * something outside the subtrees granted to them.
 */
final class WorkspaceSearch
{
    public const MIN_LENGTH = 2;

    public function __construct(private readonly Visibility $visibility) {}

    /** @return array{folders: Collection<int, Folder>, documents: Collection<int, Document>} */
    public function run(VisibleNodes $visible, string $term, ?string $clientRef = null, int $limit = 25): array
    {
        if (mb_strlen($term) < self::MIN_LENGTH) {
            return ['folders' => new Collection, 'documents' => new Collection];
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        $folders = $this->visibility->folders($visible)
            ->where(static fn ($q) => $q->where('name', 'like', $like)->orWhere('description', 'like', $like)->orWhere('client_name', 'like', $like))
            ->when($clientRef !== null, static fn ($q) => $q->where('client_ref', $clientRef))
            ->orderBy('name')
            ->limit($limit)
            ->get();

        $documents = $this->visibility->documents($visible)
            ->where(static fn ($q) => $q->where('title', 'like', $like)->orWhere('description', 'like', $like))
            ->when($clientRef !== null, fn ($q) => $q->whereIn('folder_id', Folder::acrossAllWorkspaces()->where('workspace_id', $visible->workspaceId)->where('client_ref', $clientRef)->select('id')))
            ->orderBy('title')
            ->limit($limit)
            ->get();

        return ['folders' => $folders, 'documents' => $documents];
    }
}
