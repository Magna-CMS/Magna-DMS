<?php

declare(strict_types=1);

namespace Magna\Dms\Contracts;

use Magna\Dms\Support\SharedDocument;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * What a client may see: the documents shared with them through
 * {@see ClientSharing}, and nothing else.
 *
 * These calls carry no user, so the host must have established that the caller
 * is that client before asking. Held documents ({@see WithholdsDocuments}),
 * deleted ones and every document of a workspace without documents are absent.
 */
interface ClientDocuments
{
    /** @return list<SharedDocument> newest share first */
    public function sharedWith(string $workspaceId, string $clientRef): array;

    /**
     * The current version as an attachment, logged. Null when this client may
     * not have it, whatever the reason, so a host answers one 404.
     */
    public function download(string $workspaceId, string $clientRef, string $documentId, ?string $ip = null): ?StreamedResponse;
}
