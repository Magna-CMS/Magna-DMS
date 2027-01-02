<?php

declare(strict_types=1);

namespace Magna\Dms\Contracts;

use Illuminate\Auth\Access\AuthorizationException;
use Magna\Dms\Exceptions\ClientShareRefused;
use Magna\Dms\Exceptions\EntitlementException;
use Magna\Users\User;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Marking a document visible to one client, on behalf of a person of the
 * workspace. Companion to {@see ClientDocuments}, which is what the client side
 * reads.
 *
 * Nothing is visible to a client until it is shared here; being filed in the
 * client's folder is not enough. The flag follows the document, so a new
 * version of a shared document is what the client then gets.
 *
 * A "client" is the host's own reference, as in {@see ClientFolders}. The DMS
 * checks it against the folder the document sits under when that folder names
 * a client. A document filed outside every client folder carries no such fact,
 * so there the host is answerable for naming the right client.
 */
interface ClientSharing
{
    /**
     * Makes the document visible to the client. Sharing again with the same
     * client changes nothing; sharing with another client moves it.
     *
     * @throws NotFoundHttpException no such document the actor can reach in the workspace
     * @throws AuthorizationException the actor may not edit the document
     * @throws ClientShareRefused the document belongs to another client, or is held
     * @throws EntitlementException documents are off for the workspace
     */
    public function share(string $workspaceId, string $documentId, string $clientRef, User $actor, ?string $ip = null): void;

    /**
     * Takes the document away from that client. One not shared with them is left alone.
     *
     * @throws NotFoundHttpException
     * @throws AuthorizationException
     */
    public function unshare(string $workspaceId, string $documentId, string $clientRef, User $actor, ?string $ip = null): void;

    /** The client the folder tree says this document belongs to, or null when it names none or there is no such document. */
    public function folderClientRef(string $workspaceId, string $documentId): ?string;
}
