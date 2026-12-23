<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Magna\Dms\Http\Requests\UpdateDocumentRequest;
use Magna\Dms\Http\Requests\UploadDocumentRequest;
use Magna\Dms\Http\Resources\DocumentResource;
use Magna\Dms\Models\Document;
use Magna\Dms\Models\Folder;
use Magna\Dms\Services\AccessLogger;
use Magna\Dms\Services\DocumentAccess;
use Magna\Dms\Services\DocumentDeletionService;
use Magna\Dms\Services\DocumentService;
use Magna\Dms\Support\AssignmentPermission;
use Magna\Dms\Support\ModelId;
use Symfony\Component\HttpFoundation\Response;

final class DocumentController extends DmsController
{
    public function index(Request $request, Folder $folder, DocumentAccess $access): AnonymousResourceCollection
    {
        $access->authorize($this->actor($request), $folder, AssignmentPermission::View);

        $documents = Document::acrossAllWorkspaces()
            ->where('workspace_id', $folder->workspace_id)
            ->where('folder_id', $folder->id)
            ->with('currentVersion')
            ->orderBy('title')
            ->paginate(50);

        $this->rememberPermissions($request, $access, $documents->items());

        return DocumentResource::collection($documents);
    }

    public function store(UploadDocumentRequest $request, Folder $folder, DocumentAccess $access, DocumentService $documents): JsonResponse
    {
        $user = $this->actor($request);
        $access->authorize($user, $folder, AssignmentPermission::Upload);

        $document = $documents->upload(
            $folder,
            $request->document(),
            $request->titleInput(),
            $request->descriptionInput(),
            ModelId::of($user),
            $request->ip(),
        );

        $document->load('currentVersion');
        $this->rememberPermissions($request, $access, [$document]);

        return DocumentResource::make($document)->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Request $request, Document $document, DocumentAccess $access, AccessLogger $log): DocumentResource
    {
        $user = $this->actor($request);
        $access->authorize($user, $document, AssignmentPermission::View);

        $log->record($document->workspace_id, $document->id, AccessLogger::VIEW, ModelId::of($user), $request->ip());

        $this->rememberPermissions($request, $access, [$document]);
        $folder = Folder::acrossAllWorkspaces()->find($document->folder_id);

        return DocumentResource::make($document->load('currentVersion'))
            ->additional(['breadcrumbs' => $folder instanceof Folder ? $access->breadcrumbs($folder) : []]);
    }

    public function update(UpdateDocumentRequest $request, Document $document, DocumentAccess $access, AccessLogger $log): DocumentResource
    {
        $user = $this->actor($request);
        $access->authorize($user, $document, AssignmentPermission::Edit);

        $document->fill($request->payload())->save();
        $log->record($document->workspace_id, $document->id, AccessLogger::EDIT, ModelId::of($user), $request->ip());

        $this->rememberPermissions($request, $access, [$document]);

        return DocumentResource::make($document->load('currentVersion'));
    }

    public function destroy(Request $request, Document $document, DocumentAccess $access, DocumentDeletionService $deletions): JsonResponse
    {
        $user = $this->actor($request);
        $access->authorize($user, $document, AssignmentPermission::Edit);

        $deletions->delete($document, ModelId::of($user), $request->ip());

        return response()->json(['message' => 'Document moved to the recycle bin.']);
    }
}
