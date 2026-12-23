<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Magna\Dms\Models\Assignment;
use Magna\Dms\Tenancy\WorkspaceRole;
use Magna\Testing\PluginTestCase;
use Magna\Users\User;

require_once __DIR__.'/../Support/helpers.php';

/**
 * Per-file permissions. Owner and admin hold everything in their workspace;
 * member hold only what an assignment grants, cascading from a folder down to
 * its subfolders and documents, never up.
 */
uses(PluginTestCase::class);

const PERM_WORKSPACE = '01WORKSPACEAAAAAAAAAAAAAAA';

beforeEach(function (): void {
    dmsBoot();
    dmsGrant(PERM_WORKSPACE);

    [$this->owner, $this->ownerToken] = dmsMember(PERM_WORKSPACE, WorkspaceRole::Owner);
    [$this->admin, $this->adminToken] = dmsMember(PERM_WORKSPACE, WorkspaceRole::Admin);
    [$this->member, $this->memberToken] = dmsMember(PERM_WORKSPACE, WorkspaceRole::Member);

    $this->top = dmsFolder(PERM_WORKSPACE, 'Top');
    $this->sub = dmsFolder(PERM_WORKSPACE, 'Sub', $this->top->id);
    $this->doc = $this->withToken($this->ownerToken)
        ->postJson('/api/v1/dms/folders/'.$this->sub->id.'/documents', ['file' => UploadedFile::fake()->create('a.pdf', 5, 'application/pdf')])
        ->assertCreated()->json('data.id');
});

function dmsAssign(string $kind, string $nodeId, User $user, string $permission): void
{
    test()->withToken(test()->ownerToken)
        ->postJson("/api/v1/dms/{$kind}/{$nodeId}/assignments", ['user_id' => (string) $user->getKey(), 'permission' => $permission])
        ->assertCreated();
}

it('gives a admin the same reach as the owner', function (): void {
    $this->withToken($this->adminToken)->getJson('/api/v1/dms/documents/'.$this->doc)->assertOk();
    $this->withToken($this->adminToken)->postJson('/api/v1/dms/folders', ['name' => 'Managed'])->assertCreated();
});

it('shows member nothing until they are assigned', function (): void {
    $this->withToken($this->memberToken)->getJson('/api/v1/dms/folders')->assertOk()->assertJsonCount(0, 'data');
    $this->withToken($this->memberToken)->getJson('/api/v1/dms/folders/'.$this->top->id)->assertNotFound();
    $this->withToken($this->memberToken)->getJson('/api/v1/dms/documents/'.$this->doc)->assertNotFound();
    $this->withToken($this->memberToken)->postJson('/api/v1/dms/folders', ['name' => 'Nope'])->assertForbidden();
    $this->withToken($this->memberToken)->getJson('/api/v1/dms/recycle-bin')->assertForbidden();
});

it('cascades a folder grant down to subfolders and documents, but not up', function (): void {
    dmsAssign('folders', $this->top->id, $this->member, 'view');

    $this->withToken($this->memberToken)->getJson('/api/v1/dms/folders')->assertJsonPath('data.0.id', $this->top->id);
    $this->withToken($this->memberToken)->getJson('/api/v1/dms/folders?parent_id='.$this->top->id)->assertJsonPath('data.0.id', $this->sub->id);
    $this->withToken($this->memberToken)->getJson('/api/v1/dms/documents/'.$this->doc)->assertOk();
    $this->withToken($this->memberToken)->get('/api/v1/dms/documents/'.$this->doc.'/download')->assertOk();
    $this->withToken($this->memberToken)->getJson('/api/v1/dms/search?q=a.pdf')->assertOk();

    // Grant on the subfolder only: the parent stays closed.
    $this->withToken($this->ownerToken)->deleteJson('/api/v1/dms/folders/'.$this->top->id.'/assignments/'.$this->member->getKey())->assertOk();
    dmsAssign('folders', $this->sub->id, $this->member, 'view');

    $this->withToken($this->memberToken)->getJson('/api/v1/dms/folders/'.$this->top->id)->assertNotFound();
    $this->withToken($this->memberToken)->getJson('/api/v1/dms/folders/'.$this->sub->id)->assertOk();
});

