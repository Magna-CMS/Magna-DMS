<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Magna\Dms\Contracts\WorkspaceLinker;
use Magna\Dms\Contracts\WorkspaceRevoker;
use Magna\Dms\Models\Assignment;
use Magna\Dms\Support\AssignableType;
use Magna\Dms\Support\AssignmentPermission;
use Magna\Dms\Support\ModelId;
use Magna\Dms\Tenancy\WorkspaceRole;
use Magna\Testing\PluginTestCase;
use Magna\Users\User;
use Magna\Users\UserStatus;

require_once __DIR__.'/../Support/helpers.php';

uses(PluginTestCase::class);

beforeEach(function (): void {
    dmsBoot();
    $this->owner = User::factory()->create(['status' => UserStatus::Active]);
    $this->staff = User::factory()->create(['status' => UserStatus::Active]);
    $this->workspace = app(WorkspaceLinker::class)->attach('practice', 'p-1', 'Sharma & Co', $this->owner);
    app(WorkspaceLinker::class)->ensureMember($this->workspace, $this->staff, WorkspaceRole::Member);

    foreach ([$this->owner, $this->staff] as $user) {
        Assignment::acrossAllWorkspaces()->create(['workspace_id' => $this->workspace->id, 'assignable_type' => AssignableType::Folder, 'assignable_id' => (string) Str::ulid(), 'user_id' => ModelId::of($user), 'permission' => AssignmentPermission::View]);
    }

    $this->roster = fn (): array => $this->workspace->members()->pluck('role', 'user_id')->all();
    $this->grants = fn (User $user): int => Assignment::acrossAllWorkspaces()->where('user_id', ModelId::of($user))->count();
});

it('removes the membership and assignments of that person only', function (): void {
    expect(app(WorkspaceRevoker::class)->revoke($this->workspace, ModelId::of($this->staff)))->toBeTrue()
        ->and(($this->roster)())->toBe([ModelId::of($this->owner) => 'owner'])
        ->and(($this->grants)($this->staff))->toBe(0)
        ->and(($this->grants)($this->owner))->toBe(1)
        ->and(app(WorkspaceRevoker::class)->revoke($this->workspace, ModelId::of($this->staff)))->toBeTrue();
});

it('keeps a sole owner without a successor, but still drops their assignments', function (): void {
    expect(app(WorkspaceRevoker::class)->revoke($this->workspace, ModelId::of($this->owner)))->toBeFalse()
        ->and(($this->roster)())->toHaveKey(ModelId::of($this->owner))
        ->and(($this->grants)($this->owner))->toBe(0);
});

it('makes the successor owner before a sole owner leaves', function (): void {
    expect(app(WorkspaceRevoker::class)->revoke($this->workspace, ModelId::of($this->owner), $this->staff))->toBeTrue()
        ->and(($this->roster)())->toBe([ModelId::of($this->staff) => 'owner']);
});
