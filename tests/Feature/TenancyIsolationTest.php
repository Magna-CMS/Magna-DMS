<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Magna\Dms\Models\Assignment;
use Magna\Dms\Models\Document;
use Magna\Dms\Models\DocumentVersion;
use Magna\Dms\Models\Folder;
use Magna\Dms\Services\DocumentDeletionService;
use Magna\Dms\Tenancy\WorkspaceRole;
use Magna\Testing\PluginTestCase;
use Magna\Users\User;

require_once __DIR__.'/../Support/helpers.php';

/**
 * Workspace A never sees workspace B's folders, files or versions — by list, by
 * direct id, by write, and through the model scope. Route-model binding runs
 * before the token authenticates, so the scope cannot be what keeps workspaces
 * apart on those routes: the access layer answers 404 for every one of them.
 */
uses(PluginTestCase::class);

const WORKSPACE_A = '01WORKSPACEAAAAAAAAAAAAAAA';
const WORKSPACE_B = '01WORKSPACEBBBBBBBBBBBBBBB';

beforeEach(function (): void {
    dmsBoot();
    dmsGrant(WORKSPACE_A);
    dmsGrant(WORKSPACE_B);

    [$this->userA, $this->tokenA] = dmsMember(WORKSPACE_A);
    [$this->userB, $this->tokenB] = dmsMember(WORKSPACE_B);

    // Everything below belongs to workspace B.
    $this->folderB = dmsFolder(WORKSPACE_B, 'B clients');
    $this->childB = dmsFolder(WORKSPACE_B, 'B child', $this->folderB->id);
    $this->docB = Document::acrossAllWorkspaces()->findOrFail(
        $this->withToken($this->tokenB)->postJson('/api/v1/dms/folders/'.$this->folderB->id.'/documents', [
            'file' => UploadedFile::fake()->create('b-secret.pdf', 8, 'application/pdf'),
            'title' => 'B secret ledger',
        ])->assertCreated()->json('data.id')
    );
    $this->trashedB = Document::acrossAllWorkspaces()->findOrFail(
        $this->withToken($this->tokenB)->postJson('/api/v1/dms/folders/'.$this->folderB->id.'/documents', [
            'file' => UploadedFile::fake()->create('b-old.pdf', 8, 'application/pdf'),
        ])->json('data.id')
    );
    app(DocumentDeletionService::class)->delete($this->trashedB, null, null);
    Assignment::acrossAllWorkspaces()->create([
        'workspace_id' => WORKSPACE_B,
        'assignable_type' => 'folder',
        'assignable_id' => $this->folderB->id,
        'user_id' => (string) $this->userB->getKey(),
        'permission' => 'manage',
    ]);
});

it("answers 404 when workspace A reaches for workspace B's rows by id", function (string $method, string $uri): void {
    $uri = strtr($uri, [
        '{folder}' => $this->folderB->id,
        '{child}' => $this->childB->id,
        '{doc}' => $this->docB->id,
        '{trashed}' => $this->trashedB->id,
        '{userB}' => (string) $this->userB->getKey(),
    ]);

    $payload = match (true) {
        str_ends_with($uri, '/documents') && $method === 'POST',
        str_ends_with($uri, '/versions') && $method === 'POST' => ['file' => UploadedFile::fake()->create('x.pdf', 4, 'application/pdf')],
        str_ends_with($uri, '/assignments') && $method === 'POST' => ['user_id' => (string) $this->userA->getKey(), 'permission' => 'manage'],
        $uri === '/folders' => ['name' => 'sneaky', 'parent_id' => $this->folderB->id],
        default => ['name' => 'x', 'title' => 'x'],
    };

    $this->withToken($this->tokenA)->json($method, '/api/v1/dms'.$uri, $payload)->assertNotFound();
})->with([
    'folder show' => ['GET', '/folders/{folder}'],
    'folder rename' => ['PUT', '/folders/{folder}'],
    'folder delete' => ['DELETE', '/folders/{child}'],
    'folder list children' => ['GET', '/folders?parent_id={folder}'],
    'folder create inside' => ['POST', '/folders'],
    'documents in folder' => ['GET', '/folders/{folder}/documents'],
    'upload into folder' => ['POST', '/folders/{folder}/documents'],
    'document show' => ['GET', '/documents/{doc}'],
    'document update' => ['PUT', '/documents/{doc}'],
    'document delete' => ['DELETE', '/documents/{doc}'],
    'document download' => ['GET', '/documents/{doc}/download'],
    'versions list' => ['GET', '/documents/{doc}/versions'],
    'version add' => ['POST', '/documents/{doc}/versions'],
    'folder assignments list' => ['GET', '/folders/{folder}/assignments'],
    'folder assignment grant' => ['POST', '/folders/{folder}/assignments'],
    'folder assignment revoke' => ['DELETE', '/folders/{folder}/assignments/{userB}'],
    'document assignments list' => ['GET', '/documents/{doc}/assignments'],
    'document assignment grant' => ['POST', '/documents/{doc}/assignments'],
    'recycle restore' => ['POST', '/recycle-bin/{trashed}/restore'],
    'recycle purge' => ['DELETE', '/recycle-bin/{trashed}'],
]);

it("never lists workspace B's rows to workspace A", function (string $uri): void {
    $body = $this->withToken($this->tokenA)->getJson('/api/v1/dms'.$uri)->assertOk()->getContent();

    expect($body)->not->toContain($this->folderB->id)
        ->and($body)->not->toContain($this->docB->id)
        ->and($body)->not->toContain('B secret')
        ->and($body)->not->toContain('b-secret.pdf');
})->with([
    'root folders' => ['/folders'],
    'search by title' => ['/search?q=secret'],
    'search by file name' => ['/search?q=ledger'],
    'recycle bin' => ['/recycle-bin'],
]);

it('keeps the usage meter to the caller\'s own workspace', function (): void {
    $this->withToken($this->tokenA)->getJson('/api/v1/dms/usage')
        ->assertOk()->assertJsonPath('data.files.used', 0)->assertJsonPath('data.storage_bytes.used', 0);

    $this->withToken($this->tokenB)->getJson('/api/v1/dms/usage')
        ->assertOk()->assertJsonPath('data.files.used', 1);
});

it('scopes the models to the signed-in user\'s workspace', function (string $model): void {
    $this->actingAs($this->userA);
    expect($model::query()->count())->toBe(0);

    $this->actingAs($this->userB);
    expect($model::query()->count())->toBeGreaterThan(0);
})->with([
    'folders' => [Folder::class],
    'documents' => [Document::class],
    'versions' => [DocumentVersion::class],
    'assignments' => [Assignment::class],
]);

it('shows a signed-in user with no workspace nothing at all', function (): void {
    $stranger = User::factory()->create();
    $this->actingAs($stranger);

    expect(Folder::query()->count())->toBe(0)
        ->and(Document::query()->count())->toBe(0)
        ->and(DocumentVersion::query()->count())->toBe(0);
});

it('refuses a signed-in user with no workspace at the gate, and refuses a member member outside a folder', function (): void {
    $stranger = User::factory()->create();
    $token = $stranger->createToken('t', ['management'], now()->addDay());
    $token->accessToken->forceFill(['scope' => 'management'])->save();

    $this->withToken($token->plainTextToken)->getJson('/api/v1/dms/folders')->assertForbidden();

    [, $memberToken] = dmsMember(WORKSPACE_A, WorkspaceRole::Member);
    $own = dmsFolder(WORKSPACE_A, 'A only');
    $this->withToken($memberToken)->getJson('/api/v1/dms/folders/'.$own->id)->assertNotFound();
});
