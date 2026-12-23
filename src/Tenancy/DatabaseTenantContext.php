<?php

declare(strict_types=1);

namespace Magna\Dms\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Magna\Dms\Contracts\TenantContext;
use Magna\Dms\Models\WorkspaceMember;
use Magna\Dms\Support\ModelId;
use Magna\Users\User;

/**
 * Default binding: workspace membership as the DMS records it
 * (`dms_workspace_members`: workspace_id, user_id, role).
 *
 * A user in several workspaces works in the oldest membership; a client may pick
 * another with the X-Workspace-Id header, honoured only when they really are a
 * member of it.
 */
final class DatabaseTenantContext implements TenantContext
{
    public function __construct(private readonly ?string $requestedWorkspaceId = null) {}

    public function workspaceIdFor(User $user): ?string
    {
        $query = $this->memberships($user);

        if ($this->requestedWorkspaceId !== null && $this->requestedWorkspaceId !== '') {
            $match = (clone $query)->where('workspace_id', $this->requestedWorkspaceId)->value('workspace_id');

            return is_string($match) ? $match : null;
        }

        $first = $query->orderBy('created_at')->orderBy('workspace_id')->value('workspace_id');

        return is_string($first) ? $first : null;
    }

    public function roleIn(User $user, string $workspaceId): ?WorkspaceRole
    {
        $role = $this->memberships($user)->where('workspace_id', $workspaceId)->value('role');

        return is_string($role) ? (WorkspaceRole::tryFrom($role) ?? WorkspaceRole::Member) : null;
    }

    /** @return Builder<WorkspaceMember> */
    private function memberships(User $user): Builder
    {
        return WorkspaceMember::query()->where('user_id', ModelId::of($user));
    }
}
