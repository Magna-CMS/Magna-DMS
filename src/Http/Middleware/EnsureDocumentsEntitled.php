<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Magna\Dms\Contracts\Entitlements;
use Magna\Dms\Tenancy\CurrentWorkspace;
use Magna\Users\User;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alias `dms.entitled`: every DMS route sits behind it.
 *
 * Resolves the caller's workspace (403 when they belong to none) and asks the
 * entitlement gate for feature `documents` (402 when the workspace has no plan
 * for it). `dms.entitled:documents.comments` additionally requires that optional feature. The resolved workspace id is left on the request for controllers.
 */
final class EnsureDocumentsEntitled
{
    public const ATTRIBUTE = 'dms_workspace_id';

    public function __construct(
        private readonly CurrentWorkspace $workspaces,
        private readonly Entitlements $entitlements,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     * @param  string|null  $feature  an optional feature key the route also needs, e.g. `documents.comments`
     */
    public function handle(Request $request, Closure $next, ?string $feature = null): Response
    {
        $user = $request->user();

        $workspaceId = $user instanceof User ? $this->workspaces->idFor($user) : null;

        if ($workspaceId === null) {
            return response()->json(['message' => 'You do not belong to a workspace.'], 403);
        }

        if (! $this->entitlements->allows($workspaceId, Entitlements::FEATURE)) {
            return response()->json([
                'message' => 'Documents are not enabled for this workspace.',
                'reason' => 'not_entitled',
                'feature' => Entitlements::FEATURE,
            ], 402);
        }

        if ($feature !== null && ! $this->entitlements->allows($workspaceId, $feature)) {
            return response()->json([
                'message' => 'This workspace\'s plan does not include that feature.',
                'reason' => 'not_entitled',
                'feature' => $feature,
            ], 402);
        }

        $request->attributes->set(self::ATTRIBUTE, $workspaceId);

        return $next($request);
    }
}
