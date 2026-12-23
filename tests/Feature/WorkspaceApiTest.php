<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Magna\Dms\Models\WorkspaceMember;
use Magna\Dms\Tenancy\DatabaseTenantContext;
use Magna\Dms\Tenancy\WorkspaceRole;
use Magna\Testing\PluginTestCase;
use Magna\Users\User;
use Magna\Users\UserStatus;

require_once __DIR__.'/../Support/helpers.php';

/**
 * The default tenancy: a person creates a workspace, invites others, and the
 * document routes then work for them with no further setup.
 */
uses(PluginTestCase::class);

/** A signed-in user with a management token, in no workspace yet. @return array{User, string} */
function wsUser(string $email): array
{
    $user = User::factory()->create(['status' => UserStatus::Active, 'email' => $email]);
    $token = $user->createToken('dms-test', ['management'], now()->addDay());
    $token->accessToken->forceFill(['scope' => 'management'])->save();

    return [$user, $token->plainTextToken];
}

beforeEach(function (): void {
    test()->enablePlugin('magna-cms/dms');
    app('router')->getRoutes()->refreshNameLookups();
    Storage::fake('magna_dms');
});

it('lets a user with no workspace create one and use documents straight away', function (): void {
    [, $token] = wsUser('ada@example.test');

    $this->withToken($token)->getJson('/api/v1/dms/folders')->assertForbidden();
    app()->forgetScopedInstances(); // a real server starts every request with a fresh scope

    $id = $this->withToken($token)->postJson('/api/v1/dms/workspaces', ['name' => 'Acme'])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Acme')
        ->assertJsonPath('data.role', 'owner')
        ->json('data.id');

    app()->forgetScopedInstances();
    $this->withToken($token)->postJson('/api/v1/dms/folders', ['name' => 'Contracts'])->assertCreated();
    $this->withToken($token)->getJson('/api/v1/dms/workspaces')->assertJsonPath('data.0.id', $id);
});

it('adds a member by email and gives them their role', function (): void {
    [, $owner] = wsUser('owner@example.test');
    wsUser('sam@example.test');
    $id = $this->withToken($owner)->postJson('/api/v1/dms/workspaces', ['name' => 'Acme'])->json('data.id');

    $this->withToken($owner)->postJson("/api/v1/dms/workspaces/{$id}/members", ['email' => 'sam@example.test', 'role' => 'admin'])
        ->assertCreated()
        ->assertJsonPath('data.role', 'admin')
        ->assertJsonPath('data.email', 'sam@example.test');

    $this->withToken($owner)->postJson("/api/v1/dms/workspaces/{$id}/members", ['email' => 'sam@example.test', 'role' => 'member'])
        ->assertUnprocessable();
    $this->withToken($owner)->postJson("/api/v1/dms/workspaces/{$id}/members", ['email' => 'nobody@example.test', 'role' => 'member'])
        ->assertUnprocessable();
    $this->withToken($owner)->getJson("/api/v1/dms/workspaces/{$id}/members")->assertJsonCount(2, 'data');
});

it('answers 404 for a workspace the caller is not in', function (): void {
    [, $owner] = wsUser('owner@example.test');
    [, $stranger] = wsUser('stranger@example.test');
    $id = $this->withToken($owner)->postJson('/api/v1/dms/workspaces', ['name' => 'Acme'])->json('data.id');

    $this->withToken($stranger)->getJson("/api/v1/dms/workspaces/{$id}")->assertNotFound();
    $this->withToken($stranger)->getJson("/api/v1/dms/workspaces/{$id}/members")->assertNotFound();
    $this->withToken($stranger)->putJson("/api/v1/dms/workspaces/{$id}", ['name' => 'Mine'])->assertNotFound();
    $this->withToken($stranger)->getJson('/api/v1/dms/workspaces')->assertJsonCount(0, 'data');
});

