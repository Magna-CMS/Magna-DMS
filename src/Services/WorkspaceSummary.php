<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Illuminate\Database\Eloquent\Builder;
use Magna\Dms\Contracts\Entitlements;
use Magna\Dms\Entitlements\UsageReport;
use Magna\Dms\Models\AccessLogEntry;
use Magna\Dms\Models\Comment;
use Magna\Dms\Models\Document;
use Magna\Users\User;

/**
 * Everything the app's first card needs, in one read: counts, quota meter,
 * what expires soon, who did what lately and the latest comments. All of it is
 * cut down to what the caller may see, so a member's numbers are their own
 * corner of the workspace and the quota is the workspace's.
 *
 * @phpstan-type Summary array{
 *     workspace_id: string,
 *     counts: array{clients: int, folders: int, documents: int},
 *     storage: array{files: int, files_limit: int|null, bytes: int, bytes_limit: int|null},
 *     expiring_soon: list<array<string, mixed>>,
 *     recent_activity: list<array<string, mixed>>,
 *     recent_comments: list<array<string, mixed>>
 * }
 */
final class WorkspaceSummary
{
    public const EXPIRY_DAYS = 30;

    public function __construct(
        private readonly Visibility $visibility,
        private readonly ExpiringItems $expiring,
        private readonly UsageReport $usage,
        private readonly Entitlements $entitlements,
        private readonly UserNames $names,
    ) {}

    /** @return Summary */
    public function for(User $user, string $workspaceId): array
    {
        $visible = $this->visibility->for($user, $workspaceId);
        $used = $this->usage->forWorkspace($workspaceId);
        $storageMb = $this->entitlements->limit($workspaceId, Entitlements::LIMIT_STORAGE_MB);
        $documentIds = $this->visibility->documents($visible)->select('id');

        return [
            'workspace_id' => $workspaceId,
            'counts' => [
                'clients' => $this->visibility->folders($visible)->whereNull('parent_id')->whereNotNull('client_ref')->count(),
                'folders' => $this->visibility->folders($visible)->count(),
                'documents' => $this->visibility->documents($visible)->count(),
            ],
            'storage' => [
                'files' => $used['files'],
                'files_limit' => $this->entitlements->limit($workspaceId, Entitlements::LIMIT_FILES),
                'bytes' => $used['storage_bytes'],
                'bytes_limit' => $storageMb === null ? null : $storageMb * 1024 * 1024,
            ],
            'expiring_soon' => $this->expiring->within($visible, self::EXPIRY_DAYS, 5),
            'recent_activity' => $this->activity($workspaceId, $documentIds, $visible->all),
            'recent_comments' => $this->comments($workspaceId, $documentIds, $visible->all),
        ];
    }

    /**
     * @param  Builder<Document>  $documentIds
     * @return list<array<string, mixed>>
     */
    private function activity(string $workspaceId, $documentIds, bool $all): array
    {
        $entries = AccessLogEntry::acrossAllWorkspaces()
            ->where('workspace_id', $workspaceId)
            ->where('action', '!=', AccessLogger::VIEW)
            ->when(! $all, static fn ($q) => $q->whereIn('document_id', $documentIds))
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        $titles = Document::acrossAllWorkspaces()->withTrashed()->whereIn('id', $entries->pluck('document_id')->filter()->all())->pluck('title', 'id')->all();
        $people = $this->names->for($entries->pluck('user_id')->all());

        return array_values($entries->map(static fn (AccessLogEntry $e): array => [
            'action' => $e->action,
            'document_id' => $e->document_id,
            'document_title' => $e->document_id === null ? null : ($titles[$e->document_id] ?? null),
            'user_id' => $e->user_id,
            'user_name' => $e->user_id === null ? null : ($people[$e->user_id] ?? null),
            'at' => $e->created_at?->toIso8601String(),
        ])->all());
    }

    /**
     * @param  Builder<Document>  $documentIds
     * @return list<array<string, mixed>>
     */
    private function comments(string $workspaceId, $documentIds, bool $all): array
    {
        $comments = Comment::acrossAllWorkspaces()
            ->where('workspace_id', $workspaceId)
            ->when(! $all, static fn ($q) => $q->whereIn('document_id', $documentIds))
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();

        $titles = Document::acrossAllWorkspaces()->withTrashed()->whereIn('id', $comments->pluck('document_id')->all())->pluck('title', 'id')->all();
        $people = $this->names->for($comments->pluck('user_id')->all());

        return array_values($comments->map(static fn (Comment $c): array => [
            'id' => $c->id,
            'document_id' => $c->document_id,
            'document_title' => $titles[$c->document_id] ?? null,
            'user_id' => $c->user_id,
            'user_name' => $c->user_id === null ? null : ($people[$c->user_id] ?? null),
            'excerpt' => mb_substr($c->body, 0, 140),
            'at' => $c->created_at?->toIso8601String(),
        ])->all());
    }
}
