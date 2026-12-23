<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Magna\Dms\Http\Controllers\Concerns\IssuesManagementTokens;
use Magna\Users\User;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hands the web portal a short-lived API token.
 *
 * The portal is served behind Magna's own sign-in (so two-factor and every
 * other login rule apply to it unchanged) and then talks to /api/v1/dms with a
 * bearer token. This is the bridge: a signed-in session, with a valid CSRF
 * token, may mint a management-scope token that lives a few hours. It never
 * sees a password.
 */
final class PortalTokenController extends DmsController
{
    use IssuesManagementTokens;

    public const LIFETIME_HOURS = 8;

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return response()->json(['message' => 'Sign in first.'], Response::HTTP_UNAUTHORIZED);
        }

        return response()->json([
            'token' => $this->issueManagementToken($user, 'DMS portal', now()->addHours(self::LIFETIME_HOURS)),
            'expires_in' => self::LIFETIME_HOURS * 3600,
        ]);
    }
}
