<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Illuminate\Database\Eloquent\Collection;
use Magna\Dms\Contracts\ClientDocuments;
use Magna\Dms\Contracts\Entitlements;
use Magna\Dms\Models\Document;
use Magna\Dms\Models\DocumentVersion;
use Magna\Dms\Support\SharedDocument;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The default {@see ClientDocuments}. Listing and download pass through the same gate. */
final class SharedClientDocuments implements ClientDocuments
{
    public function __construct(
        private readonly DocumentAccess $access,
        private readonly Entitlements $entitlements,
        private readonly HeldDocuments $held,
        private readonly DocumentStorage $storage,
        private readonly AccessLogger $log,
    ) {}

    public function sharedWith(string $workspaceId, string $clientRef): array
    {
        $shared = [];

        foreach ($this->visible($workspaceId, $clientRef) as $document) {
            $version = $this->versionOf($document);

            if ($version !== null) {
                $shared[] = new SharedDocument($document->id, $document->title, $document->document_type, $version->file_name, $version->mime_type, $version->file_size, $document->shared_at);
            }
        }

        return $shared;
    }

    public function download(string $workspaceId, string $clientRef, string $documentId, ?string $ip = null): ?StreamedResponse
    {
        $document = $this->visible($workspaceId, $clientRef, $documentId)->first();
        $version = $document === null ? null : $this->versionOf($document);

        if ($version === null || ! $this->storage->disk()->exists($version->storage_path)) {
            return null;
        }

        $this->log->record($workspaceId, $version->document_id, AccessLogger::CLIENT_DOWNLOAD, null, $ip);

        return $this->storage->disk()->download($version->storage_path, $version->file_name);
    }

    /** @return Collection<int, Document> */
    private function visible(string $workspaceId, string $clientRef, ?string $documentId = null): Collection
    {
        if ($clientRef === '' || ! $this->entitlements->allows($workspaceId, Entitlements::FEATURE)) {
            return new Collection;
        }

        $documents = Document::acrossAllWorkspaces()
            ->where('workspace_id', $workspaceId)
            ->where('shared_client_ref', $clientRef)
            ->when($documentId !== null, fn ($query) => $query->whereKey($documentId))
            ->orderByDesc('shared_at')
            ->orderByDesc('id')
            ->get();

        $held = $this->held->among($workspaceId, array_values(array_map(static fn (Document $d): string => $d->id, $documents->all())));

        // A document moved into another client's folder after it was shared is
        // that client's now, and the old share no longer stands.
        return $documents->filter(fn (Document $document): bool => ! in_array($document->id, $held, true)
            && in_array($this->access->clientRefOf($document), [null, $clientRef], true))->values();
    }

    private function versionOf(Document $document): ?DocumentVersion
    {
        return DocumentVersion::acrossAllWorkspaces()
            ->where('workspace_id', $document->workspace_id)
            ->where('document_id', $document->id)
            ->find($document->current_version_id);
    }
}
