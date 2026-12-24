<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Magna\Auth\Role;
use Magna\Dms\Filament\Pages\DocumentsPlansPage;
use Magna\Dms\Filament\Pages\WorkspaceUsagePage;
use Magna\Dms\Models\QuotaGrant;
use Magna\Dms\Services\DmsSettings;
use Magna\Dms\Services\OpsReport;
use Magna\Testing\PluginTestCase;
use Magna\Users\User;

require_once __DIR__.'/../Support/helpers.php';

/**
 * The Filament ops admin: workspaces' storage, recent uploads, and the owner's
 * plan controls. Granting a quota here is a row written, nothing more.
 */
uses(PluginTestCase::class);

const ADMIN_WORKSPACE = '01WORKSPACEAAAAAAAAAAAAAAA';

function dmsAdmin(string ...$permissions): User
{
    $role = Role::factory()->create();
    $role->grant('panel.access', ...$permissions);
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

beforeEach(function (): void {
    dmsBoot();
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('keeps the pages away from people without the permission', function (): void {
    test()->actingAs(dmsAdmin());

    expect(WorkspaceUsagePage::canAccess())->toBeFalse()
        ->and(DocumentsPlansPage::canAccess())->toBeFalse();

    Livewire::test(DocumentsPlansPage::class)->assertForbidden();
    Livewire::test(WorkspaceUsagePage::class)->assertForbidden();
});

it('opens the pages to the right permissions', function (): void {
    test()->actingAs(dmsAdmin('dms.usage.view', 'dms.plans.manage'));

    expect(WorkspaceUsagePage::canAccess())->toBeTrue()
        ->and(DocumentsPlansPage::canAccess())->toBeTrue();
});

it('saves the default plan from the screen as data', function (): void {
    test()->actingAs(dmsAdmin('dms.plans.manage'));

    Livewire::test(DocumentsPlansPage::class)
        ->assertSet('plan.enabled', true)
        ->set('plan.storage_mb', 250)
        ->set('plan.files', 40)
        ->call('saveDefaultPlan')
        ->assertHasNoErrors();

    expect(app(DmsSettings::class)->defaultPlan())->toBe(['enabled' => true, 'storage_mb' => 250, 'files' => 40, 'features' => null]);
});

it('keeps a restricted feature list when the plan is saved again', function (): void {
    test()->actingAs(dmsAdmin('dms.plans.manage'));

    Livewire::test(DocumentsPlansPage::class)
        ->set('plan.features', ['documents.comments'])
        ->call('saveDefaultPlan');

    expect(app(DmsSettings::class)->defaultPlan()['features'])->toBe(['documents.comments']);

    // Opening the page again and saving untouched must not widen it back to all.
    Livewire::test(DocumentsPlansPage::class)
        ->assertSet('plan.features', ['documents.comments'])
        ->call('saveDefaultPlan');

    expect(app(DmsSettings::class)->defaultPlan()['features'])->toBe(['documents.comments']);

    Livewire::test(DocumentsPlansPage::class)
        ->set('grant.workspace_id', ADMIN_WORKSPACE)
        ->set('grant.features', ['documents.sync'])
        ->call('saveGrant');

    expect(QuotaGrant::query()->findOrFail(ADMIN_WORKSPACE)->features)->toBe(['documents.sync']);
});

it('stores every feature ticked as all, so later features come with the plan', function (): void {
    test()->actingAs(dmsAdmin('dms.plans.manage'));

    Livewire::test(DocumentsPlansPage::class)->call('saveDefaultPlan');

    expect(app(DmsSettings::class)->defaultPlan()['features'])->toBeNull();
});

it('grants and revokes a workspace quota from the screen without any deploy', function (): void {
    test()->actingAs(dmsAdmin('dms.plans.manage'));

    Livewire::test(DocumentsPlansPage::class)
        ->set('grant.workspace_id', ADMIN_WORKSPACE)
        ->set('grant.storage_mb', 100)
        ->set('grant.files', 10)
        ->set('grant.note', 'launch partner')
        ->call('saveGrant')
        ->assertHasNoErrors();

    $grant = QuotaGrant::query()->findOrFail(ADMIN_WORKSPACE);
    expect($grant->enabled)->toBeTrue()
        ->and($grant->storage_mb)->toBe(100)
        ->and($grant->files)->toBe(10)
        ->and($grant->note)->toBe('launch partner');

    Livewire::test(DocumentsPlansPage::class)->call('revokeGrant', ADMIN_WORKSPACE);

    expect(QuotaGrant::query()->count())->toBe(0);
});

it('refuses plan writes from someone without the permission', function (): void {
    test()->actingAs(dmsAdmin('dms.usage.view'));

    Livewire::test(DocumentsPlansPage::class)->assertForbidden();
    expect(QuotaGrant::query()->count())->toBe(0);
});

it('reports each workspace\'s files and storage, and the latest uploads', function (): void {
    dmsGrant(ADMIN_WORKSPACE);
    [, $token] = dmsMember(ADMIN_WORKSPACE);
    $folder = dmsFolder(ADMIN_WORKSPACE);

    foreach (['one.pdf', 'two.pdf'] as $name) {
        test()->withToken($token)->postJson('/api/v1/dms/folders/'.$folder->id.'/documents', [
            'file' => UploadedFile::fake()->create($name, 100, 'application/pdf'),
        ])->assertCreated();
    }

    $report = app(OpsReport::class);
    $rows = $report->workspaces();

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['workspace_id'])->toBe(ADMIN_WORKSPACE)
        ->and($rows[0]['files'])->toBe(2)
        ->and($rows[0]['storage_bytes'])->toBe(2 * 100 * 1024)
        ->and($rows[0]['granted'])->toBeTrue();

    expect(collect($report->recentUploads())->pluck('file_name')->all())->toEqualCanonicalizing(['one.pdf', 'two.pdf']);

    test()->actingAs(dmsAdmin('dms.usage.view'));
    Livewire::test(WorkspaceUsagePage::class)->assertOk()->assertSee('one.pdf');
});
