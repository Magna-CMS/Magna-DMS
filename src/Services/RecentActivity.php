<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Illuminate\Database\Eloquent\Builder;
use Magna\Dms\Models\AccessLogEntry;
use Magna\Dms\Models\Document;

/** The latest changes to documents, newest first; plain views are not news. */
final class RecentActivity
{
    private const LIMIT = 10;

    public function __construct(private readonly UserNames $names) {}

    /**
     * @param  Builder<Document>|null  $documentIds  the documents in view; null = the whole workspace
     * @return list<array{action: string, document_id: string|null, document_title: string|null, user_id: string|null, user_name: string|null, at: string|null}>
     */
    public function for(string $workspaceId, ?Builder $documentIds): array
    {
        $entries = AccessLogEntry::acrossAllWorkspaces()
            ->where('workspace_id', $workspaceId)
            ->where('action', '!=', AccessLogger::VIEW)
            ->when($documentIds !== null, static fn ($q) => $q->whereIn('document_id', $documentIds))
            ->orderByDesc('created_at')
            ->limit(self::LIMIT)
            ->get();

        $titles = Document::acrossAllWorkspaces()->withTrashed()->whereIn('id', $entries->pluck('document_id')->filter()->all())->pluck('title', 'id')->all();
        $people = $this->names->for($entries->pluck('user_id')->all());

        return array_values($entries->map(static fn (AccessLogEntry $e): array => [
            'action' => $e->action,
            'document_id' => $e->document_id,
            'document_title' => is_string($title = $titles[$e->document_id] ?? null) ? $title : null,
            'user_id' => $e->user_id,
            'user_name' => $e->user_id === null ? null : ($people[$e->user_id] ?? null),
            'at' => $e->created_at?->toIso8601String(),
        ])->all());
    }
}
