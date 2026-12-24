<?php

declare(strict_types=1);

namespace Magna\Dms\Contracts;

use Magna\Dms\Models\Workspace;
use Magna\Dms\Models\WorkspaceMember;
use Magna\Dms\Tenancy\WorkspaceRole;
use Magna\Users\User;

/**
 * How a host record gets a workspace.
 *
 * A host (a CRM, a billing app, anything) that owns "practices", "accounts" or
 * "teams" asks for the workspace standing in for one of them by a free-form
 * type and its own id — no foreign key, no dependency in either direction. The
 * calls are idempotent: asking twice returns the same workspace.
 */
interface WorkspaceLinker
{
    /**
     * Finds the workspace linked to ($type, $id), or creates it with $owner as
     * its owner. An existing workspace keeps its name; the owner is added as a
     * member only when they are not one already.
     */
    public function attach(string $type, string $id, string $name, User $owner): Workspace;

    public function find(string $type, string $id): ?Workspace;

    /** Adds the user at the role, or returns the membership they already hold. */
    public function ensureMember(Workspace $workspace, User $user, WorkspaceRole $role): WorkspaceMember;

    /** Unlinks the workspace from the host record. The workspace and its documents are kept. */
    public function detach(string $type, string $id): void;
}
