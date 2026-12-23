<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Magna\Dms\Tenancy\WorkspaceRole;
use Magna\Testing\PluginTestCase;
use Magna\Users\User;
use Magna\Users\UserStatus;

require_once __DIR__.'/../Support/helpers.php';

/**
 * The web portal: a signed-in session gets the shell and a short-lived API
 * token; the folder and document responses carry what the screens draw from.
 */
uses(PluginTestCase::class);

beforeEach(function (): void {
    test()->enablePlugin('magna-cms/dms');
    app('router')->getRoutes()->refreshNameLookups();
    Storage::fake('magna_dms');
});

function portalUser(string $email): User
{
    return User::factory()->create(['status' => UserStatus::Active, 'email' => $email]);
}

it('sends an anonymous visitor to sign in rather than serving the portal', function (): void {
    $this->get('/dms')->assertRedirect();
    $this->postJson('/dms/app/token')->assertUnauthorized();
});

it('serves the built shell to a signed-in user with a restrictive policy', function (): void {
    $response = $this->actingAs(portalUser('ada@example.test'))->get('/dms/folder/anything');

    $response->assertOk();
    expect($response->headers->get('Content-Security-Policy'))->toContain("default-src 'self'")
        ->and((string) $response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->getContent())->toContain('id="app"');
});

it('mints a management token that opens the API', function (): void {
    $user = portalUser('ada@example.test');

    $token = $this->actingAs($user)->postJson('/dms/app/token')
        ->assertOk()
        ->json('token');

    expect($token)->toBeString()->not->toBe('');

    app()->forgetScopedInstances();
    auth()->forgetGuards();

    $this->withToken($token)->getJson('/api/v1/dms/me')
        ->assertOk()
        ->assertJsonPath('data.user.email', 'ada@example.test')
        ->assertJsonPath('data.workspaces', []);
});

it('refuses to serve files outside the built bundle', function (): void {
    $user = portalUser('ada@example.test');

    $this->actingAs($user)->get('/dms/app/..%2F..%2Fcomposer.json')->assertNotFound();
    $this->actingAs($user)->get('/dms/app/nope.php')->assertNotFound();
});

it('tells the portal who is signed in, which workspaces they are in and their role', function (): void {
    $user = portalUser('ada@example.test');
    $token = $user->createToken('t', ['management'], now()->addDay());
    $token->accessToken->forceFill(['scope' => 'management'])->save();

    $workspace = $this->withToken($token->plainTextToken)
        ->postJson('/api/v1/dms/workspaces', ['name' => 'Acme'])
        ->assertCreated()
        ->json('data.id');

    app()->forgetScopedInstances();

    $this->withToken($token->plainTextToken)->getJson('/api/v1/dms/me')
        ->assertOk()
        ->assertJsonPath('data.current_workspace_id', $workspace)
        ->assertJsonPath('data.workspaces.0.name', 'Acme')
        ->assertJsonPath('data.workspaces.0.role', WorkspaceRole::Owner->value);
});

it('gives each folder and document the caller\'s permission and a breadcrumb trail', function (): void {
    $user = portalUser('ada@example.test');
    $token = $user->createToken('t', ['management'], now()->addDay());
    $token->accessToken->forceFill(['scope' => 'management'])->save();
    $bearer = $token->plainTextToken;

    $this->withToken($bearer)->postJson('/api/v1/dms/workspaces', ['name' => 'Acme'])->assertCreated();
    app()->forgetScopedInstances();

    $parent = $this->withToken($bearer)->postJson('/api/v1/dms/folders', ['name' => 'Contracts'])
        ->assertCreated()
        ->assertJsonPath('data.permission', 'manage')
        ->json('data.id');
    app()->forgetScopedInstances();

    $child = $this->withToken($bearer)->postJson('/api/v1/dms/folders', ['name' => '2026', 'parent_id' => $parent])
        ->assertCreated()
        ->json('data.id');
    app()->forgetScopedInstances();

    $this->withToken($bearer)->getJson('/api/v1/dms/folders/'.$child)
        ->assertOk()
        ->assertJsonPath('breadcrumbs.0.name', 'Contracts')
        ->assertJsonPath('breadcrumbs.1.name', '2026');
});
