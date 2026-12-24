<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Illuminate\Support\Facades\DB;
use Magna\Dms\Contracts\WorkspaceLinker;
use Magna\Dms\Models\Workspace;
use Magna\Dms\Models\WorkspaceMember;
use Magna\Dms\Support\ModelId;
use Magna\Dms\Tenancy\WorkspaceRole;
use Magna\Users\User;

/** The default {@see WorkspaceLinker}: the link is two columns on the workspace row. */
final class LinkedWorkspaces implements WorkspaceLinker
{
    public function __construct(private readonly WorkspaceService $workspaces) {}

    public function attach(string $type, string $id, string $name, User $owner): Workspace
    {
        return DB::transaction(function () use ($type, $id, $name, $owner): Workspace {
            $existing = $this->find($type, $id);

            if ($existing instanceof Workspace) {
                $this->ensureMember($existing, $owner, WorkspaceRole::Owner);

                return $existing;
            }

            $workspace = $this->workspaces->create($owner, $name);
            $workspace->forceFill(['external_type' => $type, 'external_id' => $id])->save();

            return $workspace;
        });
    }

    public function find(string $type, string $id): ?Workspace
    {
        return Workspace::query()->where('external_type', $type)->where('external_id', $id)->first();
    }

    public function ensureMember(Workspace $workspace, User $user, WorkspaceRole $role): WorkspaceMember
    {
        $held = $workspace->members()->where('user_id', ModelId::of($user))->first();

        return $held instanceof WorkspaceMember ? $held : $this->workspaces->addMember($workspace, $user, $role);
    }

    public function detach(string $type, string $id): void
    {
        Workspace::query()
            ->where('external_type', $type)
            ->where('external_id', $id)
            ->update(['external_type' => null, 'external_id' => null]);
    }
}
