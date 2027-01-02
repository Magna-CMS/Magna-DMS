<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Magna\Dms\Contracts\ManagedFolderStorage;
use Magna\Dms\Models\Document;
use Magna\Dms\Models\Folder;
use Magna\Dms\Support\FolderPath;
use Magna\Dms\Support\FolderSegment;
use Magna\Dms\Support\StoredFile;

/**
 * Default {@see ManagedFolderStorage}: system folders keyed by stable ids, files
 * stored through {@see DocumentService} so quota and logging are shared with the
 * HTTP API.
 */
final class ManagedFolders implements ManagedFolderStorage
{
    public function __construct(
        private readonly DocumentService $documents,
        private readonly DocumentDeletionService $deletions,
    ) {}

    public function folderFor(FolderPath $path): string
    {
        $parentId = null;
        $keys = [];

        foreach ($path->segments as $segment) {
            $keys[] = rawurlencode($segment->key);
            $parentId = $this->systemFolder($path->workspaceId, $this->systemKey($keys), $segment, $parentId)->id;
        }

        return (string) $parentId;
    }

    public function store(FolderPath $path, UploadedFile $file, ?string $uploadedBy = null, ?string $ip = null): StoredFile
    {
        $folderId = $this->folderFor($path);
        $folder = Folder::acrossAllWorkspaces()->findOrFail($folderId);

        $document = $this->documents->upload($folder, $file, null, null, $uploadedBy, $ip);
        $version = $document->currentVersion()->withoutGlobalScopes()->firstOrFail();

        return new StoredFile($document->id, $version->id, $folderId, $version->file_name, $version->file_size, $version->sha256);
    }

    public function discard(string $workspaceId, string $documentId): void
    {
        $document = Document::acrossAllWorkspaces()
            ->withTrashed()
            ->where('workspace_id', $workspaceId)
            ->whereKey($documentId)
            ->first();

        if ($document instanceof Document) {
            $this->deletions->purge($document, null, null);
        }
    }

    /** @param  list<string>  $keys */
    private function systemKey(array $keys): string
    {
        $key = implode('/', $keys);

        return strlen($key) > 150 ? 'h:'.hash('sha256', $key) : $key;
    }

    private function systemFolder(string $workspaceId, string $key, FolderSegment $segment, ?string $parentId): Folder
    {
        $lookup = ['workspace_id' => $workspaceId, 'system_key' => $key];
        $existing = Folder::acrossAllWorkspaces()->where($lookup)->first();

        if ($existing instanceof Folder) {
            if ($segment->clientRef !== null && $existing->client_ref === null) {
                $existing->forceFill(['client_ref' => $segment->clientRef])->save();
            }

            return $existing;
        }

        try {
            return Folder::acrossAllWorkspaces()->create($lookup + [
                'parent_id' => $parentId,
                'name' => Str::limit($segment->name, 200, ''),
                'client_ref' => $segment->clientRef,
            ]);
        } catch (QueryException $exception) {
            // Lost a race against a parallel upload creating the same folder.
            $winner = Folder::acrossAllWorkspaces()->where($lookup)->first();

            if ($winner instanceof Folder) {
                return $winner;
            }

            throw $exception;
        }
    }
}
