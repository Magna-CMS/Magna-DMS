<?php

declare(strict_types=1);

namespace Magna\Dms\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Magna\Dms\Tenancy\BelongsToWorkspace;

/**
 * One stored file behind a document. Re-uploading adds a version rather than
 * overwriting, so an earlier revision is never lost.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $document_id
 * @property int $version_number
 * @property string $storage_path
 * @property string $file_name
 * @property int $file_size
 * @property string $mime_type
 * @property string $sha256
 * @property string|null $change_summary
 * @property string|null $uploaded_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class DocumentVersion extends Model
{
    use BelongsToWorkspace;
    use HasUlids;

    protected $table = 'dms_document_versions';

    protected $fillable = [
        'workspace_id',
        'document_id',
        'version_number',
        'storage_path',
        'file_name',
        'file_size',
        'mime_type',
        'sha256',
        'change_summary',
        'uploaded_by',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'file_size' => 'integer',
        ];
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
