<?php

declare(strict_types=1);

namespace Magna\Dms\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A workspace-level entitlement: plans-as-data. Not workspace-scoped on purpose —
 * it is read by the ops admin and the entitlement gate, never by tenants.
 *
 * @property string $workspace_id
 * @property bool $enabled
 * @property int|null $storage_mb
 * @property int|null $files
 * @property list<string>|null $features
 * @property string|null $note
 * @property string|null $granted_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class QuotaGrant extends Model
{
    protected $table = 'dms_quota_grants';

    protected $primaryKey = 'workspace_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['workspace_id', 'enabled', 'storage_mb', 'files', 'features', 'note', 'granted_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'storage_mb' => 'integer',
            'files' => 'integer',
            'features' => 'array',
        ];
    }
}
