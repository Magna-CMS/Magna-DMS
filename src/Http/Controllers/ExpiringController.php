<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Magna\Dms\Services\DocumentAccess;
use Magna\Dms\Services\ExpiringItems;
use Magna\Dms\Services\Visibility;

/** Folders and documents ending within `?days=` (default 30, at most 365). */
final class ExpiringController extends DmsController
{
    public function __invoke(Request $request, DocumentAccess $access, Visibility $visibility, ExpiringItems $expiring): JsonResponse
    {
        $user = $this->actor($request);
        $workspaceId = $access->workspaceIdFor($user);
        $days = min(365, max(1, (int) $request->query('days', 30)));

        $rows = $workspaceId === null ? [] : $expiring->within($visibility->for($user, $workspaceId), $days, 100);

        return response()->json(['data' => $rows, 'meta' => ['days' => $days]]);
    }
}
