<?php

declare(strict_types=1);

namespace Magna\Dms\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Magna\Dms\Models\Comment;
use Magna\Dms\Models\Folder;

/**
 * The folder twin of {@see CommentPosted}: fired after a comment on a folder is
 * saved, and again for each edit that names new people. `$mentioned` holds
 * workspace member ids, never the author.
 */
final class FolderCommentPosted
{
    use Dispatchable;

    /** @param  list<string>  $mentioned  member ids newly named by this save */
    public function __construct(
        public readonly Comment $comment,
        public readonly Folder $folder,
        public readonly array $mentioned,
    ) {}
}
