<?php

declare(strict_types=1);

namespace Magna\Dms\Contracts;

use Magna\Users\User;

/**
 * Optional companion to {@see TenantContext}: a host whose people may be limited
 * to some clients says which. Implement it on the same class that implements
 * TenantContext; a host that does not implement it leaves every member's reach
 * exactly as the workspace role and assignments decide.
 *
 * Top-level folders without a client reference (practice root, shared and
 * system folders) are never restricted by this.
 */
interface RestrictsClientFolders
{
    /**
     * The client references this person may open in the workspace, or null
     * when they are not limited (owners, or a workspace that does not restrict).
     * Asked afresh on every request, so a removed assignment applies at once.
     *
     * @return list<string>|null
     */
    public function allowedClientRefs(User $user, string $workspaceId): ?array;
}
