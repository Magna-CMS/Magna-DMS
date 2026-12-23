<?php

declare(strict_types=1);

namespace Magna\Dms\Tenancy;

/**
 * A member's standing inside a workspace. Owner and admin reach everything in
 * the workspace; member reach only what an assignment grants them.
 */
enum WorkspaceRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Member = 'member';

    public function managesAll(): bool
    {
        return $this !== self::Member;
    }
}
