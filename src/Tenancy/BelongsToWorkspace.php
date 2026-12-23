<?php

declare(strict_types=1);

namespace Magna\Dms\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Applied to every DMS model carrying a workspace_id, so a new model cannot
 * ship unscoped.
 *
 * @phpstan-require-extends Model
 */
trait BelongsToWorkspace
{
    public static function bootBelongsToWorkspace(): void
    {
        static::addGlobalScope(new WorkspaceScope);
    }

    /**
     * Deliberate escape hatch for trusted server-side work (admin reports,
     * collaborating services). Never call from a user-facing read path.
     *
     * @return Builder<static>
     */
    public static function acrossAllWorkspaces(): Builder
    {
        return static::query()->withoutGlobalScope(WorkspaceScope::class);
    }
}
