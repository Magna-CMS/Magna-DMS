<?php

declare(strict_types=1);

namespace Magna\Dms\Contracts;

use Magna\Dms\Models\Workspace;
use Magna\Users\User;

/**
 * How a host takes a person out of a workspace when they leave the record it
 * stands for. Companion to {@see WorkspaceLinker}.
 */
interface WorkspaceRevoker
{
    /**
     * Removes the membership and every folder and file assignment the user held
     * in the workspace. Their uploads and comments stay. Idempotent.
     *
     * A workspace always keeps an owner: when the user is its only one,
     * $successor is made an owner first. With no successor the membership is
     * kept (assignments are still removed) and false is returned.
     *
     * @return bool whether the user is now out of the workspace
     */
    public function revoke(Workspace $workspace, string $userId, ?User $successor = null): bool;
}
