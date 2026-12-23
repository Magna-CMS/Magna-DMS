<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Magna\Dms\Http\Requests\StoreVersionRequest;
use Magna\Dms\Http\Resources\VersionResource;
use Magna\Dms\Models\Document;
use Magna\Dms\Models\DocumentVersion;
use Magna\Dms\Services\DocumentAccess;
use Magna\Dms\Services\DocumentService;
use Magna\Dms\Support\AssignmentPermission;
use Magna\Dms\Support\ModelId;
use Symfony\Component\HttpFoundation\Response;

final class VersionController extends DmsController
{
    public function index(Request $request, Document $document, DocumentAccess $access): AnonymousResourceCollection
    {
        $access->authorize($this->actor($request), $document, AssignmentPermission::View);

        return VersionResource::collection(
            DocumentVersion::acrossAllWorkspaces()
                ->where('workspace_id', $document->workspace_id)
                ->where('document_id', $document->id)
                ->orderByDesc('version_number')
                ->get()
        );
    }

    public function store(StoreVersionRequest $request, Document $document, DocumentAccess $access, DocumentService $documents): JsonResponse
    {
        $user = $this->actor($request);
        $access->authorize($user, $document, AssignmentPermission::Edit);

        $version = $documents->addVersion(
            $document,
            $request->document(),
            $request->changeSummary(),
            ModelId::of($user),
            $request->ip(),
        );

        return VersionResource::make($version)->response()->setStatusCode(Response::HTTP_CREATED);
    }
}
