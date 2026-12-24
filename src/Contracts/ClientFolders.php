<?php

declare(strict_types=1);

namespace Magna\Dms\Contracts;

use Magna\Dms\Models\Folder;
use Magna\Users\User;

/**
 * Per-client folder trees inside a workspace.
 *
 * A "client" is only a reference and a label carried by one top-level folder;
 * sub-folders created beneath it inherit both. The reference is whatever the
 * host uses to identify the client — the DMS never resolves it.
 */
interface ClientFolders
{
    /** The client's top-level folder, created on first use; a changed label is applied. */
    public function ensure(string $workspaceId, string $clientRef, string $name, User $actor): Folder;

    public function find(string $workspaceId, string $clientRef): ?Folder;

    /** @return list<Folder> every client's top-level folder, by name */
    public function all(string $workspaceId): array;
}
