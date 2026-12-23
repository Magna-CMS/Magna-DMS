<?php

declare(strict_types=1);

namespace Magna\Dms\Support;

/**
 * One level of a managed folder path. The key is the caller's stable identifier
 * and makes folder creation idempotent; the name is only the label people see.
 */
final readonly class FolderSegment
{
    public function __construct(
        public string $key,
        public string $name,
    ) {}
}
