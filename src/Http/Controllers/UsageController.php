<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Magna\Dms\Contracts\Entitlements;
use Magna\Dms\Entitlements\UsageReport;
use Magna\Dms\Http\Middleware\EnsureDocumentsEntitled;

/** The workspace's own quota meter: usage against its limits (null = unlimited). */
final class UsageController extends DmsController
{
    public function __invoke(Request $request, UsageReport $usage, Entitlements $entitlements): JsonResponse
    {
        $this->actor($request);
        $workspaceId = $request->attributes->get(EnsureDocumentsEntitled::ATTRIBUTE);
        abort_unless(is_string($workspaceId), 403);

        $used = $usage->forWorkspace($workspaceId);
        $storageMb = $entitlements->limit($workspaceId, Entitlements::LIMIT_STORAGE_MB);

        return response()->json(['data' => [
            'files' => ['used' => $used['files'], 'limit' => $entitlements->limit($workspaceId, Entitlements::LIMIT_FILES)],
            'storage_bytes' => ['used' => $used['storage_bytes'], 'limit' => $storageMb === null ? null : $storageMb * 1024 * 1024],
        ]]);
    }
}
