<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Magna\Dms\Contracts\ClientDocuments;
use Magna\Dms\Contracts\ClientSharing;
use Magna\Dms\Contracts\WithholdsDocuments;
use Magna\Dms\Exceptions\ClientShareRefused;
use Magna\Dms\Models\AccessLogEntry;
use Magna\Dms\Models\Document;
use Magna\Dms\Models\Folder;
use Magna\Dms\Services\DocumentService;
use Magna\Dms\Tenancy\WorkspaceRole;
use Magna\Testing\PluginTestCase;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

require_once __DIR__.'/../Support/helpers.php';

uses(PluginTestCase::class);

beforeEach(function (): void {
    dmsBoot();
    [$this->owner, $this->token] = dmsMember('ws-1');

    $client = static function (string $ref): Folder {
        $folder = dmsFolder('ws-1', $ref);
        $folder->forceFill(['client_ref' => $ref, 'client_name' => $ref])->save();

        return $folder;
    };
    $this->folderA = $client('client-a');
    $this->folderB = $client('client-b');
    $this->loose = dmsFolder('ws-1', 'Signed documents');

    $this->file = static fn (Folder $folder, string $name = 'return.pdf'): Document => app(DocumentService::class)
        ->upload($folder, UploadedFile::fake()->create($name, 3), null, 'staff only note', null, null);

    $this->share = fn (Document $document, string $ref) => app(ClientSharing::class)->share('ws-1', $document->id, $ref, $this->owner);
    $this->seenBy = static fn (string $ref): array => array_map(static fn ($d): string => $d->documentId, app(ClientDocuments::class)->sharedWith('ws-1', $ref));
});

it('shows nothing until shared, and nothing again once unshared', function (): void {
    $document = ($this->file)($this->folderA);

    expect(($this->seenBy)('client-a'))->toBe([])
        ->and(app(ClientDocuments::class)->download('ws-1', 'client-a', $document->id))->toBeNull();

    ($this->share)($document, 'client-a');
    $listed = app(ClientDocuments::class)->sharedWith('ws-1', 'client-a');

    expect($listed)->toHaveCount(1)
        ->and($listed[0]->fileName)->toBe('return.pdf')
        ->and($listed[0]->sharedAt)->not->toBeNull()
        ->and(app(ClientDocuments::class)->download('ws-1', 'client-a', $document->id, '10.0.0.1'))->not->toBeNull()
        ->and(AccessLogEntry::acrossAllWorkspaces()->where('action', 'client_download')->count())->toBe(1);

    app(ClientSharing::class)->unshare('ws-1', $document->id, 'client-b', $this->owner);

    expect(($this->seenBy)('client-a'))->toBe([$document->id]);

    app(ClientSharing::class)->unshare('ws-1', $document->id, 'client-a', $this->owner);
    app(ClientSharing::class)->unshare('ws-1', $document->id, 'client-a', $this->owner);

    expect(($this->seenBy)('client-a'))->toBe([])
        ->and(AccessLogEntry::acrossAllWorkspaces()->where('action', 'client_unshare')->count())->toBe(1);
});

it('never lists or serves one client\'s documents to another', function (): void {
    $mine = ($this->file)($this->folderA);
    $theirs = ($this->file)($this->folderB);
    $signed = ($this->file)($this->loose);
    ($this->share)($mine, 'client-a');
    ($this->share)($theirs, 'client-b');
    ($this->share)($signed, 'client-a');

    expect(($this->seenBy)('client-a'))->toEqualCanonicalizing([$mine->id, $signed->id])
        ->and(($this->seenBy)('client-b'))->toBe([$theirs->id])
        ->and(app(ClientDocuments::class)->download('ws-1', 'client-b', $mine->id))->toBeNull()
        ->and(app(ClientDocuments::class)->sharedWith('ws-2', 'client-a'))->toBe([])
        ->and(fn () => ($this->share)($theirs, 'client-a'))->toThrow(ClientShareRefused::class, 'another client')
        ->and(app(ClientSharing::class)->folderClientRef('ws-1', $signed->id))->toBeNull()
        ->and(app(ClientSharing::class)->folderClientRef('ws-1', $mine->id))->toBe('client-a');
});

it('drops a share when the document moves under another client', function (): void {
    $document = ($this->file)($this->folderA);
    ($this->share)($document, 'client-a');

    $document->forceFill(['folder_id' => $this->folderB->id])->save();

    expect(($this->seenBy)('client-a'))->toBe([])->and(($this->seenBy)('client-b'))->toBe([]);
});

it('keeps held documents out, shared before or after the hold', function (): void {
    $shared = ($this->file)($this->folderA);
    $waiting = ($this->file)($this->folderA, 'upload.pdf');
    ($this->share)($shared, 'client-a');

    $holds = new class implements WithholdsDocuments
    {
        /** @var list<string> */
        public array $ids = [];

        public function withheld(string $workspaceId, array $documentIds): array
        {
            return array_values(array_intersect($documentIds, $this->ids));
        }
    };
    $holds->ids = [$shared->id, $waiting->id];
    app()->instance(WithholdsDocuments::class, $holds);

    expect(($this->seenBy)('client-a'))->toBe([])
        ->and(app(ClientDocuments::class)->download('ws-1', 'client-a', $shared->id))->toBeNull()
        ->and(fn () => ($this->share)($waiting, 'client-a'))->toThrow(ClientShareRefused::class, 'not been accepted');
});

it('hides deleted documents and a workspace without documents', function (): void {
    $document = ($this->file)($this->folderA);
    ($this->share)($document, 'client-a');

    dmsGrant('ws-1', enabled: false);
    expect(($this->seenBy)('client-a'))->toBe([]);

    dmsGrant('ws-1');
    $document->delete();
    expect(($this->seenBy)('client-a'))->toBe([])
        ->and(Storage::disk('magna_dms')->allFiles())->not->toBe([]);
});

it('needs edit permission in the same workspace to share', function (): void {
    $document = ($this->file)($this->folderA);
    [$member] = dmsMember('ws-1', WorkspaceRole::Member);
    [$outsider] = dmsMember('ws-2');

    expect(fn () => app(ClientSharing::class)->share('ws-1', $document->id, 'client-a', $outsider))->toThrow(NotFoundHttpException::class)
        ->and(fn () => app(ClientSharing::class)->share('ws-1', $document->id, 'client-a', $member))->toThrow(NotFoundHttpException::class)
        ->and(($this->seenBy)('client-a'))->toBe([]);
});

it('reports the shared client on the document resource', function (): void {
    $document = ($this->file)($this->folderA);
    ($this->share)($document, 'client-a');

    $this->withToken($this->token)->getJson('/api/v1/dms/documents/'.$document->id)
        ->assertOk()
        ->assertJsonPath('data.shared_client_ref', 'client-a');
});
