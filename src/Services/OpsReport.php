<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Illuminate\Support\Facades\DB;
use Magna\Dms\Models\Document;
use Magna\Dms\Models\DocumentVersion;
use Magna\Dms\Models\QuotaGrant;
use Magna\Dms\Models\Workspace;

/**
 * Read model for the Filament ops admin: per-workspace storage and file counts,
 * and the latest uploads across workspaces. Trusted server-side reads, so every
 * query is deliberately unscoped.
 */
final class OpsReport
{
    /**
     * @return list<array{workspace_id: string, name: string, files: int, storage_bytes: int, granted: bool}>
     */
    public function workspaces(): array
    {
        $files = $this->totals(
            DB::table('dms_documents')->whereNull('deleted_at')->selectRaw('workspace_id as k, count(*) as total')->groupBy('workspace_id')->get()
        );
        $bytes = $this->totals(
            DB::table('dms_document_versions')->selectRaw('workspace_id as k, sum(file_size) as total')->groupBy('workspace_id')->get()
        );
        $granted = array_map(
            static fn (QuotaGrant $grant): string => $grant->workspace_id,
            QuotaGrant::query()->get()->all()
        );

        $ids = array_values(array_unique([...array_keys($files), ...array_keys($bytes), ...$granted]));
        $names = $this->names($ids);

        $rows = [];

        foreach ($ids as $id) {
            $rows[] = [
                'workspace_id' => $id,
                'name' => $names[$id] ?? $id,
                'files' => $files[$id] ?? 0,
                'storage_bytes' => $bytes[$id] ?? 0,
                'granted' => in_array($id, $granted, true),
            ];
        }

        usort($rows, static fn (array $a, array $b): int => $b['storage_bytes'] <=> $a['storage_bytes']);

        return $rows;
    }

    /**
     * @return list<array{workspace: string, document: string, file_name: string, size: int, at: string}>
     */
    public function recentUploads(int $limit = 25): array
    {
        $versions = DocumentVersion::acrossAllWorkspaces()->orderByDesc('created_at')->limit($limit)->get();
        $documentIds = $versions->pluck('document_id')->all();
        $titles = Document::acrossAllWorkspaces()->withTrashed()->whereIn('id', $documentIds)->pluck('title', 'id')->all();
        $names = $this->names(array_values(array_unique(array_map(static fn (DocumentVersion $v): string => $v->workspace_id, $versions->all()))));

        $rows = [];

        foreach ($versions as $version) {
            $title = $titles[$version->document_id] ?? null;

            $rows[] = [
                'workspace' => $names[$version->workspace_id] ?? $version->workspace_id,
                'document' => is_string($title) ? $title : $version->document_id,
                'file_name' => $version->file_name,
                'size' => $version->file_size,
                'at' => $version->created_at?->toDateTimeString() ?? '',
            ];
        }

        return $rows;
    }

    /** @return list<QuotaGrant> */
    public function grants(): array
    {
        return array_values(QuotaGrant::query()->orderBy('workspace_id')->get()->all());
    }

    /**
     * Workspace names for the ids on the report.
     *
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    public function names(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $names = [];

        foreach (Workspace::query()->whereIn('id', $ids)->get(['id', 'name']) as $workspace) {
            $names[$workspace->id] = $workspace->name;
        }

        return $names;
    }

    /**
     * @param  iterable<object>  $rows  rows shaped {k, total}
     * @return array<string, int>
     */
    private function totals(iterable $rows): array
    {
        $totals = [];

        foreach ($rows as $row) {
            if (isset($row->k) && is_string($row->k)) {
                $totals[$row->k] = isset($row->total) && is_numeric($row->total) ? (int) $row->total : 0;
            }
        }

        return $totals;
    }
}
