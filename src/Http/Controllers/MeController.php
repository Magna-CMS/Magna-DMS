<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Magna\Dms\Models\Workspace;
use Magna\Dms\Services\WorkspaceService;
use Magna\Dms\Support\ModelId;
use Magna\Dms\Tenancy\CurrentWorkspace;

/** Who is calling, which workspaces they belong to, and which one they are in. */
final class MeController extends DmsController
{
    public function __invoke(Request $request, WorkspaceService $workspaces, CurrentWorkspace $current): JsonResponse
    {
        $user = $this->actor($request);
        $memberships = $workspaces->membershipsOf($user);
        $names = Workspace::query()->whereIn('id', $memberships->pluck('workspace_id'))->pluck('name', 'id');

        return response()->json(['data' => [
            'user' => ['id' => ModelId::of($user), 'name' => $user->name, 'email' => $user->email],
            'current_workspace_id' => $current->idFor($user),
            'workspaces' => $memberships->map(fn ($member): array => [
                'id' => $member->workspace_id,
                'name' => $names[$member->workspace_id] ?? '',
                'role' => $member->role,
            ])->values()->all(),
        ]]);
    }
}
