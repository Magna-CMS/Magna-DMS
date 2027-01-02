<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Illuminate\Support\Facades\DB;
use Magna\Dms\Contracts\WorkspaceRevoker;
use Magna\Dms\Models\Assignment;
use Magna\Dms\Models\Workspace;
use Magna\Dms\Models\WorkspaceMember;
use Magna\Dms\Support\ModelId;
use Magna\Dms\Tenancy\WorkspaceRole;
use Magna\Users\User;

/** The default {@see WorkspaceRevoker}. */
final class WorkspaceRevocation implements WorkspaceRevoker
{
    public function __construct(private readonly WorkspaceService $workspaces, private readonly DocumentAccess $access) {}

    public function revoke(Workspace $workspace, string $userId, ?User $successor = null): bool
    {
        $removed = DB::transaction(function () use ($workspace, $userId, $successor): bool {
            Assignment::acrossAllWorkspaces()->where('workspace_id', $workspace->id)->where('user_id', $userId)->delete();

            $member = $workspace->members()->where('user_id', $userId)->first();

            if (! $member instanceof WorkspaceMember) {
                return true;
            }

            if ($this->isSoleOwner($member)) {
                if (! $successor instanceof User || ModelId::of($successor) === $userId) {
                    return false;
                }

                $this->makeOwner($workspace, $successor);
            }

            $this->workspaces->removeMember($member);

            return true;
        });

        $this->access->forgetAssignments();

        return $removed;
    }

    private function isSoleOwner(WorkspaceMember $member): bool
    {
        return $member->workspaceRole() === WorkspaceRole::Owner && ! WorkspaceMember::query()
            ->where('workspace_id', $member->workspace_id)
            ->where('role', WorkspaceRole::Owner->value)
            ->whereKeyNot($member->getKey())
            ->exists();
    }

    private function makeOwner(Workspace $workspace, User $user): void
    {
        $held = $workspace->members()->where('user_id', ModelId::of($user))->first();

        if ($held instanceof WorkspaceMember) {
            $this->workspaces->changeRole($held, WorkspaceRole::Owner);
        } else {
            $this->workspaces->addMember($workspace, $user, WorkspaceRole::Owner);
        }
    }
}
