<?php

declare(strict_types=1);

use Magna\Dms\Contracts\TenantContext;
use Magna\Dms\Tenancy\WorkspaceRole;
use Magna\Users\User;

/**
 * Test double for the tenancy seam: an in-memory map of workspace → member →
 * role. Stands in for whatever the host binds (the CRM's membership table in
 * production). Loaded by dmsBoot() after the plugin is enabled, because the
 * plugin's autoloader is registered on enable.
 */
final class FakeTenantContext implements TenantContext
{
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
}
