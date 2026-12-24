<?php

declare(strict_types=1);

namespace Magna\Dms\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Magna\Dms\Models\Document;

/**
 * Fired once per expiry date by `dms:expiry-scan` when a document's
 * `expires_at` falls inside the scan window. The DMS notifies nobody itself;
 * a host listens and tells whoever it likes.
 */
final class DocumentExpiring
{
    use Dispatchable;

    public function __construct(
        public readonly Document $document,
        public readonly int $daysLeft,
    ) {}
}
