<?php

declare(strict_types=1);

namespace Magna\Dms\Support;

/**
 * One level of a managed folder path. The key is the caller's stable identifier
 * and makes folder creation idempotent; the name is only the label people see.
 *
 * A level that belongs to one client says so with `clientRef`: it and
 * everything under it are then held to that client's limits.
 */
final readonly class FolderSegment
{
    public function __construct(
        public string $key,
        public string $name,
        public ?string $clientRef = null,
    ) {}
}
