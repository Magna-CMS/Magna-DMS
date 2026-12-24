<?php

declare(strict_types=1);

namespace Magna\Dms\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Magna\Dms\Tenancy\BelongsToWorkspace;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string|null $parent_id
 * @property string $name
 * @property string|null $system_key
 * @property string|null $created_by
 * @property string|null $client_ref
 * @property string|null $client_name
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Folder extends Model
{
    use BelongsToWorkspace;
    use HasUlids;

    protected $table = 'dms_folders';

    protected $fillable = ['workspace_id', 'parent_id', 'name', 'system_key', 'created_by', 'client_ref', 'client_name'];

    /** @return BelongsTo<Folder, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<Folder, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** @return HasMany<Document, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }
}
