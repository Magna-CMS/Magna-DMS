<?php

declare(strict_types=1);

namespace Magna\Dms\Filament\Pages;

use Filament\Pages\Page;
use Illuminate\Support\Facades\Gate;
use Magna\Dms\Services\OpsReport;

/**
 * Ops view: how much each workspace has stored, and what was uploaded last.
 */
class WorkspaceUsagePage extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-circle-stack';

    protected static string|\UnitEnum|null $navigationGroup = 'Magna DMS';

    protected static ?string $navigationLabel = 'Storage usage';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Workspace storage usage';

    protected static ?string $slug = 'dms-usage';

    protected string $view = 'dms::filament.usage';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('dms.usage.view') ?? false;
    }

    public function mount(): void
    {
        Gate::authorize('dms.usage.view');
    }

    /** @return list<array{workspace_id: string, name: string, files: int, storage_bytes: int, granted: bool}> */
    public function workspaceRows(): array
    {
        return app(OpsReport::class)->workspaces();
    }

    /** @return list<array{workspace: string, document: string, file_name: string, size: int, at: string}> */
    public function recentUploads(): array
    {
        return app(OpsReport::class)->recentUploads();
    }

    public function megabytes(int $bytes): string
    {
        return number_format($bytes / 1048576, 2).' MB';
    }
}
