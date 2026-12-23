<?php

declare(strict_types=1);

namespace Magna\Dms\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Magna\Dms\Tenancy\BelongsToWorkspace;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $folder_id
 * @property string $title
 * @property string|null $description
 * @property string $document_type
 * @property string|null $current_version_id
 * @property string|null $uploaded_by
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Document extends Model
{
    use BelongsToWorkspace;
    use HasUlids;
    use SoftDeletes;

    protected $table = 'dms_documents';

    protected $fillable = [
        'workspace_id',
        'folder_id',
        'title',
        'description',
        'document_type',
        'current_version_id',
        'uploaded_by',
    ];

    /** @return BelongsTo<Folder, $this> */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    /** @return HasMany<DocumentVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class);
    }

    /** @return BelongsTo<DocumentVersion, $this> */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class, 'current_version_id');
    }
}
