<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Magna\Dms\Entitlements\EntitlementSnapshot;
use Magna\Dms\Services\WorkspaceAccess;

/**
 * What the workspace's plan allows. Readable by any member and deliberately NOT
 * behind `dms.entitled`: a workspace without a plan still asks this to learn
 * which upsell to show.
 */
final class EntitlementController extends DmsController
{
    public function __invoke(Request $request, string $workspace, WorkspaceAccess $access, EntitlementSnapshot $snapshot): JsonResponse
    {
        $access->membership($this->actor($request), $workspace);

        return response()->json(['data' => $snapshot->forWorkspace($workspace)]);
    }
}
