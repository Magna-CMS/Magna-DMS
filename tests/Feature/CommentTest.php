<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Magna\Dms\Entitlements\PlanAdmin;
use Magna\Dms\Events\CommentPosted;
use Magna\Dms\Events\FolderCommentPosted;
use Magna\Dms\Models\Assignment;
use Magna\Dms\Models\Comment;
use Magna\Dms\Models\Document;
use Magna\Dms\Models\WorkspaceMember;
use Magna\Dms\Services\DocumentDeletionService;
use Magna\Dms\Tenancy\WorkspaceRole;
use Magna\Testing\PluginTestCase;
use Magna\Users\User;
use Magna\Users\UserStatus;

require_once __DIR__.'/../Support/helpers.php';

/** Staff comments: any viewer posts, only the author rewrites, author or admin removes. */
uses(PluginTestCase::class);

const COMMENT_WS = '01COMMENTWSAAAAAAAAAAAAAAA';

beforeEach(function (): void {
    dmsBoot();
    [$this->owner, $this->ownerToken] = dmsMember(COMMENT_WS);
    $this->folder = dmsFolder(COMMENT_WS);
    $this->document = Document::acrossAllWorkspaces()->create([
        'workspace_id' => COMMENT_WS, 'folder_id' => $this->folder->id, 'title' => 'ITR 2026',
    ]);
});

