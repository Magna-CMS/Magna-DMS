<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Everything that touches the document disk.
 *
 * Files sit on a private disk under a per-workspace path and are never publicly
 * reachable: the only way out is the download controller, which checks access
 * and writes an access-log entry first.
 */
final class DocumentStorage
{
    public function disk(): Filesystem
    {
        return Storage::disk($this->diskName());
    }

    public function diskName(): string
    {
        $disk = config('dms.disk', 'magna_dms');

        return is_string($disk) ? $disk : 'magna_dms';
    }

    /**
     * Stores the upload and returns what the version row needs.
     *
     * @return array{path: string, name: string, size: int, mime: string, sha256: string}
     */
    public function store(UploadedFile $file, string $workspaceId): array
    {
        // Hash before storing: the temporary file is moved away by putFile().
        $sha256 = (string) hash_file('sha256', $file->getRealPath());

        $path = $this->disk()->putFile('workspaces/'.$workspaceId, $file);

        if ($path === false) {
            throw new \RuntimeException('Failed to store the uploaded document.');
        }

        // Client-supplied labels, cut to the columns' width: a multipart part
        // can declare a 500-character filename and "Data too long" would
        // arrive as a 500 after the file already landed on disk.
        return [
            'path' => $path,
            'name' => Str::limit($file->getClientOriginalName(), 255, ''),
            'size' => $file->getSize() !== false ? $file->getSize() : 0,
            'mime' => Str::limit($file->getClientMimeType(), 150, ''),
            'sha256' => $sha256,
        ];
    }

    public function delete(string $path): void
    {
        $this->disk()->delete($path);
    }
}
