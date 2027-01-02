<?php

declare(strict_types=1);

namespace Magna\Dms\Contracts;

/**
 * Optional: a host that holds files back (an upload awaiting review, a
 * quarantine) says which. A held document cannot be shared with a client, and
 * one that was shared earlier is hidden from them for as long as it is held.
 *
 * Bind it in the container; without a binding nothing is held. It is asked on
 * every call, so a release or a new hold applies at once.
 */
interface WithholdsDocuments
{
    /**
     * @param  list<string>  $documentIds
     * @return list<string> the ids among them that are held
     */
    public function withheld(string $workspaceId, array $documentIds): array;
}
