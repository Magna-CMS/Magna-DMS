<?php

declare(strict_types=1);

namespace Magna\Dms\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Magna\Dms\Tenancy\WorkspaceRole;

/**
 * One user's membership of one workspace. Not workspace-scoped: it is how the
 * scope itself learns who is in which workspace.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $user_id
 * @property string $role
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class WorkspaceMember extends Model
{
    use HasUlids;

    protected $table = 'dms_workspace_members';

    protected $fillable = ['workspace_id', 'user_id', 'role'];

    public function workspaceRole(): WorkspaceRole
    {
        return WorkspaceRole::tryFrom($this->role) ?? WorkspaceRole::Member;
    }
}
