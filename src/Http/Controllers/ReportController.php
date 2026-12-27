<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Magna\Dms\Services\DocumentAccess;
use Magna\Dms\Services\WorkspaceReport;

/** Storage per client and recent activity. Owner or admin only. */
final class ReportController extends DmsController
{
    public function __invoke(Request $request, DocumentAccess $access, WorkspaceReport $report): JsonResponse
    {
        $workspaceId = $access->authorizeUnrestrictedAdmin($this->actor($request));
        $days = min(365, max(1, (int) $request->query('days', 30)));

        return response()->json(['data' => $report->for($workspaceId, $days)]);
    }
}
