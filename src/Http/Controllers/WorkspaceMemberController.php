<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;
use Magna\Dms\Contracts\Entitlements;
use Magna\Dms\Http\Requests\WorkspaceMemberRequest;
use Magna\Dms\Http\Resources\WorkspaceMemberResource;
use Magna\Dms\Models\Workspace;
use Magna\Dms\Models\WorkspaceMember;
use Magna\Dms\Services\WorkspaceAccess;
use Magna\Dms\Services\WorkspaceService;
use Magna\Dms\Support\ModelId;
use Magna\Users\User;
use Symfony\Component\HttpFoundation\Response;

/** Who is in a workspace. Everyone in it may look; owners and admins change it. */
final class WorkspaceMemberController extends DmsController
{
    public function index(Request $request, string $workspace, WorkspaceAccess $access): AnonymousResourceCollection
    {
        $access->membership($this->actor($request), $workspace);

        return WorkspaceMemberResource::collection(
            WorkspaceMember::query()->where('workspace_id', $workspace)->orderBy('created_at')->get()
        );
    }

    public function store(WorkspaceMemberRequest $request, string $workspace, WorkspaceAccess $access, WorkspaceService $service, Entitlements $entitlements): JsonResponse
    {
        $actor = $access->authorizeAdmin($this->actor($request), $workspace);
        $access->authorizeRoleChange($actor, $request->role(), $request->role());

        // The first member is the owner; anyone beyond that is a shared workspace.
        if (! $entitlements->allows($workspace, Entitlements::FEATURE_SHARED_WORKSPACES)) {
            return response()->json([
                'message' => 'This workspace\'s plan does not include shared workspaces.',
                'reason' => 'not_entitled',
                'feature' => Entitlements::FEATURE_SHARED_WORKSPACES,
            ], Response::HTTP_PAYMENT_REQUIRED);
        }

        $user = User::query()->where('email', $request->email())->first();

        if (! $user instanceof User) {
            throw ValidationException::withMessages(['email' => 'No user has that email address.']);
        }

        $member = $service->addMember(Workspace::query()->findOrFail($workspace), $user, $request->role());

        return WorkspaceMemberResource::make($member)->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(WorkspaceMemberRequest $request, string $workspace, string $userId, WorkspaceAccess $access, WorkspaceService $service): WorkspaceMemberResource
    {
        $actor = $access->authorizeAdmin($this->actor($request), $workspace);
        $member = $this->member($workspace, $userId);
        $access->authorizeRoleChange($actor, $member->workspaceRole(), $request->role());

        return WorkspaceMemberResource::make($service->changeRole($member, $request->role()));
    }

    /** Admins remove others; anyone may remove themselves (leave). */
    public function destroy(Request $request, string $workspace, string $userId, WorkspaceAccess $access, WorkspaceService $service): Response
    {
        $user = $this->actor($request);
        $leaving = $userId === ModelId::of($user);
        $actor = $leaving ? $access->membership($user, $workspace) : $access->authorizeAdmin($user, $workspace);
        $member = $this->member($workspace, $userId);

        if (! $leaving) {
            $access->authorizeRoleChange($actor, $member->workspaceRole(), $member->workspaceRole());
        }

        $service->removeMember($member);

        return response()->noContent();
    }

    private function member(string $workspaceId, string $userId): WorkspaceMember
    {
        return WorkspaceMember::query()->where('workspace_id', $workspaceId)->where('user_id', $userId)->firstOrFail();
    }
}
