<?php

declare(strict_types=1);

namespace Magna\Dms\Entitlements;

use Magna\Dms\Models\Document;
use Magna\Dms\Models\DocumentVersion;

/**
 * What a workspace has stored. Files = live documents; storage = every version's
 * bytes still on disk (a trashed document keeps counting until purged).
 */
final class UsageReport
{
    /** @return array{files: int, storage_bytes: int} */
    public function forWorkspace(string $workspaceId): array
    {
        return [
            'files' => Document::acrossAllWorkspaces()->where('workspace_id', $workspaceId)->count(),
            'storage_bytes' => (int) DocumentVersion::acrossAllWorkspaces()->where('workspace_id', $workspaceId)->sum('file_size'),
        ];
    }
}
