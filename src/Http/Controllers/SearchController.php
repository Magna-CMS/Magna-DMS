<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Magna\Dms\Http\Resources\DocumentResource;
use Magna\Dms\Models\Document;
use Magna\Dms\Services\DocumentAccess;
use Magna\Dms\Support\AssignmentPermission;

/** Quick open by title. Scoped to the workspace, then filtered by what the caller may view. */
final class SearchController extends DmsController
{
    public function __invoke(Request $request, DocumentAccess $access): AnonymousResourceCollection
    {
        $user = $this->actor($request);
        $workspaceId = $access->workspaceIdFor($user);
        $term = trim((string) $request->query('q', ''));

        if ($workspaceId === null || mb_strlen($term) < 2) {
            return DocumentResource::collection(collect());
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        $hits = Document::acrossAllWorkspaces()
            ->where('workspace_id', $workspaceId)
            ->where('title', 'like', $like)
            ->orderBy('title')
            ->limit(100)
            ->get()
            ->filter(fn (Document $document): bool => $access->can($user, $document, AssignmentPermission::View))
            ->take(25)
            ->values();

        return DocumentResource::collection($hits);
    }
}
