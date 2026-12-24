<?php

declare(strict_types=1);

namespace Magna\Dms\Entitlements;

use Magna\Dms\Contracts\Entitlements;
use Magna\Dms\Contracts\WorkspaceLinker;

/**
 * "What can this workspace's plan do", in one array — the single shape a host
 * reads (in process, or from `GET /api/v1/dms/workspaces/{id}/entitlements`).
 * It only composes the {@see Entitlements} contract and {@see UsageReport}, so
 * a host that binds its own Entitlements gets the same shape for free.
 *
 * @phpstan-type Snapshot array{
 *     workspace_id: string,
 *     enabled: bool,
 *     features: array{documents: bool, comments: bool, sync: bool, shared_workspaces: bool, folder_grants: bool},
 *     limits: array{files: int|null, storage_mb: int|null, storage_bytes: int|null},
 *     usage: array{files: int, storage_bytes: int},
 *     within_quota: bool
 * }
 */
final class EntitlementSnapshot
{
    public function __construct(
        private readonly Entitlements $entitlements,
        private readonly UsageReport $usage,
        private readonly WorkspaceLinker $links,
    ) {}

    /** @return Snapshot */
    public function forWorkspace(string $workspaceId): array
    {
        $enabled = $this->entitlements->allows($workspaceId, Entitlements::FEATURE);
        $storageMb = $this->entitlements->limit($workspaceId, Entitlements::LIMIT_STORAGE_MB);
        $files = $this->entitlements->limit($workspaceId, Entitlements::LIMIT_FILES);
        $used = $this->usage->forWorkspace($workspaceId);
        $storageBytes = $storageMb === null ? null : $storageMb * 1024 * 1024;

        return [
            'workspace_id' => $workspaceId,
            'enabled' => $enabled,
            'features' => [
                'documents' => $enabled,
                'comments' => $this->entitlements->allows($workspaceId, Entitlements::FEATURE_COMMENTS),
                'sync' => $this->entitlements->allows($workspaceId, Entitlements::FEATURE_SYNC),
                'shared_workspaces' => $this->entitlements->allows($workspaceId, Entitlements::FEATURE_SHARED_WORKSPACES),
                'folder_grants' => $this->entitlements->allows($workspaceId, Entitlements::FEATURE_FOLDER_GRANTS),
            ],
            'limits' => ['files' => $files, 'storage_mb' => $storageMb, 'storage_bytes' => $storageBytes],
            'usage' => $used,
            'within_quota' => ($files === null || $used['files'] <= $files)
                && ($storageBytes === null || $used['storage_bytes'] <= $storageBytes),
        ];
    }

    /**
     * The snapshot for the workspace linked to a host record, or null when none is linked yet.
     *
     * @return Snapshot|null
     */
    public function forLink(string $type, string $id): ?array
    {
        $workspace = $this->links->find($type, $id);

        return $workspace === null ? null : $this->forWorkspace($workspace->id);
    }
}
