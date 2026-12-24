<?php

declare(strict_types=1);

namespace Magna\Dms\Media;

use Illuminate\Database\Eloquent\Builder;
use Magna\Contracts\MediaSource;
use Magna\Contracts\MediaSourceItem;
use Magna\Dms\Models\DocumentVersion;

/**
 * Document revisions, declared to the media library.
 *
 * Every version ever uploaded is kept on a private disk and reached only
 * through the plugin's own authorised download route, so the library gets the
 * inventory (names, sizes, owning version) and never the files themselves.
 * Reads go through {@see DocumentVersion}, whose workspace scope limits the
 * listing to the workspace the viewer belongs to.
 */
final class DocumentsMediaSource implements MediaSource
{
    public function key(): string
    {
        return 'magna.dms.documents';
    }

    public function label(): string
    {
        return 'Workspace documents';
    }

    public function permission(): string
    {
        return 'dms.usage.view';
    }

    public function isConfidential(): bool
    {
        return true;
    }

    public function count(): int
    {
        return DocumentVersion::query()->count();
    }

    /**
     * @return list<MediaSourceItem>
     */
    public function items(int $page, int $perPage, string $search = ''): array
    {
        return array_values(DocumentVersion::query()
            ->when($search !== '', fn (Builder $query) => $query->where(
                'file_name',
                'like',
                '%'.addcslashes($search, '\\%_').'%',
            ))
            ->latest()
            ->forPage($page, $perPage)
            ->get()
            ->map(fn (DocumentVersion $version): MediaSourceItem => new MediaSourceItem(
                id: $version->id,
                name: $version->file_name,
                mimeType: $version->mime_type,
                sizeBytes: $version->file_size,
                uploadedAt: $version->created_at,
                ownerLabel: 'Version '.$version->version_number,
            ))
            ->all());
    }
}
