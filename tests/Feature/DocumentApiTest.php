<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Magna\Dms\Models\AccessLogEntry;
use Magna\Dms\Models\DocumentVersion;
use Magna\Testing\PluginTestCase;

require_once __DIR__.'/../Support/helpers.php';

uses(PluginTestCase::class);

beforeEach(function (): void {
    dmsBoot();
    dmsGrant('01WORKSPACEAAAAAAAAAAAAAAAAA');
    [$this->owner, $this->token] = dmsMember('01WORKSPACEAAAAAAAAAAAAAAAAA');
});

it('creates nested folders and lists them by parent', function (): void {
    $root = $this->withToken($this->token)->postJson('/api/v1/dms/folders', ['name' => 'Clients'])
        ->assertCreated()->json('data.id');

    $child = $this->withToken($this->token)->postJson('/api/v1/dms/folders', ['name' => 'Acme', 'parent_id' => $root])
        ->assertCreated()->json('data.id');

    $this->withToken($this->token)->getJson('/api/v1/dms/folders')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $root);

    $this->withToken($this->token)->getJson('/api/v1/dms/folders?parent_id='.$root)
        ->assertOk()->assertJsonPath('data.0.id', $child);

    $this->withToken($this->token)->putJson('/api/v1/dms/folders/'.$child, ['name' => 'Acme Ltd'])
        ->assertOk()->assertJsonPath('data.name', 'Acme Ltd');
});

it('refuses to delete a folder that still holds something', function (): void {
    $folder = dmsFolder('01WORKSPACEAAAAAAAAAAAAAAAAA');
    $this->withToken($this->token)->postJson('/api/v1/dms/folders/'.$folder->id.'/documents', [
        'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'),
    ])->assertCreated();

    $this->withToken($this->token)->deleteJson('/api/v1/dms/folders/'.$folder->id)->assertStatus(422);

    $empty = dmsFolder('01WORKSPACEAAAAAAAAAAAAAAAAA', 'Empty');
    $this->withToken($this->token)->deleteJson('/api/v1/dms/folders/'.$empty->id)->assertOk();
});

it('uploads, lists, shows and downloads a document and logs the access', function (): void {
    $folder = dmsFolder('01WORKSPACEAAAAAAAAAAAAAAAAA');

    $id = $this->withToken($this->token)->postJson('/api/v1/dms/folders/'.$folder->id.'/documents', [
        'file' => UploadedFile::fake()->createWithContent('report.pdf', 'hello-bytes'),
        'title' => 'Quarterly report',
    ])->assertCreated()
        ->assertJsonPath('data.title', 'Quarterly report')
        ->assertJsonPath('data.document_type', 'pdf')
        ->assertJsonPath('data.current_version.version_number', 1)
        ->json('data.id');

    Storage::disk('magna_dms')->assertExists(DocumentVersion::acrossAllWorkspaces()->firstOrFail()->storage_path);

    $this->withToken($this->token)->getJson('/api/v1/dms/folders/'.$folder->id.'/documents')
        ->assertOk()->assertJsonPath('data.0.id', $id);

    $this->withToken($this->token)->getJson('/api/v1/dms/documents/'.$id)->assertOk();

    $this->withToken($this->token)->get('/api/v1/dms/documents/'.$id.'/download')
        ->assertOk()->assertDownload('report.pdf');

    expect(AccessLogEntry::acrossAllWorkspaces()->pluck('action')->all())
        ->toEqualCanonicalizing(['upload', 'view', 'download']);
});

it('adds versions, numbers them and downloads an earlier one', function (): void {
    $folder = dmsFolder('01WORKSPACEAAAAAAAAAAAAAAAAA');
    $id = $this->withToken($this->token)->postJson('/api/v1/dms/folders/'.$folder->id.'/documents', [
        'file' => UploadedFile::fake()->createWithContent('a.txt', 'one'),
    ])->json('data.id');

    $this->withToken($this->token)->postJson('/api/v1/dms/documents/'.$id.'/versions', [
        'file' => UploadedFile::fake()->createWithContent('a.txt', 'two'),
        'change_summary' => 'second draft',
    ])->assertCreated()->assertJsonPath('data.version_number', 2);

    $this->withToken($this->token)->getJson('/api/v1/dms/documents/'.$id.'/versions')
        ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.version_number', 2);

    expect($this->withToken($this->token)->get('/api/v1/dms/documents/'.$id.'/download?version=1')->streamedContent())->toBe('one');
    expect($this->withToken($this->token)->get('/api/v1/dms/documents/'.$id.'/download')->streamedContent())->toBe('two');
});

it('edits metadata, searches by title and rejects a one-letter search', function (): void {
    $folder = dmsFolder('01WORKSPACEAAAAAAAAAAAAAAAAA');
    $id = $this->withToken($this->token)->postJson('/api/v1/dms/folders/'.$folder->id.'/documents', [
        'file' => UploadedFile::fake()->create('a.pdf', 5, 'application/pdf'),
        'title' => 'Balance sheet 2025',
    ])->json('data.id');

    $this->withToken($this->token)->putJson('/api/v1/dms/documents/'.$id, ['title' => 'Balance sheet FY25'])
        ->assertOk()->assertJsonPath('data.title', 'Balance sheet FY25');

    $this->withToken($this->token)->getJson('/api/v1/dms/search?q=FY25')
        ->assertOk()->assertJsonPath('data.0.id', $id);

    $this->withToken($this->token)->getJson('/api/v1/dms/search?q=a')->assertOk()->assertJsonCount(0, 'data');
});

it('moves a document to the recycle bin, restores it and purges it for good', function (): void {
    $folder = dmsFolder('01WORKSPACEAAAAAAAAAAAAAAAAA');
    $id = $this->withToken($this->token)->postJson('/api/v1/dms/folders/'.$folder->id.'/documents', [
        'file' => UploadedFile::fake()->create('a.pdf', 5, 'application/pdf'),
    ])->json('data.id');
    $path = DocumentVersion::acrossAllWorkspaces()->firstOrFail()->storage_path;

    $this->withToken($this->token)->deleteJson('/api/v1/dms/documents/'.$id)->assertOk();
    $this->withToken($this->token)->getJson('/api/v1/dms/folders/'.$folder->id.'/documents')->assertJsonCount(0, 'data');
    $this->withToken($this->token)->getJson('/api/v1/dms/recycle-bin')->assertJsonPath('data.0.id', $id);

    $this->withToken($this->token)->postJson('/api/v1/dms/recycle-bin/'.$id.'/restore')->assertOk();
    $this->withToken($this->token)->getJson('/api/v1/dms/folders/'.$folder->id.'/documents')->assertJsonCount(1, 'data');

    $this->withToken($this->token)->deleteJson('/api/v1/dms/documents/'.$id)->assertOk();
    $this->withToken($this->token)->deleteJson('/api/v1/dms/recycle-bin/'.$id)->assertOk();

    Storage::disk('magna_dms')->assertMissing($path);
    expect(DocumentVersion::acrossAllWorkspaces()->count())->toBe(0);
});

it('requires a bearer token', function (): void {
    $this->getJson('/api/v1/dms/folders')->assertUnauthorized();
});
