<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Controllers\Concerns;

use Illuminate\Support\Carbon;
use Magna\Users\User;

trait IssuesManagementTokens
{
    /** Mints a management-scope Sanctum token, the scope the DMS API requires. */
    private function issueManagementToken(User $user, string $name, Carbon $expiresAt): string
    {
        $token = $user->createToken($name, ['management'], $expiresAt);
        $token->accessToken->forceFill(['scope' => 'management'])->save();

        return $token->plainTextToken;
    }
}
