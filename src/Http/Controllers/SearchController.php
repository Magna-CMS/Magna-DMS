<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Magna\Dms\Http\Resources\DocumentResource;
use Magna\Dms\Http\Resources\FolderResource;
use Magna\Dms\Services\DocumentAccess;
use Magna\Dms\Services\Visibility;
use Magna\Dms\Services\WorkspaceSearch;

/**
 * Quick open by name or description. `data` stays the matching documents (what
 * older clients read); `folders` carries the matching folders beside it. Only
 * what the caller may see is searched; `client_ref` narrows to one client.
 */
final class SearchController extends DmsController
{
    public function __invoke(Request $request, DocumentAccess $access, Visibility $visibility, WorkspaceSearch $search): AnonymousResourceCollection
    {
        $user = $this->actor($request);
        $workspaceId = $access->workspaceIdFor($user);
        $term = trim((string) $request->query('q', ''));
        $clientRef = $request->query('client_ref');

        if ($workspaceId === null) {
            return DocumentResource::collection(collect())->additional(['folders' => []]);
        }

        $found = $search->run($visibility->for($user, $workspaceId), $term, is_string($clientRef) && $clientRef !== '' ? $clientRef : null);

        $this->rememberPermissions($request, $access, [...$found['documents'], ...$found['folders']]);

        return DocumentResource::collection($found['documents'])
            ->additional(['folders' => FolderResource::collection($found['folders'])->resolve($request)]);
    }
}
