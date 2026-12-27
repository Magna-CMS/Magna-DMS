<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Magna\Dms\Http\Resources\DocumentResource;
use Magna\Dms\Models\Document;
use Magna\Dms\Services\DocumentAccess;
use Magna\Dms\Services\DocumentDeletionService;
use Magna\Dms\Support\ModelId;

/** Deleted documents. Owner / admin only; a purge frees the quota. */
final class RecycleBinController extends DmsController
{
    public function index(Request $request, DocumentAccess $access): AnonymousResourceCollection
    {
        $workspaceId = $access->authorizeUnrestrictedAdmin($this->actor($request));

        return DocumentResource::collection(
            Document::acrossAllWorkspaces()->onlyTrashed()->where('workspace_id', $workspaceId)->orderByDesc('deleted_at')->paginate(50)
        );
    }

    public function restore(Request $request, string $documentId, DocumentAccess $access, DocumentDeletionService $deletions): JsonResponse
    {
        $user = $this->actor($request);
        $document = $this->trashed($documentId, $access->authorizeUnrestrictedAdmin($user));

        $deletions->restore($document, ModelId::of($user), $request->ip());

        return response()->json(['message' => 'Document restored.']);
    }

    public function purge(Request $request, string $documentId, DocumentAccess $access, DocumentDeletionService $deletions): JsonResponse
    {
        $user = $this->actor($request);
        $document = $this->trashed($documentId, $access->authorizeUnrestrictedAdmin($user));

        $deletions->purge($document, ModelId::of($user), $request->ip());

        return response()->json(['message' => 'Document permanently deleted.']);
    }

    private function trashed(string $documentId, string $workspaceId): Document
    {
        return Document::acrossAllWorkspaces()
            ->onlyTrashed()
            ->where('workspace_id', $workspaceId)
            ->findOrFail($documentId);
    }
}