it('posts, lists and reports who may change each comment', function (): void {
    $this->withToken($this->ownerToken)
        ->postJson("/api/v1/dms/documents/{$this->document->id}/comments", ['body' => 'Check Form 26AS'])
        ->assertCreated()
        ->assertJsonPath('data.body', 'Check Form 26AS')
        ->assertJsonPath('data.author.id', (string) $this->owner->getKey())
        ->assertJsonPath('data.can_edit', true)
        ->assertJsonPath('data.can_delete', true);

    $this->withToken($this->ownerToken)->getJson("/api/v1/dms/documents/{$this->document->id}/comments")
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('lets a view-only member comment but not rewrite or remove another person\'s', function (): void {
    [$viewerUser, $viewer] = dmsMember(COMMENT_WS, WorkspaceRole::Member);
    $comment = Comment::acrossAllWorkspaces()->create([
        'workspace_id' => COMMENT_WS, 'document_id' => $this->document->id,
        'user_id' => (string) $this->owner->getKey(), 'body' => 'Original',
    ]);
    // A plain member sees nothing until a folder grant exists.
    $this->withToken($viewer)->getJson("/api/v1/dms/documents/{$this->document->id}/comments")->assertNotFound();

    Assignment::acrossAllWorkspaces()->create([
        'workspace_id' => COMMENT_WS, 'assignable_type' => 'folder', 'assignable_id' => $this->folder->id,
        'user_id' => (string) $viewerUser->getKey(),
        'permission' => 'view',
    ]);

    $this->withToken($viewer)->postJson("/api/v1/dms/documents/{$this->document->id}/comments", ['body' => 'Noted'])->assertCreated();
    $this->withToken($viewer)->putJson("/api/v1/dms/comments/{$comment->id}", ['body' => 'Hijack'])->assertForbidden();
    $this->withToken($viewer)->deleteJson("/api/v1/dms/comments/{$comment->id}")->assertForbidden();
});

it('stamps an edit, lets an admin remove but not rewrite, and notes new mentions only', function (): void {
    Event::fake([CommentPosted::class]);
    [$admin, $adminToken] = dmsMember(COMMENT_WS, WorkspaceRole::Admin);
    $named = User::factory()->create(['status' => UserStatus::Active]);
    WorkspaceMember::query()->create(['workspace_id' => COMMENT_WS, 'user_id' => (string) $named->getKey(), 'role' => 'member']);
    $outsider = User::factory()->create(['status' => UserStatus::Active]);

    $id = $this->withToken($this->ownerToken)
        ->postJson("/api/v1/dms/documents/{$this->document->id}/comments", [
            'body' => 'cc', 'mentions' => [(string) $named->getKey(), (string) $outsider->getKey()],
        ])
        ->assertCreated()
        ->assertJsonCount(1, 'data.mentions')
        ->json('data.id');

    Event::assertDispatched(CommentPosted::class, fn (CommentPosted $e): bool => $e->mentioned === [(string) $named->getKey()]);

    $this->withToken($this->ownerToken)->putJson("/api/v1/dms/comments/{$id}", [
        'body' => 'cc fixed', 'mentions' => [(string) $named->getKey()],
    ])->assertOk()->assertJsonPath('data.body', 'cc fixed');

    expect(Comment::acrossAllWorkspaces()->find($id)?->edited_at)->not->toBeNull();
    Event::assertDispatchedTimes(CommentPosted::class, 1);

    $this->withToken($adminToken)->putJson("/api/v1/dms/comments/{$id}", ['body' => 'rewrite'])->assertForbidden();
    $this->withToken($adminToken)->deleteJson("/api/v1/dms/comments/{$id}")->assertOk();
});

it('answers 402 when the plan does not carry comments, and 404 across workspaces', function (): void {
    dmsGrant(COMMENT_WS);
    app(PlanAdmin::class)->grant(COMMENT_WS, true, null, null, null, null, []);

    $this->withToken($this->ownerToken)->getJson("/api/v1/dms/documents/{$this->document->id}/comments")
        ->assertStatus(402)
        ->assertJsonPath('feature', 'documents.comments');

    app(PlanAdmin::class)->revoke(COMMENT_WS);
    [, $stranger] = dmsMember('01OTHERWSAAAAAAAAAAAAAAAAA');

    $this->withToken($stranger)->getJson("/api/v1/dms/documents/{$this->document->id}/comments")->assertNotFound();
});

it('removes a document\'s comments when it is purged', function (): void {
    Comment::acrossAllWorkspaces()->create([
        'workspace_id' => COMMENT_WS, 'document_id' => $this->document->id, 'user_id' => null, 'body' => 'x',
    ]);

    app(DocumentDeletionService::class)->purge($this->document, null, null);

    expect(Comment::acrossAllWorkspaces()->count())->toBe(0);
});

it('comments on a folder: post, list, rewrite, remove, counted in the overview', function (): void {
    Event::fake([FolderCommentPosted::class]);

    $id = $this->withToken($this->ownerToken)
        ->postJson("/api/v1/dms/folders/{$this->folder->id}/comments", ['body' => 'Engagement letter signed'])
        ->assertCreated()
        ->assertJsonPath('data.folder_id', $this->folder->id)
        ->assertJsonPath('data.document_id', null)
        ->json('data.id');

    Event::assertDispatched(FolderCommentPosted::class);

    $this->withToken($this->ownerToken)->getJson("/api/v1/dms/folders/{$this->folder->id}/comments")
        ->assertOk()
        ->assertJsonCount(1, 'data');
    // Folder comments stay off the document thread.
    $this->withToken($this->ownerToken)->getJson("/api/v1/dms/documents/{$this->document->id}/comments")
        ->assertJsonCount(0, 'data');

    $this->withToken($this->ownerToken)->getJson("/api/v1/dms/folders/{$this->folder->id}")
        ->assertJsonPath('overview.comments', 1);

    $this->withToken($this->ownerToken)->putJson("/api/v1/dms/comments/{$id}", ['body' => 'Letter signed 4 Jan'])
        ->assertOk()
        ->assertJsonPath('data.body', 'Letter signed 4 Jan');
    $this->withToken($this->ownerToken)->deleteJson("/api/v1/dms/comments/{$id}")->assertOk();
    expect(Comment::acrossAllWorkspaces()->count())->toBe(0);
});

it('hides a folder thread from a member without access and gates it on the plan feature', function (): void {
    [, $member] = dmsMember(COMMENT_WS, WorkspaceRole::Member);

    $this->withToken($member)->getJson("/api/v1/dms/folders/{$this->folder->id}/comments")->assertNotFound();

    dmsGrant(COMMENT_WS);
    app(PlanAdmin::class)->grant(COMMENT_WS, true, null, null, null, null, []);
    $this->withToken($this->ownerToken)
        ->postJson("/api/v1/dms/folders/{$this->folder->id}/comments", ['body' => 'x'])
        ->assertStatus(402);
});
