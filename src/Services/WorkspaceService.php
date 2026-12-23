<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Magna\Dms\Models\Workspace;
use Magna\Dms\Models\WorkspaceMember;
use Magna\Dms\Support\ModelId;
use Magna\Dms\Tenancy\WorkspaceRole;
use Magna\Users\User;

/**
 * Creating workspaces and managing who is in them. Authorisation is
 * {@see WorkspaceAccess}; this class owns the rules that keep a workspace
 * well-formed (it always has an owner).
 */
final class WorkspaceService
{
    public function create(User $creator, string $name): Workspace
    {
        return DB::transaction(function () use ($creator, $name): Workspace {
            $workspace = Workspace::query()->create(['name' => $name, 'created_by' => ModelId::of($creator)]);

            $workspace->members()->create(['user_id' => ModelId::of($creator), 'role' => WorkspaceRole::Owner->value]);

            return $workspace;
        });
    }

    /** @return Collection<int, WorkspaceMember> */
    public function membershipsOf(User $user): Collection
    {
        return WorkspaceMember::query()->where('user_id', ModelId::of($user))->orderBy('created_at')->get();
    }

    public function addMember(Workspace $workspace, User $user, WorkspaceRole $role): WorkspaceMember
    {
        $exists = $workspace->members()->where('user_id', ModelId::of($user))->exists();

        if ($exists) {
            throw ValidationException::withMessages(['email' => 'That user is already a member.']);
        }

        return $workspace->members()->create(['user_id' => ModelId::of($user), 'role' => $role->value]);
    }

    public function changeRole(WorkspaceMember $member, WorkspaceRole $role): WorkspaceMember
    {
        if ($member->workspaceRole() === WorkspaceRole::Owner && $role !== WorkspaceRole::Owner) {
            $this->assertAnotherOwner($member);
        }

        $member->forceFill(['role' => $role->value])->save();

        return $member;
    }

    public function removeMember(WorkspaceMember $member): void
    {
        if ($member->workspaceRole() === WorkspaceRole::Owner) {
            $this->assertAnotherOwner($member);
        }

        $member->delete();
    }

    private function assertAnotherOwner(WorkspaceMember $member): void
    {
        $others = WorkspaceMember::query()
            ->where('workspace_id', $member->workspace_id)
            ->where('role', WorkspaceRole::Owner->value)
            ->whereKeyNot($member->getKey())
            ->exists();

        if (! $others) {
            throw ValidationException::withMessages(['role' => 'A workspace needs at least one owner.']);
        }
    }
}
