<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Illuminate\Support\Carbon;
use Magna\Dms\Contracts\ClientSharing;
use Magna\Dms\Contracts\Entitlements;
use Magna\Dms\Exceptions\ClientShareRefused;
use Magna\Dms\Exceptions\EntitlementException;
use Magna\Dms\Models\Document;
use Magna\Dms\Support\AssignmentPermission;
use Magna\Dms\Support\ModelId;
use Magna\Users\User;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The default {@see ClientSharing}: the flag is three columns on the document row. */
final class ClientSharingService implements ClientSharing
{
    public function __construct(
        private readonly DocumentAccess $access,
        private readonly Entitlements $entitlements,
        private readonly HeldDocuments $held,
        private readonly AccessLogger $log,
    ) {}

    public function share(string $workspaceId, string $documentId, string $clientRef, User $actor, ?string $ip = null): void
    {
        $document = $this->editable($workspaceId, $documentId, $actor);

        if (! $this->entitlements->allows($workspaceId, Entitlements::FEATURE)) {
            throw new EntitlementException('Documents are not part of this workspace\'s plan.', 'feature_off');
        }

        $this->assertShareable($document, $clientRef);

        if ($document->shared_client_ref === $clientRef) {
            return;
        }

        $document->forceFill(['shared_client_ref' => $clientRef, 'shared_at' => Carbon::now(), 'shared_by' => ModelId::of($actor)])->save();
        $this->log->record($workspaceId, $document->id, AccessLogger::CLIENT_SHARE, ModelId::of($actor), $ip);
    }

    public function unshare(string $workspaceId, string $documentId, string $clientRef, User $actor, ?string $ip = null): void
    {
        $document = $this->editable($workspaceId, $documentId, $actor);

        if ($document->shared_client_ref !== $clientRef) {
            return;
        }

        $document->forceFill(['shared_client_ref' => null, 'shared_at' => null, 'shared_by' => null])->save();
        $this->log->record($workspaceId, $document->id, AccessLogger::CLIENT_UNSHARE, ModelId::of($actor), $ip);
    }

    public function folderClientRef(string $workspaceId, string $documentId): ?string
    {
        $document = $this->find($workspaceId, $documentId);

        return $document === null ? null : $this->access->clientRefOf($document);
    }

    private function assertShareable(Document $document, string $clientRef): void
    {
        if ($clientRef === '') {
            throw new ClientShareRefused(ClientShareRefused::NO_CLIENT);
        }

        $folderRef = $this->access->clientRefOf($document);

        if ($folderRef !== null && $folderRef !== $clientRef) {
            throw new ClientShareRefused(ClientShareRefused::OTHER_CLIENT);
        }

        if ($this->held->among($document->workspace_id, [$document->id]) !== []) {
            throw new ClientShareRefused(ClientShareRefused::HELD);
        }
    }

    private function editable(string $workspaceId, string $documentId, User $actor): Document
    {
        $document = $this->find($workspaceId, $documentId) ?? throw new NotFoundHttpException('Not found.');
        $this->access->authorize($actor, $document, AssignmentPermission::Edit);

        return $document;
    }

    private function find(string $workspaceId, string $documentId): ?Document
    {
        return Document::acrossAllWorkspaces()->where('workspace_id', $workspaceId)->whereKey($documentId)->first();
    }
}
