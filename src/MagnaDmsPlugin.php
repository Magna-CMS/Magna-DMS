<?php

declare(strict_types=1);

namespace Magna\Dms;

use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Magna\Auth\PermissionRegistry;
use Magna\Contracts\MediaSource;
use Magna\Contracts\RegistersCommands;
use Magna\Contracts\RegistersMediaSources;
use Magna\Contracts\RegistersSettingsPages;
use Magna\Dms\Console\ExpiryScanCommand;
use Magna\Dms\Contracts\ClientDocuments;
use Magna\Dms\Contracts\ClientFolders;
use Magna\Dms\Contracts\ClientSharing;
use Magna\Dms\Contracts\Entitlements;
use Magna\Dms\Contracts\ManagedFolderStorage;
use Magna\Dms\Contracts\TenantContext;
use Magna\Dms\Contracts\WorkspaceLinker;
use Magna\Dms\Contracts\WorkspaceRevoker;
use Magna\Dms\Entitlements\DataEntitlements;
use Magna\Dms\Filament\Pages\DocumentsPlansPage;
use Magna\Dms\Filament\Pages\WorkspaceUsagePage;
use Magna\Dms\Http\Middleware\EnsureDocumentsEntitled;
use Magna\Dms\Media\DocumentsMediaSource;
use Magna\Dms\Services\ClientFolderService;
use Magna\Dms\Services\ClientSharingService;
use Magna\Dms\Services\LinkedWorkspaces;
use Magna\Dms\Services\ManagedFolders;
use Magna\Dms\Services\SharedClientDocuments;
use Magna\Dms\Services\WorkspaceRevocation;
use Magna\Dms\Tenancy\CurrentWorkspace;
use Magna\Dms\Tenancy\DatabaseTenantContext;
use Magna\Plugins\Plugin;

/**
 * Magna DMS — workspace-scoped document management.
 *
 * Routes are not mounted here: core serves routes/api.php at /api/v1/dms.
 * Seams bound by default and rebindable by the host: TenantContext (which
 * workspace, which role), Entitlements (plans as data), WorkspaceLinker (a host
 * record's workspace) and ClientFolders (per-client folder trees),
 * ClientSharing and ClientDocuments (what one client may see).
 */
class MagnaDmsPlugin extends Plugin implements RegistersCommands, RegistersMediaSources, RegistersSettingsPages
{
    public function register(): void
    {
        $this->mergeConfigFrom('config/dms.php', 'dms');
        $this->registerDocumentDisk();

        // Octane: the workspace memo is per request, so it is scoped, and so is
        // the default tenant context that reads the requested workspace header.
        $this->app->scopedIf(TenantContext::class, function ($app): TenantContext {
            $header = $app->make(Request::class)->header('X-Workspace-Id');

            return new DatabaseTenantContext(is_string($header) ? $header : null);
        });
        $this->app->scoped(CurrentWorkspace::class);
        $this->app->scopedIf(Entitlements::class, DataEntitlements::class);
        $this->app->singletonIf(ManagedFolderStorage::class, ManagedFolders::class);
        $this->app->singletonIf(WorkspaceLinker::class, LinkedWorkspaces::class);
        $this->app->bindIf(WorkspaceRevoker::class, WorkspaceRevocation::class);
        $this->app->singletonIf(ClientFolders::class, ClientFolderService::class);
        // Bound, not shared: both hold DocumentAccess, which memoizes a person's grants.
        $this->app->bindIf(ClientSharing::class, ClientSharingService::class);
        $this->app->bindIf(ClientDocuments::class, SharedClientDocuments::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom('resources/views', 'dms');
        $this->registerDeclaredPermissions();

        /** @var Router $router */
        $router = $this->app->make('router');
        $router->aliasMiddleware('dms.entitled', EnsureDocumentsEntitled::class);
    }

    /**
     * Versions live on a private disk behind an access-logged download route,
     * so the media library cannot see them; declared so it can account for them.
     *
     * @return list<MediaSource>
     */
    public function mediaSources(): array
    {
        return [new DocumentsMediaSource];
    }

    /** @return list<class-string> */
    public function commands(): array
    {
        return [ExpiryScanCommand::class];
    }

    /** @return list<class-string> */
    public function settingsPages(): array
    {
        return [
            WorkspaceUsagePage::class,
            DocumentsPlansPage::class,
        ];
    }

    /**
     * The private disk documents live on, declared at runtime so the host's
     * config/filesystems.php is never edited. Nothing under this root is
     * reachable over HTTP.
     */
    private function registerDocumentDisk(): void
    {
        $disk = config('dms.disk', 'magna_dms');
        $name = is_string($disk) ? $disk : 'magna_dms';

        if (config("filesystems.disks.{$name}") !== null) {
            return;
        }

        config([
            "filesystems.disks.{$name}" => [
                'driver' => 'local',
                'root' => storage_path('app/magna-dms'),
                'visibility' => 'private',
                'throw' => true,
            ],
        ]);
    }

    /**
     * Registers this plugin's permissions from the manifest on disk, so a
     * release that adds one is not denied by a stale stored manifest.
     */
    private function registerDeclaredPermissions(): void
    {
        $manifest = dirname(__DIR__).'/magna.json';

        if (! is_file($manifest)) {
            return;
        }

        $declared = json_decode((string) file_get_contents($manifest), true);

        if (! is_array($declared) || ! isset($declared['permissions']) || ! is_array($declared['permissions'])) {
            return;
        }

        $registry = $this->app->make(PermissionRegistry::class);

        foreach ($declared['permissions'] as $permission) {
            if (is_string($permission)) {
                $registry->register($permission);
            }
        }
    }
}
