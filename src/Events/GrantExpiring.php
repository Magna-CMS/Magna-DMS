<?php

declare(strict_types=1);

namespace Magna\Dms\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Magna\Dms\Models\Assignment;

/**
 * Fired once per end date by `dms:expiry-scan` when a time-limited grant is
 * about to lapse. `$grant->user_id` is the person who will lose access and
 * `$grant->assigned_by` the person who gave it.
 */
final class GrantExpiring
{
    use Dispatchable;

    public function __construct(
        public readonly Assignment $grant,
        public readonly int $daysLeft,
    ) {}
}
