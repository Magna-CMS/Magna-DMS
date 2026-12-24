<?php

declare(strict_types=1);

namespace Magna\Dms\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Magna\Dms\Support\AssignableType;
use Magna\Dms\Support\AssignmentPermission;
use Magna\Dms\Tenancy\BelongsToWorkspace;

/**
 * One person given access to one folder or document.
 *
 * @property string $id
 * @property string $workspace_id
 * @property AssignableType $assignable_type
 * @property string $assignable_id
 * @property string $user_id
 * @property AssignmentPermission $permission
 * @property string|null $assigned_by
 * @property Carbon|null $expires_at
 * @property Carbon|null $expiry_notified_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Assignment extends Model
{
    use BelongsToWorkspace;
    use HasUlids;

    protected $table = 'dms_assignments';

    protected static function booted(): void
    {
        // A new end date is a new expiry: the host should hear of it again.
        static::saving(static function (self $assignment): void {
            if ($assignment->isDirty('expires_at') && ! $assignment->isDirty('expiry_notified_at')) {
                $assignment->expiry_notified_at = null;
            }
        });
    }

    protected $fillable = [
        'workspace_id',
        'assignable_type',
        'assignable_id',
        'user_id',
        'permission',
        'assigned_by',
        'expires_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'assignable_type' => AssignableType::class,
            'permission' => AssignmentPermission::class,
            'expires_at' => 'datetime',
            'expiry_notified_at' => 'datetime',
        ];
    }
}
