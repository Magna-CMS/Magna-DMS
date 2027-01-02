<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Magna\Dms\Contracts\ManagedFolderStorage;
use Magna\Dms\Models\Folder;
use Magna\Dms\Support\FolderPath;
use Magna\Dms\Support\FolderSegment;
use Magna\Dms\Tenancy\WorkspaceRole;
use Magna\Testing\PluginTestCase;

require_once __DIR__.'/../Support/helpers.php';

/**
 * A host may limit a person to some clients (RestrictsClientFolders). Their
 * unassigned clients' folders and documents answer exactly as a missing node
 * does, in every read and write path; a person it does not limit is untouched.
 */
uses(PluginTestCase::class);

const RESTRICT_WORKSPACE = '01WORKSPACERRRRRRRRRRRRRRR';

beforeEach(function (): void {
    dmsBoot();
    dmsGrant(RESTRICT_WORKSPACE);

    [$this->owner, $this->ownerToken] = dmsMember(RESTRICT_WORKSPACE, WorkspaceRole::Owner);
    [$this->limited, $this->limitedToken] = dmsMember(RESTRICT_WORKSPACE, WorkspaceRole::Admin);

    $this->mine = dmsFolder(RESTRICT_WORKSPACE, 'Mine');
    $this->mine->forceFill(['client_ref' => 'client-a', 'client_name' => 'Mine'])->save();
    $this->theirs = dmsFolder(RESTRICT_WORKSPACE, 'Theirs');
    $this->theirs->forceFill(['client_ref' => 'client-b', 'client_name' => 'Theirs'])->save();
    $this->shared = dmsFolder(RESTRICT_WORKSPACE, 'Shared');
    $this->theirsSub = dmsFolder(RESTRICT_WORKSPACE, 'Deep', $this->theirs->id);

    $upload = fn (string $folderId): string => $this->withToken($this->ownerToken)
        ->postJson('/api/v1/dms/folders/'.$folderId.'/documents', ['file' => UploadedFile::fake()->create('ledger.pdf', 5, 'application/pdf')])
        ->assertCreated()->json('data.id');
    $this->mineDoc = $upload($this->mine->id);
    $this->theirsDoc = $upload($this->theirsSub->id);
    $this->sharedDoc = $upload($this->shared->id);

    $this->tenants->limits[(string) $this->limited->getKey()] = ['client-a'];
});

it('lists only the assigned clients and the folders that belong to no client', function (): void {
    $ids = collect($this->withToken($this->limitedToken)->getJson('/api/v1/dms/folders')->assertOk()->json('data'))->pluck('id')->all();

    expect($ids)->toEqualCanonicalizing([$this->mine->id, $this->shared->id]);

    $clients = collect($this->withToken($this->limitedToken)->getJson('/api/v1/dms/clients')->json('data'))->pluck('client_ref')->all();
    expect($clients)->toBe(['client-a']);
});

it('answers an unassigned client exactly as a node of another workspace, in every path', function (): void {
    $hidden = $this->withToken($this->limitedToken)->getJson('/api/v1/dms/folders/'.$this->theirs->id);
    $hidden->assertNotFound();
    expect($hidden->json('message'))->toBe('Not found.');

    foreach ([
        ['getJson', '/folders/'.$this->theirsSub->id],
        ['getJson', '/folders?parent_id='.$this->theirs->id],
        ['getJson', '/folders/'.$this->theirsSub->id.'/documents'],
        ['getJson', '/documents/'.$this->theirsDoc],
        ['getJson', '/documents/'.$this->theirsDoc.'/download'],
        ['getJson', '/documents/'.$this->theirsDoc.'/versions'],
        ['putJson', '/folders/'.$this->theirs->id, ['name' => 'x']],
        ['deleteJson', '/folders/'.$this->theirsSub->id],
        ['deleteJson', '/documents/'.$this->theirsDoc],
        ['getJson', '/clients/client-b/overview'],
    ] as $call) {
        [$method, $path] = $call;
        $this->withToken($this->limitedToken)->{$method}('/api/v1/dms'.$path, $call[2] ?? [])->assertNotFound();
    }

    $upload = $this->withToken($this->limitedToken)->postJson('/api/v1/dms/folders/'.$this->theirsSub->id.'/documents', ['file' => UploadedFile::fake()->create('b.pdf', 5, 'application/pdf')]);
    $upload->assertNotFound();
    $this->withToken($this->limitedToken)->postJson('/api/v1/dms/folders', ['name' => 'Inside', 'parent_id' => $this->theirs->id])->assertNotFound();
    expect($upload->json('message'))->toBe('Not found.');
});

