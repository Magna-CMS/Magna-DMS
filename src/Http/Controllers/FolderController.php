<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Magna\Dms\Http\Requests\FolderRequest;
use Magna\Dms\Http\Resources\FolderResource;
use Magna\Dms\Models\Folder;
use Magna\Dms\Services\DocumentAccess;
use Magna\Dms\Services\FolderOverview;
use Magna\Dms\Services\FolderService;
use Magna\Dms\Support\AssignmentPermission;
use Symfony\Component\HttpFoundation\Response;

final class FolderController extends DmsController
{
    public function index(Request $request, DocumentAccess $access): AnonymousResourceCollection
    {
        $user = $this->actor($request);
        $parentId = $request->query('parent_id');

        if (! is_string($parentId) || $parentId === '') {
            $roots = $access->rootFolders($user);
            $clientRef = $request->query('client_ref');

            if (is_string($clientRef) && $clientRef !== '') {
                $roots = $roots->filter(static fn (Folder $folder): bool => $folder->client_ref === $clientRef)->values();
            }

            $this->rememberPermissions($request, $access, $roots);

            return FolderResource::collection($roots);
        }

        $parent = Folder::acrossAllWorkspaces()->findOrFail($parentId);
        $access->authorize($user, $parent, AssignmentPermission::View);

        $children = Folder::acrossAllWorkspaces()
            ->where('workspace_id', $parent->workspace_id)
            ->where('parent_id', $parent->id)
            ->orderBy('name')
            ->get();
        $children = $access->withinClientLimit($user, $parent->workspace_id, $children);
        $this->rememberPermissions($request, $access, $children);

        return FolderResource::collection($children);
    }

    public function store(FolderRequest $request, DocumentAccess $access, FolderService $folders): JsonResponse
    {
        $user = $this->actor($request);
        $parentId = $request->parentId();

        if ($parentId === null) {
            $workspaceId = $access->authorizeAdmin($user);
            $parent = null;
        } else {
            $parent = Folder::acrossAllWorkspaces()->findOrFail($parentId);
            $access->authorize($user, $parent, AssignmentPermission::Manage);
            $workspaceId = $parent->workspace_id;
        }

        $folder = $folders->create($workspaceId, $parent, $request->name(), $user, $request->metadata());
        $this->rememberPermissions($request, $access, [$folder]);

        return FolderResource::make($folder)->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Request $request, Folder $folder, DocumentAccess $access, FolderOverview $overview): FolderResource
    {
        $user = $this->actor($request);
        $access->authorize($user, $folder, AssignmentPermission::View);
        $this->rememberPermissions($request, $access, [$folder]);

        return FolderResource::make($folder)->additional(['breadcrumbs' => $access->breadcrumbs($folder), 'overview' => $overview->for($folder, $user)]);
    }

    public function update(FolderRequest $request, Folder $folder, DocumentAccess $access, FolderService $folders): FolderResource
    {
        $access->authorize($this->actor($request), $folder, AssignmentPermission::Manage);

        $this->rememberPermissions($request, $access, [$folder]);

        return FolderResource::make($folders->rename($folder, $request->name(), $request->metadata()));
    }

    public function destroy(Request $request, Folder $folder, DocumentAccess $access, FolderService $folders): JsonResponse
    {
        $access->authorize($this->actor($request), $folder, AssignmentPermission::Manage);
        $folders->delete($folder);

        return response()->json(['message' => 'Folder removed.']);
    }
}
