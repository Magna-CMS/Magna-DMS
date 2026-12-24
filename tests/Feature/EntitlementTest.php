<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Magna\Dms\Contracts\Entitlements;
use Magna\Dms\Entitlements\PlanAdmin;
use Magna\Dms\Models\QuotaGrant;
use Magna\Dms\Services\DmsSettings;
use Magna\Testing\PluginTestCase;

require_once __DIR__.'/../Support/helpers.php';

/**
 * Plans are data. The default plan is on and unlimited, so a fresh install
 * works; limits and per-workspace grants are rows in dms_settings and
 * dms_quota_grants, never a code change.
 */
uses(PluginTestCase::class);

const WORKSPACE = '01WORKSPACEAAAAAAAAAAAAAAA';

beforeEach(function (): void {
    dmsBoot();
    [$this->owner, $this->token] = dmsMember(WORKSPACE);
    $this->folder = dmsFolder(WORKSPACE);
});

function dmsUpload(int $kilobytes = 10, string $name = 'a.pdf')
{
    return test()->withToken(test()->token)->postJson(
        '/api/v1/dms/folders/'.test()->folder->id.'/documents',
        ['file' => UploadedFile::fake()->create($name, $kilobytes, 'application/pdf')],
    );
}

it('answers 402 on every route once the default plan is off, until a plan is granted', function (string $method, string $uri): void {
    dmsDefaultPlanOff();

    $this->withToken($this->token)->json($method, '/api/v1/dms'.str_replace('{folder}', $this->folder->id, $uri))
        ->assertStatus(402)
        ->assertJsonPath('reason', 'not_entitled')
        ->assertJsonPath('feature', 'documents');
})->with([
    ['GET', '/folders'],
    ['POST', '/folders'],
    ['GET', '/folders/{folder}'],
    ['GET', '/folders/{folder}/documents'],
    ['POST', '/folders/{folder}/documents'],
    ['GET', '/search?q=anything'],
    ['GET', '/recycle-bin'],
    ['GET', '/usage'],
]);

it('turns on with one workspace grant and off again when it is removed', function (): void {
    dmsDefaultPlanOff();

    dmsUpload()->assertStatus(402);

    dmsGrant(WORKSPACE);
    dmsUpload()->assertCreated();

    app(PlanAdmin::class)->revoke(WORKSPACE);
    dmsUpload()->assertStatus(402);
});

it('honours a default plan for every workspace without a grant, and a grant overrides it', function (): void {
    dmsUpload()->assertCreated();

    // An explicit, disabled grant beats the default plan.
    dmsGrant(WORKSPACE, enabled: false);
    dmsUpload()->assertStatus(402);
});

it('works out of the box: the default plan is on and unlimited', function (): void {
    dmsUpload()->assertCreated();

    $this->withToken($this->token)->getJson('/api/v1/dms/folders')->assertOk();
});

it('stores the default plan as data', function (): void {
    expect(app(DmsSettings::class)->defaultPlan())->toBe(['enabled' => true, 'storage_mb' => null, 'files' => null, 'features' => null]);

    app(PlanAdmin::class)->setDefaultPlan(true, 500, 20);

    expect(app(DmsSettings::class)->defaultPlan())->toBe(['enabled' => true, 'storage_mb' => 500, 'files' => 20, 'features' => null]);
});

it('enforces the file limit and frees it again when a file is purged', function (): void {
    dmsGrant(WORKSPACE, files: 2);

    dmsUpload()->assertCreated();
    $second = dmsUpload()->assertCreated()->json('data.id');
    dmsUpload()->assertStatus(402)->assertJsonPath('reason', 'files_limit');

    $this->withToken($this->token)->deleteJson('/api/v1/dms/documents/'.$second)->assertOk();
    $this->withToken($this->token)->deleteJson('/api/v1/dms/recycle-bin/'.$second)->assertOk();

    dmsUpload()->assertCreated();
});

it('enforces the storage limit for new files and for new versions', function (): void {
    dmsGrant(WORKSPACE, storageMb: 1);

    $id = dmsUpload(600)->assertCreated()->json('data.id');
    dmsUpload(600)->assertStatus(402)->assertJsonPath('reason', 'storage_limit');

    $this->withToken($this->token)->postJson('/api/v1/dms/documents/'.$id.'/versions', [
        'file' => UploadedFile::fake()->create('a.pdf', 600, 'application/pdf'),
    ])->assertStatus(402)->assertJsonPath('reason', 'storage_limit');
});

it('reports usage against the limits, null meaning unlimited', function (): void {
    dmsGrant(WORKSPACE, storageMb: 5);
    dmsUpload(100)->assertCreated();

    $this->withToken($this->token)->getJson('/api/v1/dms/usage')
        ->assertOk()
        ->assertJsonPath('data.files.used', 1)
        ->assertJsonPath('data.files.limit', null)
        ->assertJsonPath('data.storage_bytes.limit', 5 * 1024 * 1024);
});

it('answers the contract keys the CRM gate uses', function (): void {
    dmsGrant(WORKSPACE, storageMb: 10, files: 3);
    $gate = app(Entitlements::class);

    expect($gate->allows(WORKSPACE, 'documents'))->toBeTrue()
        ->and($gate->allows(WORKSPACE, 'something-else'))->toBeFalse()
        ->and($gate->limit(WORKSPACE, 'documents.storage_mb'))->toBe(10)
        ->and($gate->limit(WORKSPACE, 'documents.files'))->toBe(3)
        ->and($gate->limit(WORKSPACE, 'unknown.limit'))->toBeNull();
});

it('lets the CRM bind its own gate over the default one', function (): void {
    app()->instance(Entitlements::class, new class implements Entitlements
    {
        public function allows(string $workspaceId, string $feature): bool
        {
            return true;
        }

        public function limit(string $workspaceId, string $limitKey): ?int
        {
            return null;
        }
    });

    expect(QuotaGrant::query()->count())->toBe(0);
    dmsUpload()->assertCreated();
});
