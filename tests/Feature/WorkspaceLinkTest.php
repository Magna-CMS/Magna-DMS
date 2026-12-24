<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Magna\Dms\Contracts\ClientFolders;
use Magna\Dms\Contracts\WorkspaceLinker;
use Magna\Dms\Models\Folder;
use Magna\Dms\Models\Workspace;
use Magna\Dms\Tenancy\WorkspaceRole;
use Magna\Testing\PluginTestCase;
use Magna\Users\User;
use Magna\Users\UserStatus;

require_once __DIR__.'/../Support/helpers.php';

/**
 * A host record gets one workspace, found again by its own id; a client is a
 * labelled top-level folder whose sub-folders inherit the label.
 */
uses(PluginTestCase::class);

beforeEach(function (): void {
    test()->enablePlugin('magna-cms/dms');
    app('router')->getRoutes()->refreshNameLookups();
    Storage::fake('magna_dms');
    $this->owner = User::factory()->create(['status' => UserStatus::Active]);
});

it('attaches one workspace per host record and is idempotent', function (): void {
    $linker = app(WorkspaceLinker::class);

    $first = $linker->attach('practice', 'p-1', 'Sharma & Co', $this->owner);
    $again = $linker->attach('practice', 'p-1', 'Renamed', $this->owner);
    $other = $linker->attach('practice', 'p-2', 'Verma LLP', $this->owner);

    expect($again->id)->toBe($first->id)
        ->and($again->name)->toBe('Sharma & Co')
        ->and($other->id)->not->toBe($first->id)
        ->and($linker->find('practice', 'p-1')?->id)->toBe($first->id)
        ->and($linker->find('practice', 'nope'))->toBeNull()
        ->and($first->members()->count())->toBe(1);
});

it('adds members once and unlinks without losing the workspace', function (): void {
    $linker = app(WorkspaceLinker::class);
    $workspace = $linker->attach('practice', 'p-1', 'Sharma & Co', $this->owner);
    $clerk = User::factory()->create(['status' => UserStatus::Active]);

    $a = $linker->ensureMember($workspace, $clerk, WorkspaceRole::Member);
    $b = $linker->ensureMember($workspace, $clerk, WorkspaceRole::Admin);

    expect($b->id)->toBe($a->id)->and($b->role)->toBe('member');

    $linker->detach('practice', 'p-1');

    expect($linker->find('practice', 'p-1'))->toBeNull()
        ->and(Workspace::query()->find($workspace->id))->not->toBeNull();
});

it('keeps one folder per client and reports the link on the workspace', function (): void {
    $workspace = app(WorkspaceLinker::class)->attach('practice', 'p-1', 'Sharma & Co', $this->owner);
    $clients = app(ClientFolders::class);

    $folder = $clients->ensure($workspace->id, 'client-9', 'Acme Traders', $this->owner);
    $same = $clients->ensure($workspace->id, 'client-9', 'Acme Traders Pvt', $this->owner);

    expect($same->id)->toBe($folder->id)
        ->and($same->client_name)->toBe('Acme Traders Pvt')
        ->and($clients->all($workspace->id))->toHaveCount(1)
        ->and($clients->find($workspace->id, 'client-x'))->toBeNull();

    $token = $this->owner->createToken('t', ['management'], now()->addDay());
    $token->accessToken->forceFill(['scope' => 'management'])->save();

    $this->withToken($token->plainTextToken)->getJson('/api/v1/dms/workspaces/'.$workspace->id)
        ->assertOk()
        ->assertJsonPath('data.external_type', 'practice')
        ->assertJsonPath('data.external_id', 'p-1');
});

it('lists clients, filters folders by client and lets sub-folders inherit the client', function (): void {
    $workspace = app(WorkspaceLinker::class)->attach('practice', 'p-1', 'Sharma & Co', $this->owner);
    $token = $this->owner->createToken('t', ['management'], now()->addDay());
    $token->accessToken->forceFill(['scope' => 'management'])->save();
    $bearer = $token->plainTextToken;

    $created = $this->withToken($bearer)->postJson('/api/v1/dms/clients', ['client_ref' => 'c-1', 'name' => 'Acme'])
        ->assertCreated()
        ->assertJsonPath('data.client_ref', 'c-1');
    $this->withToken($bearer)->postJson('/api/v1/dms/clients', ['client_ref' => 'c-1', 'name' => 'Acme'])->assertOk();
    $this->withToken($bearer)->postJson('/api/v1/dms/folders', ['name' => 'Internal'])->assertCreated();

    $this->withToken($bearer)->getJson('/api/v1/dms/clients')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Acme');

    $this->withToken($bearer)->getJson('/api/v1/dms/folders?client_ref=c-1')->assertJsonCount(1, 'data');

    $child = $this->withToken($bearer)
        ->postJson('/api/v1/dms/folders', ['name' => 'GST 2026', 'parent_id' => $created->json('data.folder_id')])
        ->assertCreated()
        ->assertJsonPath('data.client_ref', 'c-1');

    expect(Folder::acrossAllWorkspaces()->find($child->json('data.id'))?->workspace_id)->toBe($workspace->id);
});

it('lets only an owner or admin create a client', function (): void {
    $workspace = app(WorkspaceLinker::class)->attach('practice', 'p-1', 'Sharma & Co', $this->owner);
    $clerk = User::factory()->create(['status' => UserStatus::Active]);
    app(WorkspaceLinker::class)->ensureMember($workspace, $clerk, WorkspaceRole::Member);
    $token = $clerk->createToken('t', ['management'], now()->addDay());
    $token->accessToken->forceFill(['scope' => 'management'])->save();

    $this->withToken($token->plainTextToken)->postJson('/api/v1/dms/clients', ['client_ref' => 'c-1', 'name' => 'Acme'])
        ->assertForbidden();
});