it('lists only the topmost assigned folders to member', function (): void {
    dmsAssign('folders', $this->top->id, $this->member, 'view');
    dmsAssign('folders', $this->sub->id, $this->member, 'upload');

    $this->withToken($this->memberToken)->getJson('/api/v1/dms/folders')
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->top->id);
});

it('holds each grant to what it names', function (string $permission, array $allowed): void {
    dmsAssign('folders', $this->top->id, $this->member, $permission);
    $file = fn () => UploadedFile::fake()->create('n.pdf', 4, 'application/pdf');
    $t = $this->memberToken;

    $this->withToken($t)->postJson('/api/v1/dms/folders/'.$this->sub->id.'/documents', ['file' => $file()])
        ->assertStatus(in_array('upload', $allowed, true) ? 201 : 403);
    $this->withToken($t)->putJson('/api/v1/dms/documents/'.$this->doc, ['title' => 'Renamed'])
        ->assertStatus(in_array('edit', $allowed, true) ? 200 : 403);
    $this->withToken($t)->postJson('/api/v1/dms/folders', ['name' => 'Child', 'parent_id' => $this->top->id])
        ->assertStatus(in_array('manage', $allowed, true) ? 201 : 403);
})->with([
    'view' => ['view', []],
    'upload' => ['upload', ['upload']],
    'edit' => ['edit', ['upload', 'edit']],
    'manage' => ['manage', ['upload', 'edit', 'manage']],
]);

it('lets a document-level grant reach that document alone', function (): void {
    $other = $this->withToken($this->ownerToken)
        ->postJson('/api/v1/dms/folders/'.$this->sub->id.'/documents', ['file' => UploadedFile::fake()->create('b.pdf', 5, 'application/pdf')])
        ->json('data.id');

    dmsAssign('documents', $this->doc, $this->member, 'view');

    $this->withToken($this->memberToken)->getJson('/api/v1/dms/documents/'.$this->doc)->assertOk();
    $this->withToken($this->memberToken)->getJson('/api/v1/dms/documents/'.$other)->assertNotFound();
    $this->withToken($this->memberToken)->getJson('/api/v1/dms/folders/'.$this->sub->id)->assertNotFound();
});

it('lets only a Manage holder grant access, and only to members of the workspace', function (): void {
    dmsAssign('folders', $this->top->id, $this->member, 'edit');

    $this->withToken($this->memberToken)
        ->postJson('/api/v1/dms/folders/'.$this->top->id.'/assignments', ['user_id' => (string) $this->member->getKey(), 'permission' => 'manage'])
        ->assertForbidden();

    $outsider = User::factory()->create();
    $this->withToken($this->ownerToken)
        ->postJson('/api/v1/dms/folders/'.$this->top->id.'/assignments', ['user_id' => (string) $outsider->getKey(), 'permission' => 'view'])
        ->assertStatus(422)->assertJsonValidationErrors('user_id');

    $this->withToken($this->ownerToken)
        ->postJson('/api/v1/dms/folders/'.$this->top->id.'/assignments', ['user_id' => (string) $this->member->getKey(), 'permission' => 'bogus'])
        ->assertStatus(422);
});

it('lists and revokes assignments', function (): void {
    dmsAssign('folders', $this->top->id, $this->member, 'view');

    $this->withToken($this->ownerToken)->getJson('/api/v1/dms/folders/'.$this->top->id.'/assignments')
        ->assertJsonPath('data.0.user_id', (string) $this->member->getKey())
        ->assertJsonPath('data.0.permission', 'view');

    $this->withToken($this->ownerToken)->deleteJson('/api/v1/dms/folders/'.$this->top->id.'/assignments/'.$this->member->getKey())->assertOk();
    $this->withToken($this->memberToken)->getJson('/api/v1/dms/folders/'.$this->top->id)->assertNotFound();
});

it('drops a document\'s assignments when it is purged', function (): void {
    dmsAssign('documents', $this->doc, $this->member, 'view');

    $this->withToken($this->ownerToken)->deleteJson('/api/v1/dms/documents/'.$this->doc)->assertOk();
    $this->withToken($this->ownerToken)->deleteJson('/api/v1/dms/recycle-bin/'.$this->doc)->assertOk();

    expect(Assignment::acrossAllWorkspaces()->count())->toBe(0);
});
