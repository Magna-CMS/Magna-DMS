<?php

declare(strict_types=1);

namespace Magna\Dms\Tenancy;

use Magna\Dms\Contracts\TenantContext;
use Magna\Dms\Support\ModelId;
use Magna\Users\User;

/**
 * Per-request memo of "which workspace is this user in". Bound with scoped() so
 * nothing leaks between requests under Octane.
 */
final class CurrentWorkspace
{
    /** @var array<string, string|null> */
    private array $workspaceByUser = [];

    public function __construct(private readonly TenantContext $tenants) {}

    public function idFor(User $user): ?string
    {
        $key = ModelId::of($user);

        if (! array_key_exists($key, $this->workspaceByUser)) {
            $this->workspaceByUser[$key] = $this->tenants->workspaceIdFor($user);
        }

        return $this->workspaceByUser[$key];
    }

    public function roleIn(User $user, string $workspaceId): ?WorkspaceRole
    {
        return $this->tenants->roleIn($user, $workspaceId);
    }
}
