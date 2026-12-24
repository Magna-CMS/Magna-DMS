<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Magna\Dms\Contracts\Entitlements;
use Magna\Dms\Http\Requests\StoreAssignmentRequest;
use Magna\Dms\Models\Assignment;
use Magna\Dms\Models\Document;
use Magna\Dms\Models\Folder;
use Magna\Dms\Services\AssignmentService;
use Magna\Dms\Services\DocumentAccess;
use Magna\Dms\Support\AssignmentPermission;
use Symfony\Component\HttpFoundation\Response;

/** Per-file permissions on folders and documents. Managing them takes Manage. */
final class AssignmentController extends DmsController
{
    public function folderIndex(Request $request, Folder $folder, DocumentAccess $access, AssignmentService $assignments): JsonResponse
    {
        return $this->index($request, $folder, $access, $assignments);
    }

    public function folderStore(StoreAssignmentRequest $request, Folder $folder, DocumentAccess $access, AssignmentService $assignments, Entitlements $entitlements): JsonResponse
    {
        return $this->store($request, $folder, $access, $assignments, $entitlements);
    }

    public function folderDestroy(Request $request, Folder $folder, string $userId, DocumentAccess $access, AssignmentService $assignments): JsonResponse
    {
        return $this->destroy($request, $folder, $userId, $access, $assignments);
    }

    public function documentIndex(Request $request, Document $document, DocumentAccess $access, AssignmentService $assignments): JsonResponse
    {
        return $this->index($request, $document, $access, $assignments);
    }

    public function documentStore(StoreAssignmentRequest $request, Document $document, DocumentAccess $access, AssignmentService $assignments, Entitlements $entitlements): JsonResponse
    {
        return $this->store($request, $document, $access, $assignments, $entitlements);
    }

    public function documentDestroy(Request $request, Document $document, string $userId, DocumentAccess $access, AssignmentService $assignments): JsonResponse
    {
        return $this->destroy($request, $document, $userId, $access, $assignments);
    }

    private function index(Request $request, Folder|Document $node, DocumentAccess $access, AssignmentService $assignments): JsonResponse
    {
        $access->authorize($this->actor($request), $node, AssignmentPermission::Manage);

        return response()->json(['data' => $assignments->forNode($node)->map(fn (Assignment $a): array => $this->row($a))->all()]);
    }

    private function store(StoreAssignmentRequest $request, Folder|Document $node, DocumentAccess $access, AssignmentService $assignments, Entitlements $entitlements): JsonResponse
    {
        $user = $this->actor($request);
        $access->authorize($user, $node, AssignmentPermission::Manage);

        if (! $entitlements->allows($node->workspace_id, Entitlements::FEATURE_FOLDER_GRANTS)) {
            return response()->json([
                'message' => 'This workspace\'s plan does not include folder access grants.',
                'reason' => 'not_entitled',
                'feature' => Entitlements::FEATURE_FOLDER_GRANTS,
            ], Response::HTTP_PAYMENT_REQUIRED);
        }

        $assignment = $assignments->assign($node, $request->userId(), $request->permission(), $user, $request->expiresAt());

        return response()->json(['data' => $this->row($assignment)], Response::HTTP_CREATED);
    }

    private function destroy(Request $request, Folder|Document $node, string $userId, DocumentAccess $access, AssignmentService $assignments): JsonResponse
    {
        $access->authorize($this->actor($request), $node, AssignmentPermission::Manage);
        $assignments->unassign($node, $userId);

        return response()->json(['message' => 'Access removed.']);
    }

    /** @return array<string, mixed> */
    private function row(Assignment $assignment): array
    {
        return [
            'user_id' => $assignment->user_id,
            'permission' => $assignment->permission->value,
            'role' => match ($assignment->permission) {
                AssignmentPermission::View, AssignmentPermission::Upload => 'viewer',
                AssignmentPermission::Edit => 'editor',
                AssignmentPermission::Manage => 'manager',
            },
            'assigned_by' => $assignment->assigned_by,
            'expires_at' => $assignment->expires_at?->toIso8601String(),
            'expired' => $assignment->expires_at !== null && $assignment->expires_at->isPast(),
        ];
    }
}
