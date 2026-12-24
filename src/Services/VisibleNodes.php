<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

/** The ids a person may see in one workspace; `all` for owner and admin. */
final class VisibleNodes
{
    /**
     * @param  list<string>  $folderIds  granted folders and all their descendants
     * @param  list<string>  $documentIds  individually granted documents
     */
    public function __construct(
        public readonly string $workspaceId,
        public readonly bool $all,
        public readonly array $folderIds,
        public readonly array $documentIds,
    ) {}
}
