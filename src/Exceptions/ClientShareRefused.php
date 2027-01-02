<?php

declare(strict_types=1);

namespace Magna\Dms\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** A document that cannot be shared with that client. Renders as 422 with a machine-readable reason. */
final class ClientShareRefused extends RuntimeException
{
    public const OTHER_CLIENT = 'other_client';

    public const HELD = 'held';

    public const NO_CLIENT = 'no_client';

    public function __construct(public readonly string $reason)
    {
        parent::__construct(match ($reason) {
            self::OTHER_CLIENT => 'This document belongs to another client.',
            self::HELD => 'This document has not been accepted yet.',
            default => 'A client is required.',
        });
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'reason' => $this->reason], 422);
    }
}
