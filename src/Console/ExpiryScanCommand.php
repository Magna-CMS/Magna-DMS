<?php

declare(strict_types=1);

namespace Magna\Dms\Console;

use Illuminate\Console\Command;
use Magna\Dms\Services\ExpiryScanner;

/** Announces documents and grants that end soon. Schedule it daily from the host. */
final class ExpiryScanCommand extends Command
{
    protected $signature = 'dms:expiry-scan {--days=14 : How far ahead to look}';

    protected $description = 'Fire DocumentExpiring and GrantExpiring for items ending within the window';

    public function handle(ExpiryScanner $scanner): int
    {
        $days = max(0, (int) $this->option('days'));
        $found = $scanner->scan($days);

        $this->info("Announced {$found['documents']} document(s) and {$found['grants']} grant(s) ending within {$days} day(s).");

        return self::SUCCESS;
    }
}
