<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Controllers;

use Illuminate\Http\Request;
use Magna\Dms\Models\Document;
use Magna\Dms\Models\DocumentVersion;
use Magna\Dms\Services\AccessLogger;
use Magna\Dms\Services\DocumentAccess;
use Magna\Dms\Services\DocumentStorage;
use Magna\Dms\Support\AssignmentPermission;
use Magna\Dms\Support\ModelId;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The only route to a stored file: authorised, logged, streamed.
 */
final class DownloadController extends DmsController
{
    public function __invoke(
        Request $request,
        Document $document,
        DocumentAccess $access,
        DocumentStorage $storage,
        AccessLogger $log,
    ): StreamedResponse {
        $user = $this->actor($request);
        $access->authorize($user, $document, AssignmentPermission::View);

        $version = $this->resolveVersion($request, $document);

        abort_if($version === null, Response::HTTP_NOT_FOUND, 'This document has no stored file.');
        abort_unless($storage->disk()->exists($version->storage_path), Response::HTTP_NOT_FOUND, 'The stored file is missing.');

        $log->record($document->workspace_id, $document->id, AccessLogger::DOWNLOAD, ModelId::of($user), $request->ip());

        return $storage->disk()->download($version->storage_path, $version->file_name);
    }

    /** Defaults to the current version; ?version=2 fetches an earlier one. */
    private function resolveVersion(Request $request, Document $document): ?DocumentVersion
    {
        if ($request->filled('version')) {
            return DocumentVersion::acrossAllWorkspaces()
                ->where('workspace_id', $document->workspace_id)
                ->where('document_id', $document->id)
                ->where('version_number', $request->integer('version'))
                ->first();
        }

        return DocumentVersion::acrossAllWorkspaces()->find($document->current_version_id);
    }
}
