<?php

declare(strict_types=1);

namespace Magna\Dms\Contracts;

use Illuminate\Http\UploadedFile;
use Magna\Dms\Exceptions\EntitlementException;
use Magna\Dms\Support\FolderPath;
use Magna\Dms\Support\StoredFile;

/**
 * Plugin-facing storage service: how another plugin files bytes into a
 * workspace's document space without touching DMS tables. See
 * docs/STORAGE-CONTRACT.md.
 */
interface ManagedFolderStorage
{
    /**
     * Finds or creates every folder on the path and returns the id of the
     * innermost one. Idempotent per (workspace, segment keys).
     */
    public function folderFor(FolderPath $path): string;

    /**
     * Stores the file in that folder through the same quota guard as the API.
     *
     * @throws EntitlementException when documents are off or a limit is reached
     */
    public function store(FolderPath $path, UploadedFile $file, ?string $uploadedBy = null, ?string $ip = null): StoredFile;

    /** Permanently removes a stored file (e.g. a rejected upload), freeing quota. */
    public function discard(string $workspaceId, string $documentId): void;
}
