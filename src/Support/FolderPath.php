<?php

declare(strict_types=1);

namespace Magna\Dms\Support;

use InvalidArgumentException;

/**
 * A chain of folders another plugin wants to exist inside a workspace, outermost
 * first, e.g. "Invoices" → "2026" → "Acme Ltd". Each level is addressed by the
 * caller's stable key, so asking twice finds the same folder instead of
 * creating a second one.
 */
final readonly class FolderPath
{
    public const MAX_DEPTH = 8;

    /** @param  list<FolderSegment>  $segments */
    public function __construct(
        public string $workspaceId,
        public array $segments,
    ) {
        if ($segments === [] || count($segments) > self::MAX_DEPTH) {
            throw new InvalidArgumentException('A folder path needs between 1 and '.self::MAX_DEPTH.' segments.');
        }
    }
}
