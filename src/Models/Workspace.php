<?php

declare(strict_types=1);

namespace Magna\Dms\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The tenant: a team's private document space. Not workspace-scoped itself;
 * membership decides who may see it.
 *
 * @property string $id
 * @property string $name
 * @property string|null $created_by
 * @property string|null $external_type
 * @property string|null $external_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Workspace extends Model
{
    use HasUlids;

    protected $table = 'dms_workspaces';

    protected $fillable = ['name', 'created_by', 'external_type', 'external_id'];

    /** @return HasMany<WorkspaceMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(WorkspaceMember::class, 'workspace_id');
    }
}
