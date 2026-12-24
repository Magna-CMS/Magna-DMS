<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Magna\Dms\Contracts\Entitlements;
use Magna\Dms\Services\WorkspaceAccess;
use Magna\Dms\Services\WorkspaceSummary;
use Symfony\Component\HttpFoundation\Response;

/**
 * One read for the app's first card. Takes the workspace from the path, so it
 * sits beside the entitlements route rather than behind `dms.entitled`, and
 * checks the `documents` feature itself.
 */
final class SummaryController extends DmsController
{
    public function __invoke(Request $request, string $workspace, WorkspaceAccess $access, WorkspaceSummary $summary, Entitlements $entitlements): JsonResponse
    {
        $user = $this->actor($request);
        $access->membership($user, $workspace);

        if (! $entitlements->allows($workspace, Entitlements::FEATURE)) {
            return response()->json([
                'message' => 'Documents are not enabled for this workspace.',
                'reason' => 'not_entitled',
                'feature' => Entitlements::FEATURE,
            ], Response::HTTP_PAYMENT_REQUIRED);
        }

        return response()->json(['data' => $summary->for($user, $workspace)]);
    }
}
