<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Illuminate\Auth\Access\AuthorizationException;
use Magna\Dms\Models\Workspace;
use Magna\Dms\Models\WorkspaceMember;
use Magna\Dms\Support\ModelId;
use Magna\Dms\Tenancy\WorkspaceRole;
use Magna\Users\User;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Who may see and change a workspace itself (not its documents): members see
 * it, owners and admins change it, only owners touch owners. A workspace the
 * user is not in answers 404, so its existence is not disclosed.
 */
final class WorkspaceAccess
{
    public function membership(User $user, string $workspaceId): WorkspaceMember
    {
        $member = WorkspaceMember::query()
            ->where('workspace_id', $workspaceId)
            ->where('user_id', ModelId::of($user))
            ->first();

        if (! $member instanceof WorkspaceMember) {
            throw new NotFoundHttpException('Workspace not found.');
        }

        return $member;
    }

    public function workspace(User $user, string $workspaceId): Workspace
    {
        $this->membership($user, $workspaceId);

        return Workspace::query()->findOrFail($workspaceId);
    }

    /** Owner or admin of the workspace. */
    public function authorizeAdmin(User $user, string $workspaceId): WorkspaceMember
    {
        $member = $this->membership($user, $workspaceId);

        if (! $member->workspaceRole()->managesAll()) {
            throw new AuthorizationException('Only a workspace owner or admin may do that.');
        }

        return $member;
    }

    /** Handing out or altering the owner role is an owner's decision alone. */
    public function authorizeRoleChange(WorkspaceMember $actor, WorkspaceRole $from, WorkspaceRole $to): void
    {
        $touchesOwner = $from === WorkspaceRole::Owner || $to === WorkspaceRole::Owner;

        if ($touchesOwner && $actor->workspaceRole() !== WorkspaceRole::Owner) {
            throw new AuthorizationException('Only a workspace owner may do that.');
        }
    }
}