it('keeps member management to owners and admins, and owner changes to owners', function (): void {
    [, $owner] = wsUser('owner@example.test');
    [$admin, $adminToken] = wsUser('admin@example.test');
    [$member, $memberToken] = wsUser('member@example.test');
    wsUser('new@example.test');
    $id = $this->withToken($owner)->postJson('/api/v1/dms/workspaces', ['name' => 'Acme'])->json('data.id');
    $this->withToken($owner)->postJson("/api/v1/dms/workspaces/{$id}/members", ['email' => 'admin@example.test', 'role' => 'admin']);
    $this->withToken($owner)->postJson("/api/v1/dms/workspaces/{$id}/members", ['email' => 'member@example.test', 'role' => 'member']);

    $this->withToken($memberToken)->postJson("/api/v1/dms/workspaces/{$id}/members", ['email' => 'new@example.test', 'role' => 'member'])->assertForbidden();
    $this->withToken($memberToken)->putJson("/api/v1/dms/workspaces/{$id}", ['name' => 'Hijack'])->assertForbidden();
    $this->withToken($memberToken)->getJson("/api/v1/dms/workspaces/{$id}/members")->assertOk();

    $this->withToken($adminToken)->postJson("/api/v1/dms/workspaces/{$id}/members", ['email' => 'new@example.test', 'role' => 'member'])->assertCreated();
    $this->withToken($adminToken)->postJson("/api/v1/dms/workspaces/{$id}/members", ['email' => 'admin@example.test', 'role' => 'owner'])->assertForbidden();
    $this->withToken($adminToken)->putJson("/api/v1/dms/workspaces/{$id}/members/{$member->getKey()}", ['role' => 'owner'])->assertForbidden();
    $this->withToken($adminToken)->putJson("/api/v1/dms/workspaces/{$id}/members/{$member->getKey()}", ['role' => 'admin'])->assertOk();
    $this->withToken($owner)->putJson("/api/v1/dms/workspaces/{$id}/members/{$admin->getKey()}", ['role' => 'owner'])->assertOk();
});

it('never leaves a workspace without an owner', function (): void {
    [$ownerUser, $owner] = wsUser('owner@example.test');
    $id = $this->withToken($owner)->postJson('/api/v1/dms/workspaces', ['name' => 'Acme'])->json('data.id');

    $this->withToken($owner)->putJson("/api/v1/dms/workspaces/{$id}/members/{$ownerUser->getKey()}", ['role' => 'admin'])->assertUnprocessable();
    $this->withToken($owner)->deleteJson("/api/v1/dms/workspaces/{$id}/members/{$ownerUser->getKey()}")->assertUnprocessable();
    expect(WorkspaceMember::query()->where('workspace_id', $id)->count())->toBe(1);
});

it('lets a member leave, and admins remove members', function (): void {
    [, $owner] = wsUser('owner@example.test');
    [$member, $memberToken] = wsUser('member@example.test');
    [$other, $otherToken] = wsUser('other@example.test');
    $id = $this->withToken($owner)->postJson('/api/v1/dms/workspaces', ['name' => 'Acme'])->json('data.id');
    $this->withToken($owner)->postJson("/api/v1/dms/workspaces/{$id}/members", ['email' => 'member@example.test', 'role' => 'member']);
    $this->withToken($owner)->postJson("/api/v1/dms/workspaces/{$id}/members", ['email' => 'other@example.test', 'role' => 'member']);

    $this->withToken($memberToken)->deleteJson("/api/v1/dms/workspaces/{$id}/members/{$other->getKey()}")->assertForbidden();
    $this->withToken($memberToken)->deleteJson("/api/v1/dms/workspaces/{$id}/members/{$member->getKey()}")->assertNoContent();
    $this->withToken($memberToken)->getJson("/api/v1/dms/workspaces/{$id}")->assertNotFound();
    $this->withToken($owner)->deleteJson("/api/v1/dms/workspaces/{$id}/members/{$other->getKey()}")->assertNoContent();
    expect($otherToken)->toBeString();
});

it('picks a workspace by header, but only one the user is really in', function (): void {
    [$user, $token] = wsUser('ada@example.test');
    [, $stranger] = wsUser('other@example.test');
    $mine = $this->withToken($token)->postJson('/api/v1/dms/workspaces', ['name' => 'First'])->json('data.id');
    $second = $this->withToken($token)->postJson('/api/v1/dms/workspaces', ['name' => 'Second'])->json('data.id');
    $foreign = $this->withToken($stranger)->postJson('/api/v1/dms/workspaces', ['name' => 'Theirs'])->json('data.id');

    expect((new DatabaseTenantContext)->workspaceIdFor($user))->toBe($mine)
        ->and((new DatabaseTenantContext($second))->workspaceIdFor($user))->toBe($second)
        ->and((new DatabaseTenantContext($foreign))->workspaceIdFor($user))->toBeNull()
        ->and((new DatabaseTenantContext($second))->roleIn($user, $second))->toBe(WorkspaceRole::Owner);

    app()->forgetScopedInstances();
    $this->withToken($token)->withHeader('X-Workspace-Id', $second)->postJson('/api/v1/dms/folders', ['name' => 'In second'])->assertCreated();
    app()->forgetScopedInstances();
    $this->withToken($token)->withHeader('X-Workspace-Id', $foreign)->getJson('/api/v1/dms/folders')->assertForbidden();
});
