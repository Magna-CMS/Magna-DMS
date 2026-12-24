<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Magna\Dms\Models\Document;
use Magna\Dms\Models\DocumentVersion;
use Magna\Dms\Models\Folder;

/**
 * Admin report for one workspace: where the storage sits per client and what
 * has been happening. Owner and admin only, so it reads the whole workspace.
 */
final class WorkspaceReport
{
    public function __construct(private readonly FolderTree $tree) {}

    /**
     * @return array{
     *     storage_by_client: list<array{client_ref: string|null, name: string, folder_id: string, documents: int, bytes: int}>,
     *     activity: array{days: int, total: int, by_action: array<string, int>, by_day: list<array{date: string, count: int}>}
     * }
     */
    public function for(string $workspaceId, int $days): array
    {
        return [
            'storage_by_client' => $this->storage($workspaceId),
            'activity' => $this->activity($workspaceId, $days),
        ];
    }

    /** @return list<array{client_ref: string|null, name: string, folder_id: string, documents: int, bytes: int}> */
    private function storage(string $workspaceId): array
    {
        $rows = [];

        $roots = Folder::acrossAllWorkspaces()->where('workspace_id', $workspaceId)->whereNull('parent_id')->orderBy('name')->get();

        foreach ($roots as $root) {
            $folderIds = $this->tree->withDescendants($workspaceId, [$root->id]);
            $documents = Document::acrossAllWorkspaces()->withTrashed()->where('workspace_id', $workspaceId)->whereIn('folder_id', $folderIds);

            $rows[] = [
                'client_ref' => $root->client_ref,
                'name' => $root->client_name ?? $root->name,
                'folder_id' => $root->id,
                'documents' => (clone $documents)->whereNull('deleted_at')->count(),
                'bytes' => (int) DocumentVersion::acrossAllWorkspaces()->where('workspace_id', $workspaceId)->whereIn('document_id', (clone $documents)->select('id'))->sum('file_size'),
            ];
        }

        usort($rows, static fn (array $a, array $b): int => $b['bytes'] <=> $a['bytes']);

        return $rows;
    }

    /** @return array{days: int, total: int, by_action: array<string, int>, by_day: list<array{date: string, count: int}>} */
    private function activity(string $workspaceId, int $days): array
    {
        $since = Carbon::now()->subDays($days);

        $base = DB::table('dms_access_log')->where('workspace_id', $workspaceId)->where('created_at', '>=', $since);

        $byAction = [];

        foreach ((clone $base)->selectRaw('action as k, count(*) as total')->groupBy('action')->get() as $row) {
            $byAction[(string) $row->k] = (int) $row->total;
        }

        $byDay = [];

        foreach ((clone $base)->selectRaw('date(created_at) as k, count(*) as total')->groupBy('k')->orderBy('k')->get() as $row) {
            $byDay[] = ['date' => (string) $row->k, 'count' => (int) $row->total];
        }

        return ['days' => $days, 'total' => array_sum($byAction), 'by_action' => $byAction, 'by_day' => $byDay];
    }
}
