<?php

declare(strict_types=1);

namespace Magna\Dms\Contracts;

use Magna\Dms\Tenancy\WorkspaceRole;
use Magna\Users\User;

/**
 * The tenancy seam: which workspace a user is working in, and as what.
 *
 * Workspace = tenant. The default binding reads the DMS's own membership table;
 * a host application with its own tenancy binds its own implementation, which
 * is what keeps this plugin reusable.
 */
interface TenantContext
{
    /** The workspace this user works in, or null when they belong to none. */
    public function workspaceIdFor(User $user): ?string;

    /** Their role in that workspace, or null when they are not a member. */
    public function roleIn(User $user, string $workspaceId): ?WorkspaceRole;
}