it('still reaches the assigned client and the shared folders', function (): void {
    $this->withToken($this->limitedToken)->getJson('/api/v1/dms/documents/'.$this->mineDoc)->assertOk();
    $this->withToken($this->limitedToken)->getJson('/api/v1/dms/documents/'.$this->mineDoc.'/download')->assertOk();
    $this->withToken($this->limitedToken)->getJson('/api/v1/dms/documents/'.$this->sharedDoc)->assertOk();
    $this->withToken($this->limitedToken)->getJson('/api/v1/dms/clients/client-a/overview')->assertOk();
});

it('keeps an unassigned client out of search', function (): void {
    $found = collect($this->withToken($this->limitedToken)->getJson('/api/v1/dms/search?q=ledger')->assertOk()->json('data'))->pluck('id')->all();

    expect($found)->toContain($this->mineDoc)->not->toContain($this->theirsDoc);
    expect(collect($this->withToken($this->ownerToken)->getJson('/api/v1/dms/search?q=ledger')->json('data'))->pluck('id')->all())->toContain($this->theirsDoc);
});

it('refuses the workspace-wide recycle bin and reports to a limited person', function (): void {
    $this->withToken($this->limitedToken)->getJson('/api/v1/dms/recycle-bin')->assertForbidden();
    $this->withToken($this->limitedToken)->getJson('/api/v1/dms/reports')->assertForbidden();
    $this->withToken($this->ownerToken)->getJson('/api/v1/dms/recycle-bin')->assertOk();
});

it('applies a removed assignment on the very next request', function (): void {
    $this->withToken($this->limitedToken)->getJson('/api/v1/dms/documents/'.$this->mineDoc)->assertOk();

    $this->tenants->limits[(string) $this->limited->getKey()] = [];

    $this->withToken($this->limitedToken)->getJson('/api/v1/dms/documents/'.$this->mineDoc)->assertNotFound();

    $this->tenants->limits[(string) $this->limited->getKey()] = ['client-a', 'client-b'];

    $this->withToken($this->limitedToken)->getJson('/api/v1/dms/documents/'.$this->theirsDoc)->assertOk();
});

it('leaves an owner and an unlimited person untouched', function (): void {
    $ids = collect($this->withToken($this->ownerToken)->getJson('/api/v1/dms/folders')->json('data'))->pluck('id')->all();
    expect($ids)->toContain($this->mine->id, $this->theirs->id, $this->shared->id);

    unset($this->tenants->limits[(string) $this->limited->getKey()]);

    $this->withToken($this->limitedToken)->getJson('/api/v1/dms/documents/'.$this->theirsDoc)->assertOk();
    $this->withToken($this->limitedToken)->getJson('/api/v1/dms/recycle-bin')->assertOk();
});

it('follows a client folder filed inside a shared system folder', function (): void {
    $file = fn (string $ref): string => app(ManagedFolderStorage::class)->store(
        new FolderPath(RESTRICT_WORKSPACE, [new FolderSegment('inbox', 'Inbox'), new FolderSegment('client:'.$ref, $ref, $ref), new FolderSegment('batch:'.$ref, 'Batch '.$ref)]),
        UploadedFile::fake()->create($ref.'.pdf', 5, 'application/pdf'),
    )->documentId;

    $mine = $file('client-a');
    $theirs = $file('client-b');
    $inbox = Folder::acrossAllWorkspaces()->where('system_key', 'inbox')->firstOrFail();

    $children = collect($this->withToken($this->limitedToken)->getJson('/api/v1/dms/folders?parent_id='.$inbox->id)->assertOk()->json('data'))->pluck('name')->all();
    expect($children)->toBe(['client-a']);

    $this->withToken($this->limitedToken)->getJson('/api/v1/dms/documents/'.$mine.'/download')->assertOk();
    $this->withToken($this->limitedToken)->getJson('/api/v1/dms/documents/'.$theirs)->assertNotFound();
    $this->withToken($this->limitedToken)->getJson('/api/v1/dms/documents/'.$theirs.'/download')->assertNotFound();

    $overview = $this->withToken($this->limitedToken)->getJson('/api/v1/dms/folders/'.$inbox->id)->assertOk();
    expect((string) $overview->getContent())->not->toContain('client-b');

    $found = collect($this->withToken($this->limitedToken)->getJson('/api/v1/dms/search?q=client-')->assertOk()->json('data'))->pluck('id')->all();
    expect($found)->toContain($mine)->not->toContain($theirs);

    $this->withToken($this->ownerToken)->getJson('/api/v1/dms/documents/'.$theirs.'/download')->assertOk();
});
