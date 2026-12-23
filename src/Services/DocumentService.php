<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Magna\Dms\Entitlements\QuotaGuard;
use Magna\Dms\Models\Document;
use Magna\Dms\Models\DocumentVersion;
use Magna\Dms\Models\Folder;

/**
 * Creating documents and adding versions to them. Every byte stored passes the
 * quota guard first.
 */
final class DocumentService
{
    public function __construct(
        private readonly DocumentStorage $storage,
        private readonly AccessLogger $log,
        private readonly QuotaGuard $quota,
    ) {}

    public function upload(
        Folder $folder,
        UploadedFile $file,
        ?string $title,
        ?string $description,
        ?string $actorId,
        ?string $ip,
    ): Document {
        $this->quota->assertCanStore($folder->workspace_id, (int) $file->getSize(), true);

        $document = DB::transaction(function () use ($folder, $file, $title, $description, $actorId): Document {
            $document = new Document;
            $document->workspace_id = $folder->workspace_id;
            $document->folder_id = $folder->id;
            $document->title = $this->title($title, $file);
            $document->description = $description;
            $document->document_type = $this->documentType($file);
            $document->uploaded_by = $actorId;
            $document->save();

            $version = $this->storeVersion($document, $file, 1, null, $actorId);

            $document->current_version_id = $version->id;
            $document->save();

            return $document;
        });

        $this->log->record($document->workspace_id, $document->id, AccessLogger::UPLOAD, $actorId, $ip);

        return $document;
    }

    public function addVersion(
        Document $document,
        UploadedFile $file,
        ?string $changeSummary,
        ?string $actorId,
        ?string $ip,
    ): DocumentVersion {
        $this->quota->assertCanStore($document->workspace_id, (int) $file->getSize(), false);

        $version = DB::transaction(function () use ($document, $file, $changeSummary, $actorId): DocumentVersion {
            $highest = DocumentVersion::acrossAllWorkspaces()->where('document_id', $document->id)->max('version_number');
            $next = (is_numeric($highest) ? (int) $highest : 0) + 1;

            $version = $this->storeVersion($document, $file, $next, $changeSummary, $actorId);

            $document->current_version_id = $version->id;
            $document->save();

            return $version;
        });

        $this->log->record($document->workspace_id, $document->id, AccessLogger::VERSION, $actorId, $ip);

        return $version;
    }

    private function storeVersion(
        Document $document,
        UploadedFile $file,
        int $versionNumber,
        ?string $changeSummary,
        ?string $actorId,
    ): DocumentVersion {
        $stored = $this->storage->store($file, $document->workspace_id);

        // The file lands on disk before the row exists, and the row is inside
        // the caller's transaction: a failure past this point rolls the DB back
        // and would leave the bytes behind, so the disk write is undone by hand.
        try {
            return DocumentVersion::acrossAllWorkspaces()->create([
                'workspace_id' => $document->workspace_id,
                'document_id' => $document->id,
                'version_number' => $versionNumber,
                'storage_path' => $stored['path'],
                'file_name' => $stored['name'],
                'file_size' => $stored['size'],
                'mime_type' => $stored['mime'],
                'sha256' => $stored['sha256'],
                'change_summary' => $changeSummary,
                'uploaded_by' => $actorId,
            ]);
        } catch (\Throwable $exception) {
            $this->storage->delete($stored['path']);

            throw $exception;
        }
    }

    private function title(?string $title, UploadedFile $file): string
    {
        if ($title !== null && $title !== '') {
            return $title;
        }

        return Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 250, '');
    }

    /** Coarse type for a client's file icon. */
    private function documentType(UploadedFile $file): string
    {
        $extension = Str::lower($file->getClientOriginalExtension());

        return match (true) {
            $extension === 'pdf' => 'pdf',
            in_array($extension, ['doc', 'docx', 'rtf', 'odt'], true) => 'word',
            in_array($extension, ['xls', 'xlsx', 'csv', 'ods'], true) => 'excel',
            in_array($extension, ['ppt', 'pptx', 'odp'], true) => 'ppt',
            in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'heic'], true) => 'image',
            in_array($extension, ['zip', 'rar', '7z'], true) => 'zip',
            default => 'other',
        };
    }
}
