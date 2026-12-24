<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Magna\Dms\Models\Folder;

/** Walks the folder tree downwards: one query per level, never per node. */
final class FolderTree
{
    private const MAX_DEPTH = 50;

    /**
     * The folders and everything below them, the starting ids included.
     *
     * @param  list<string>  $folderIds
     * @return list<string>
     */
    public function withDescendants(string $workspaceId, array $folderIds): array
    {
        $all = array_fill_keys($folderIds, true);
        $level = $folderIds;

        for ($depth = 0; $depth < self::MAX_DEPTH && $level !== []; $depth++) {
            $next = [];

            foreach (array_chunk($level, 500) as $chunk) {
                $ids = Folder::acrossAllWorkspaces()
                    ->where('workspace_id', $workspaceId)
                    ->whereIn('parent_id', $chunk)
                    ->pluck('id')
                    ->all();

                foreach ($ids as $id) {
                    if (is_string($id) && ! isset($all[$id])) {
                        $all[$id] = true;
                        $next[] = $id;
                    }
                }
            }

            $level = $next;
        }

        return array_map('strval', array_keys($all));
    }
}
