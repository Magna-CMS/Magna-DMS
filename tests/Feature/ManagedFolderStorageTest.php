<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Magna\Dms\Contracts\ManagedFolderStorage;
use Magna\Dms\Exceptions\EntitlementException;
use Magna\Dms\Models\Document;
use Magna\Dms\Models\DocumentVersion;
use Magna\Dms\Models\Folder;
use Magna\Dms\Support\FolderPath;
use Magna\Dms\Support\FolderSegment;
use Magna\Testing\PluginTestCase;

require_once __DIR__.'/../Support/helpers.php';

/**
 * The plugin-facing storage contract another plugin calls to file bytes into a
 * workspace's folders.
 */
uses(PluginTestCase::class);

const CU_WORKSPACE = '01WORKSPACEAAAAAAAAAAAAAAA';

function cuTarget(string $workspace = CU_WORKSPACE, string $client = 'client-1', string $request = 'req-1'): FolderPath
{
    return new FolderPath($workspace, [
        new FolderSegment('client-uploads', 'Client uploads'),
        new FolderSegment('client:'.$client, 'Acme Traders'),
        new FolderSegment('request:'.$client.':'.$request, 'FY25 documents'),
    ]);
}

beforeEach(function (): void {
    dmsBoot();
    dmsGrant(CU_WORKSPACE);
    $this->storage = app(ManagedFolderStorage::class);
});

it('files an upload under Client uploads / client / request', function (): void {
    $stored = $this->storage->store(cuTarget(), UploadedFile::fake()->createWithContent('invoice.pdf', 'pdf-bytes'));

    $request = Folder::acrossAllWorkspaces()->findOrFail($stored->folderId);
    $client = Folder::acrossAllWorkspaces()->findOrFail($request->parent_id);
    $root = Folder::acrossAllWorkspaces()->findOrFail($client->parent_id);

    expect($request->name)->toBe('FY25 documents')
        ->and($client->name)->toBe('Acme Traders')
        ->and($root->name)->toBe('Client uploads')
        ->and($root->parent_id)->toBeNull()
        ->and($stored->fileName)->toBe('invoice.pdf')
        ->and($stored->sizeBytes)->toBe(9)
        ->and($stored->sha256)->toBe(hash('sha256', 'pdf-bytes'));

    expect(Document::acrossAllWorkspaces()->findOrFail($stored->documentId)->folder_id)->toBe($stored->folderId);
    Storage::disk('magna_dms')->assertExists(DocumentVersion::acrossAllWorkspaces()->findOrFail($stored->versionId)->storage_path);
});

it('reuses the same folders for the same client and request', function (): void {
    $first = $this->storage->store(cuTarget(), UploadedFile::fake()->create('a.pdf', 4));
    $second = $this->storage->store(cuTarget(), UploadedFile::fake()->create('b.pdf', 4));
    $otherRequest = $this->storage->store(cuTarget(request: 'req-2'), UploadedFile::fake()->create('c.pdf', 4));
    $otherClient = $this->storage->store(cuTarget(client: 'client-2'), UploadedFile::fake()->create('d.pdf', 4));

    expect($second->folderId)->toBe($first->folderId)
        ->and($otherRequest->folderId)->not->toBe($first->folderId)
        ->and($otherClient->folderId)->not->toBe($first->folderId);

    // One shared root, two client folders, three request folders.
    expect(Folder::acrossAllWorkspaces()->where('system_key', 'client-uploads')->count())->toBe(1)
        ->and(Folder::acrossAllWorkspaces()->count())->toBe(1 + 2 + 3);
    expect($this->storage->folderFor(cuTarget()))->toBe($first->folderId);
});

it('keeps two workspaces\' client folders apart even for identical keys', function (): void {
    dmsGrant('01WORKSPACEBBBBBBBBBBBBBBB');

    $a = $this->storage->store(cuTarget(), UploadedFile::fake()->create('a.pdf', 4));
    $b = $this->storage->store(cuTarget('01WORKSPACEBBBBBBBBBBBBBBB'), UploadedFile::fake()->create('a.pdf', 4));

    expect($a->folderId)->not->toBe($b->folderId)
        ->and(Folder::acrossAllWorkspaces()->findOrFail($b->folderId)->workspace_id)->toBe('01WORKSPACEBBBBBBBBBBBBBBB')
        ->and(Document::acrossAllWorkspaces()->findOrFail($b->documentId)->workspace_id)->toBe('01WORKSPACEBBBBBBBBBBBBBBB');
});

it('refuses the upload when documents are not enabled for the workspace', function (): void {
    dmsDefaultPlanOff();

    expect(fn () => $this->storage->store(cuTarget('01WORKSPACEBBBBBBBBBBBBBBB'), UploadedFile::fake()->create('a.pdf', 4)))
        ->toThrow(EntitlementException::class, 'not enabled');

    expect(Document::acrossAllWorkspaces()->count())->toBe(0)
        ->and(Storage::disk('magna_dms')->allFiles())->toBe([]);
});

it('stops at the workspace\'s limits and frees them when a file is discarded', function (): void {
    dmsGrant(CU_WORKSPACE, files: 1);

    $stored = $this->storage->store(cuTarget(), UploadedFile::fake()->create('a.pdf', 4));

    expect(fn () => $this->storage->store(cuTarget(), UploadedFile::fake()->create('b.pdf', 4)))
        ->toThrow(EntitlementException::class, 'file limit');

    $path = DocumentVersion::acrossAllWorkspaces()->findOrFail($stored->versionId)->storage_path;
    $this->storage->discard(CU_WORKSPACE, $stored->documentId);

    Storage::disk('magna_dms')->assertMissing($path);
    expect(Document::acrossAllWorkspaces()->withTrashed()->count())->toBe(0);

    $this->storage->store(cuTarget(), UploadedFile::fake()->create('b.pdf', 4));
});

it('will not discard another workspace\'s file', function (): void {
    $stored = $this->storage->store(cuTarget(), UploadedFile::fake()->create('a.pdf', 4));

    $this->storage->discard('01WORKSPACEBBBBBBBBBBBBBBB', $stored->documentId);

    expect(Document::acrossAllWorkspaces()->whereKey($stored->documentId)->exists())->toBeTrue();
});

it('shows client uploads to the workspace\'s owner through the API like any other folder', function (): void {
    [, $token] = dmsMember(CU_WORKSPACE);
    $stored = $this->storage->store(cuTarget(), UploadedFile::fake()->create('a.pdf', 4));

    $this->withToken($token)->getJson('/api/v1/dms/folders/'.$stored->folderId.'/documents')
        ->assertOk()->assertJsonPath('data.0.id', $stored->documentId);
});
