<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Magna\Dms\Http\Requests\WorkspaceRequest;
use Magna\Dms\Http\Resources\WorkspaceResource;
use Magna\Dms\Models\Workspace;
use Magna\Dms\Services\WorkspaceAccess;
use Magna\Dms\Services\WorkspaceService;
use Symfony\Component\HttpFoundation\Response;

/** The workspaces the caller belongs to. Any signed-in user may create one. */
final class WorkspaceController extends DmsController
{
    public function index(Request $request, WorkspaceService $workspaces): AnonymousResourceCollection
    {
        $memberships = $workspaces->membershipsOf($this->actor($request));
        $byId = Workspace::query()->whereIn('id', $memberships->pluck('workspace_id'))->get()->keyBy('id');

        return WorkspaceResource::collection(
            $memberships->map(function ($member) use ($byId): WorkspaceResource {
                /** @var Workspace $workspace */
                $workspace = $byId->get($member->workspace_id);

                return WorkspaceResource::make($workspace)->additional(['role' => $member->role]);
            })
        );
    }

    public function store(WorkspaceRequest $request, WorkspaceService $workspaces): JsonResponse
    {
        $workspace = $workspaces->create($this->actor($request), $request->name());

        return WorkspaceResource::make($workspace)->additional(['role' => 'owner'])->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Request $request, string $workspace, WorkspaceAccess $access): WorkspaceResource
    {
        $user = $this->actor($request);
        $member = $access->membership($user, $workspace);

        return WorkspaceResource::make($access->workspace($user, $workspace))->additional(['role' => $member->role]);
    }

    public function update(WorkspaceRequest $request, string $workspace, WorkspaceAccess $access): WorkspaceResource
    {
        $member = $access->authorizeAdmin($this->actor($request), $workspace);
        $model = Workspace::query()->findOrFail($workspace);
        $model->forceFill(['name' => $request->name()])->save();

        return WorkspaceResource::make($model)->additional(['role' => $member->role]);
    }
}
