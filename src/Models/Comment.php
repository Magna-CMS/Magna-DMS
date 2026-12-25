<?php

declare(strict_types=1);

namespace Magna\Dms\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Magna\Dms\Tenancy\BelongsToWorkspace;
use Magna\Users\User;

/**
 * A staff note on a document or on a folder.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string|null $document_id
 * @property string|null $folder_id
 * @property string|null $user_id
 * @property string $body
 * @property list<string>|null $mentions
 * @property Carbon|null $edited_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Comment extends Model
{
    use BelongsToWorkspace;
    use HasUlids;

    protected $table = 'dms_comments';

    protected $fillable = ['workspace_id', 'document_id', 'folder_id', 'user_id', 'body', 'mentions', 'edited_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            // Ids, not names: people get renamed, so the text is display and
            // this is what a mention points at.
            'mentions' => 'array',
            'edited_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
