<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Illuminate\Contracts\Container\Container;
use Magna\Dms\Contracts\WithholdsDocuments;

/** Asks the host, when it has anything to say, which documents are held. */
final class HeldDocuments
{
    public function __construct(private readonly Container $app) {}

    /**
     * @param  list<string>  $documentIds
     * @return list<string>
     */
    public function among(string $workspaceId, array $documentIds): array
    {
        if ($documentIds === [] || ! $this->app->bound(WithholdsDocuments::class)) {
            return [];
        }

        return $this->app->make(WithholdsDocuments::class)->withheld($workspaceId, $documentIds);
    }
}
