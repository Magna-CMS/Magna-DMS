<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Illuminate\Support\Facades\DB;
use Magna\Dms\Models\Assignment;
use Magna\Dms\Models\Comment;
use Magna\Dms\Models\Document;
use Magna\Dms\Models\DocumentVersion;

/**
 * Soft delete, restore and permanent purge. A purge removes the stored bytes,
 * so it is the only action here that frees quota.
 */
final class DocumentDeletionService
{
    public function __construct(
        private readonly DocumentStorage $storage,
        private readonly AccessLogger $log,
    ) {}

    public function delete(Document $document, ?string $actorId, ?string $ip): void
    {
        $document->delete();
        $this->log->record($document->workspace_id, $document->id, AccessLogger::DELETE, $actorId, $ip);
    }

    public function restore(Document $document, ?string $actorId, ?string $ip): void
    {
        $document->restore();
        $this->log->record($document->workspace_id, $document->id, AccessLogger::RESTORE, $actorId, $ip);
    }

    public function purge(Document $document, ?string $actorId, ?string $ip): void
    {
        $versions = DocumentVersion::acrossAllWorkspaces()->where('document_id', $document->id)->get();

        DB::transaction(function () use ($document): void {
            DocumentVersion::acrossAllWorkspaces()->where('document_id', $document->id)->delete();
            Assignment::acrossAllWorkspaces()
                ->where('assignable_type', 'document')
                ->where('assignable_id', $document->id)
                ->delete();
            Comment::acrossAllWorkspaces()->where('document_id', $document->id)->delete();
            $document->forceDelete();
        });

        // Bytes go after the commit: a rolled-back purge must not lose files.
        foreach ($versions as $version) {
            $this->storage->delete($version->storage_path);
        }

        $this->log->record($document->workspace_id, $document->id, AccessLogger::PURGE, $actorId, $ip);
    }
}
