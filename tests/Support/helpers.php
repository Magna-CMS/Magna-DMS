<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Magna\Dms\Contracts\TenantContext;
use Magna\Dms\Entitlements\PlanAdmin;
use Magna\Dms\Models\Folder;
use Magna\Dms\Tenancy\WorkspaceRole;
use Magna\Users\User;
use Magna\Users\UserStatus;

/** Enables the plugin, fakes the disk and installs a fresh fake tenant context. */
function dmsBoot(): FakeTenantContext
{
    test()->enablePlugin('magna-cms/dms');
    app('router')->getRoutes()->refreshNameLookups();
    Storage::fake('magna_dms');

    require_once __DIR__.'/FakeTenantContext.php';

    $tenants = new FakeTenantContext;
    app()->instance(TenantContext::class, $tenants);
    test()->tenants = $tenants;

    return $tenants;
}

/** A member of a workspace with a management token. @return array{User, string} */
function dmsMember(string $workspaceId, WorkspaceRole $role = WorkspaceRole::Owner): array
{
    $user = User::factory()->create(['status' => UserStatus::Active]);
    test()->tenants->add($workspaceId, $user, $role);

    $token = $user->createToken('dms-test', ['management'], now()->addDay());
    $token->accessToken->forceFill(['scope' => 'management'])->save();

    return [$user, $token->plainTextToken];
}

/** The plan-as-data write the owner makes: documents on, optional limits. */
function dmsGrant(string $workspaceId, ?int $storageMb = null, ?int $files = null, bool $enabled = true): void
{
    app(PlanAdmin::class)->grant($workspaceId, $enabled, $storageMb, $files, null, null);
}

/** Switches the default plan off, so a workspace needs a grant to use documents. */
function dmsDefaultPlanOff(): void
{
    app(PlanAdmin::class)->setDefaultPlan(false, null, null);
}

function dmsFolder(string $workspaceId, string $name = 'Clients', ?string $parentId = null): Folder
{
    return Folder::acrossAllWorkspaces()->create([
        'workspace_id' => $workspaceId,
        'parent_id' => $parentId,
        'name' => $name,
    ]);
}
