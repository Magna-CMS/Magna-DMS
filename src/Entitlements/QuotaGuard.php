<?php

declare(strict_types=1);

namespace Magna\Dms\Entitlements;

use Magna\Dms\Contracts\Entitlements;
use Magna\Dms\Exceptions\EntitlementException;

/**
 * Refuses a write the workspace's plan does not cover. Called by every service
 * that stores bytes, so the limits hold for the API and for collaborating
 * plugins alike.
 */
final class QuotaGuard
{
    public function __construct(
        private readonly Entitlements $entitlements,
        private readonly UsageReport $usage,
    ) {}

    /**
     * @param  bool  $newDocument  true when the write adds a document, false for a new version
     *
     * @throws EntitlementException
     */
    public function assertCanStore(string $workspaceId, int $incomingBytes, bool $newDocument): void
    {
        if (! $this->entitlements->allows($workspaceId, Entitlements::FEATURE)) {
            throw new EntitlementException('Documents are not enabled for this workspace.', 'not_entitled');
        }

        $usage = $this->usage->forWorkspace($workspaceId);

        $files = $this->entitlements->limit($workspaceId, Entitlements::LIMIT_FILES);

        if ($newDocument && $files !== null && $files < $usage['files'] + 1) {
            throw new EntitlementException('The workspace has reached its file limit.', 'files_limit');
        }

        $storageMb = $this->entitlements->limit($workspaceId, Entitlements::LIMIT_STORAGE_MB);

        if ($storageMb !== null && $storageMb * 1024 * 1024 < $usage['storage_bytes'] + $incomingBytes) {
            throw new EntitlementException('The workspace has reached its storage limit.', 'storage_limit');
        }
    }
}
