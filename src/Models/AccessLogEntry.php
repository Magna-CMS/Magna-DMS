<?php

declare(strict_types=1);

namespace Magna\Dms\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Magna\Dms\Tenancy\BelongsToWorkspace;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string|null $document_id
 * @property string|null $user_id
 * @property string $action
 * @property string|null $ip_address
 * @property Carbon|null $created_at
 */
class AccessLogEntry extends Model
{
    use BelongsToWorkspace;
    use HasUlids;

    protected $table = 'dms_access_log';

    public $timestamps = false;

    protected $fillable = ['workspace_id', 'document_id', 'user_id', 'action', 'ip_address', 'created_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
