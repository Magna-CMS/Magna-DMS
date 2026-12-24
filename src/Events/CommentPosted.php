<?php

declare(strict_types=1);

namespace Magna\Dms\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Magna\Dms\Models\Comment;
use Magna\Dms\Models\Document;

/**
 * Fired after a comment is saved and again for each edit that names new
 * people. The DMS sends no notifications itself; a host listens and delivers
 * to `$mentioned` (workspace member ids, never the author) however it likes.
 */
final class CommentPosted
{
    use Dispatchable;

    /** @param  list<string>  $mentioned  member ids newly named by this save */
    public function __construct(
        public readonly Comment $comment,
        public readonly Document $document,
        public readonly array $mentioned,
    ) {}
}
