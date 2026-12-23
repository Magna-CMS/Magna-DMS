<?php

declare(strict_types=1);

namespace Magna\Dms\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Refusal by the entitlement gate. Renders as 402 with a machine-readable
 * reason so a client app can show the right upgrade or quota message.
 */
class EntitlementException extends RuntimeException
{
    public function __construct(string $message, public readonly string $reason)
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'reason' => $this->reason], 402);
    }
}
