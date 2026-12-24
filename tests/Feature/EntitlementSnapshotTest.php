<?php

declare(strict_types=1);

use Magna\Dms\Contracts\WorkspaceLinker;
use Magna\Dms\Entitlements\EntitlementSnapshot;
use Magna\Dms\Entitlements\PlanAdmin;
use Magna\Testing\PluginTestCase;
use Magna\Users\User;
use Magna\Users\UserStatus;

require_once __DIR__.'/../Support/helpers.php';

/** The one shape a host reads to answer "what can this workspace's plan do". */
uses(PluginTestCase::class);

beforeEach(function (): void {
    dmsBoot();
    $this->owner = User::factory()->create(['status' => UserStatus::Active]);
    $this->workspace = app(WorkspaceLinker::class)->attach('practice', 'p-1', 'Sharma & Co', $this->owner);
    $token = $this->owner->createToken('t', ['management'], now()->addDay());
    $token->accessToken->forceFill(['scope' => 'management'])->save();
    $this->token = $token->plainTextToken;
});

it('reports a full plan on the default plan', function (): void {
    $snapshot = app(EntitlementSnapshot::class)->forWorkspace($this->workspace->id);

    expect($snapshot['enabled'])->toBeTrue()
        ->and($snapshot['features'])->toBe(['documents' => true, 'comments' => true, 'sync' => true, 'shared_workspaces' => true, 'folder_grants' => true])
        ->and($snapshot['limits'])->toBe(['files' => null, 'storage_mb' => null, 'storage_bytes' => null])
        ->and($snapshot['within_quota'])->toBeTrue();
});

it('reports a free plan as nothing at all', function (): void {
    dmsDefaultPlanOff();

    $features = app(EntitlementSnapshot::class)->forWorkspace($this->workspace->id)['features'];

    expect($features)->toBe(['documents' => false, 'comments' => false, 'sync' => false, 'shared_workspaces' => false, 'folder_grants' => false]);
});

it('carries per-feature grants and limits, found by the host record', function (): void {
    dmsDefaultPlanOff();
    app(PlanAdmin::class)->grant($this->workspace->id, true, 100, 50, null, null, ['documents.comments']);

    $snapshot = app(EntitlementSnapshot::class)->forLink('practice', 'p-1');

    expect($snapshot['features'])->toBe(['documents' => true, 'comments' => true, 'sync' => false, 'shared_workspaces' => false, 'folder_grants' => false])
        ->and($snapshot['limits'])->toBe(['files' => 50, 'storage_mb' => 100, 'storage_bytes' => 104857600])
        ->and(app(EntitlementSnapshot::class)->forLink('practice', 'missing'))->toBeNull();
});

it('serves the same shape to a member, even on a free plan, and 404s a stranger', function (): void {
    dmsDefaultPlanOff();

    $this->withToken($this->token)->getJson("/api/v1/dms/workspaces/{$this->workspace->id}/entitlements")
        ->assertOk()
        ->assertJsonPath('data.enabled', false)
        ->assertJsonPath('data.features.comments', false)
        ->assertJsonPath('data.workspace_id', $this->workspace->id);

    $stranger = User::factory()->create(['status' => UserStatus::Active]);
    $other = $stranger->createToken('t', ['management'], now()->addDay());
    $other->accessToken->forceFill(['scope' => 'management'])->save();

    $this->withToken($other->plainTextToken)->getJson("/api/v1/dms/workspaces/{$this->workspace->id}/entitlements")->assertNotFound();
});

it('refuses to add a second member when the plan has no shared workspaces', function (): void {
    app(PlanAdmin::class)->grant($this->workspace->id, true, null, null, null, null, ['documents.comments']);
    User::factory()->create(['status' => UserStatus::Active, 'email' => 'clerk@example.test']);

    $this->withToken($this->token)
        ->postJson("/api/v1/dms/workspaces/{$this->workspace->id}/members", ['email' => 'clerk@example.test', 'role' => 'member'])
        ->assertStatus(402)
        ->assertJsonPath('feature', 'documents.shared_workspaces');
});
