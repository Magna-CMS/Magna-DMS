<?php

declare(strict_types=1);

namespace Magna\Dms\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Magna\Dms\Services\DocumentAccess;
use Magna\Users\User;

/**
 * Confines every DMS query to the signed-in user's workspace.
 *
 * Fail-closed for a signed-in user with no workspace (sees nothing). Requests
 * with no user are left alone on purpose: console commands, queues and the
 * collaborating services run as trusted server code and name the workspace
 * explicitly.
 *
 * This scope does NOT protect route-model binding — SubstituteBindings runs
 * before the API token authenticates, so binding resolves any workspace's row.
 * {@see DocumentAccess} is the layer that refuses those.
 *
 * @implements Scope<Model>
 */
final class WorkspaceScope implements Scope
{
    /** @param  Builder<covariant Model>  $builder */
    public function apply(Builder $builder, Model $model): void
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return;
        }

        $workspaceId = app(CurrentWorkspace::class)->idFor($user);

        if ($workspaceId === null) {
            $builder->whereRaw('1 = 0');

            return;
        }

        $builder->where($model->qualifyColumn('workspace_id'), $workspaceId);
    }
}
