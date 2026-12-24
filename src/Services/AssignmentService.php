<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Magna\Dms\Models\Assignment;
use Magna\Dms\Models\Document;
use Magna\Dms\Models\Folder;
use Magna\Dms\Support\AssignableType;
use Magna\Dms\Support\AssignmentPermission;
use Magna\Dms\Support\ModelId;
use Magna\Dms\Tenancy\CurrentWorkspace;
use Magna\Users\User;

/**
 * Per-file permissions: granting a workspace member access to one folder or
 * document. Only members of the node's workspace can be assigned.
 */
final class AssignmentService
{
    public function __construct(
        private readonly CurrentWorkspace $workspaces,
        private readonly DocumentAccess $access,
    ) {}

    /**
     * Every grant on the node, lapsed ones included so a manager can renew them.
     *
     * @return Collection<int, Assignment>
     */
    public function forNode(Folder|Document $node): Collection
    {
        return Assignment::acrossAllWorkspaces()
            ->where('workspace_id', $node->workspace_id)
            ->where('assignable_type', $this->type($node)->value)
            ->where('assignable_id', $node->id)
            ->orderBy('created_at')
            ->get();
    }

    /** @throws ValidationException when the person is not a member of the workspace */
    public function assign(Folder|Document $node, string $userId, AssignmentPermission $permission, User $actor, ?Carbon $expiresAt = null): Assignment
    {
        $target = User::query()->find($userId);

        if (! $target instanceof User || $this->workspaces->roleIn($target, $node->workspace_id) === null) {
            throw ValidationException::withMessages(['user_id' => 'That person is not a member of this workspace.']);
        }

        $assignment = Assignment::acrossAllWorkspaces()->updateOrCreate(
            [
                'assignable_type' => $this->type($node)->value,
                'assignable_id' => $node->id,
                'user_id' => ModelId::of($target),
            ],
            [
                'workspace_id' => $node->workspace_id,
                'permission' => $permission->value,
                'assigned_by' => ModelId::of($actor),
                'expires_at' => $expiresAt,
            ],
        );

        $this->access->forgetAssignments();

        return $assignment;
    }

    public function unassign(Folder|Document $node, string $userId): void
    {
        Assignment::acrossAllWorkspaces()
            ->where('workspace_id', $node->workspace_id)
            ->where('assignable_type', $this->type($node)->value)
            ->where('assignable_id', $node->id)
            ->where('user_id', $userId)
            ->delete();

        $this->access->forgetAssignments();
    }

    private function type(Folder|Document $node): AssignableType
    {
        return $node instanceof Folder ? AssignableType::Folder : AssignableType::Document;
    }
}
