<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Illuminate\Support\Carbon;
use Magna\Dms\Events\DocumentExpiring;
use Magna\Dms\Events\GrantExpiring;
use Magna\Dms\Models\Assignment;
use Magna\Dms\Models\Document;

/**
 * Finds documents and grants that end within a window and tells the host once
 * each, by event. Each row remembers it was announced; a new end date resets
 * that, so an extended agreement is announced again for its new date.
 */
final class ExpiryScanner
{
    /** @return array{documents: int, grants: int} */
    public function scan(int $days): array
    {
        $now = Carbon::now();
        $until = $now->copy()->addDays($days);
        $documents = 0;
        $grants = 0;

        Document::acrossAllWorkspaces()
            ->whereNotNull('expires_at')
            ->whereNull('expiry_notified_at')
            ->whereDate('expires_at', '>=', $now->toDateString())
            ->whereDate('expires_at', '<=', $until->toDateString())
            ->each(function (Document $document) use ($now, &$documents): void {
                $document->forceFill(['expiry_notified_at' => $now])->saveQuietly();
                DocumentExpiring::dispatch($document, $this->daysUntil($now, $document->expires_at));
                $documents++;
            });

        Assignment::acrossAllWorkspaces()
            ->whereNotNull('expires_at')
            ->whereNull('expiry_notified_at')
            ->where('expires_at', '>', $now)
            ->where('expires_at', '<=', $until)
            ->each(function (Assignment $grant) use ($now, &$grants): void {
                $grant->forceFill(['expiry_notified_at' => $now])->saveQuietly();
                GrantExpiring::dispatch($grant, $this->daysUntil($now, $grant->expires_at));
                $grants++;
            });

        return ['documents' => $documents, 'grants' => $grants];
    }

    private function daysUntil(Carbon $now, ?Carbon $end): int
    {
        return $end === null ? 0 : max(0, (int) $now->copy()->startOfDay()->diffInDays($end->copy()->startOfDay(), false));
    }
}
