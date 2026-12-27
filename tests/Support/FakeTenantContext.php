<?php

declare(strict_types=1);

use Magna\Dms\Contracts\RestrictsClientFolders;
use Magna\Dms\Contracts\TenantContext;
use Magna\Dms\Tenancy\WorkspaceRole;
use Magna\Users\User;

/**
 * Test double for the tenancy seam: an in-memory map of workspace → member →
 * role. Stands in for whatever the host binds (the CRM's membership table in
 * production). Loaded by dmsBoot() after the plugin is enabled, because the
 * plugin's autoloader is registered on enable.
 */
final class FakeTenantContext implements RestrictsClientFolders, TenantContext
{
    /** @var array<string, list<string>> user id to the only client refs they may open; absent means unlimited */
    public array $limits = [];

    /** @var array<string, array<string, WorkspaceRole>> */
    public array $members = [];

    public function add(string $workspaceId, User $user, WorkspaceRole $role): void
    {
        $this->members[$workspaceId][(string) $user->getKey()] = $role;
    }

    public function workspaceIdFor(User $user): ?string
    {
        foreach ($this->members as $workspaceId => $people) {
            if (isset($people[(string) $user->getKey()])) {
                return (string) $workspaceId;
            }
        }

        return null;
    }

    public function roleIn(User $user, string $workspaceId): ?WorkspaceRole
    {
        return $this->members[$workspaceId][(string) $user->getKey()] ?? null;
    }

    public function allowedClientRefs(User $user, string $workspaceId): ?array
    {
        return $this->limits[(string) $user->getKey()] ?? null;
    }
}
