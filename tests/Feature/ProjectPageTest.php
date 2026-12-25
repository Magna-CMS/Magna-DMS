<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Magna\Dms\Entitlements\PlanAdmin;
use Magna\Dms\Events\DocumentExpiring;
use Magna\Dms\Events\GrantExpiring;
use Magna\Dms\Models\Assignment;
use Magna\Dms\Models\Comment;
use Magna\Dms\Models\Document;
use Magna\Dms\Models\Folder;
use Magna\Dms\Models\WorkspaceMember;
use Magna\Dms\Services\ExpiryScanner;
use Magna\Dms\Tenancy\WorkspaceRole;
use Magna\Testing\PluginTestCase;

require_once __DIR__.'/../Support/helpers.php';

/** Folder metadata, time-limited grants, search, summary, expiry and reports. */
uses(PluginTestCase::class);

const PAGE_WS = '01PAGEWSAAAAAAAAAAAAAAAAAA';

beforeEach(function (): void {
    dmsBoot();
    dmsGrant(PAGE_WS, 100, 50);

    [$this->owner, $this->ownerToken] = dmsMember(PAGE_WS, WorkspaceRole::Owner);
    [$this->member, $this->memberToken] = dmsMember(PAGE_WS, WorkspaceRole::Member);
    WorkspaceMember::query()->create(['workspace_id' => PAGE_WS, 'user_id' => (string) $this->owner->getKey(), 'role' => 'owner']);
    WorkspaceMember::query()->create(['workspace_id' => PAGE_WS, 'user_id' => (string) $this->member->getKey(), 'role' => 'member']);

    $this->client = $this->withToken($this->ownerToken)
        ->postJson('/api/v1/dms/folders', ['name' => 'Acme Traders', 'description' => 'GST + audit', 'status' => 'active', 'starts_at' => '2026-04-01', 'expires_at' => '2027-03-31'])
        ->assertCreated()
        ->assertJsonPath('data.description', 'GST + audit')
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.expires_at', '2027-03-31')
        ->json('data.id');
    Folder::acrossAllWorkspaces()->whereKey($this->client)->update(['client_ref' => 'c-1', 'client_name' => 'Acme Traders']);

    $this->other = dmsFolder(PAGE_WS, 'Private Ledger');
    $this->sub = $this->withToken($this->ownerToken)->postJson('/api/v1/dms/folders', ['name' => 'Invoices', 'parent_id' => $this->client])->assertCreated()->json('data.id');
    $this->doc = $this->withToken($this->ownerToken)
        ->postJson("/api/v1/dms/folders/{$this->sub}/documents", ['file' => UploadedFile::fake()->create('invoice.pdf', 8, 'application/pdf'), 'description' => 'march invoice'])
        ->assertCreated()->json('data.id');
    $this->secret = $this->withToken($this->ownerToken)
        ->postJson("/api/v1/dms/folders/{$this->other->id}/documents", ['file' => UploadedFile::fake()->create('invoice-secret.pdf', 4, 'application/pdf')])
        ->assertCreated()->json('data.id');
});

function pageGrant(string $folderId, array $body): void
{
    test()->withToken(test()->ownerToken)
        ->postJson("/api/v1/dms/folders/{$folderId}/assignments", ['user_id' => (string) test()->member->getKey(), ...$body])
        ->assertCreated();
}

it('updates folder metadata and keeps untouched fields', function (): void {
    $this->withToken($this->ownerToken)->putJson("/api/v1/dms/folders/{$this->client}", ['name' => 'Acme Traders', 'status' => 'archived'])
        ->assertOk()
        ->assertJsonPath('data.status', 'archived')
        ->assertJsonPath('data.description', 'GST + audit');

    $this->withToken($this->ownerToken)->putJson("/api/v1/dms/folders/{$this->client}", ['name' => 'Acme Traders', 'status' => 'bogus'])->assertUnprocessable();
});

it('shows a project overview with people, counts and comments', function (): void {
    pageGrant($this->client, ['role' => 'editor']);
    Comment::acrossAllWorkspaces()->create(['workspace_id' => PAGE_WS, 'document_id' => $this->doc, 'user_id' => (string) $this->owner->getKey(), 'body' => 'hello']);

    $this->withToken($this->ownerToken)->getJson("/api/v1/dms/folders/{$this->client}")
        ->assertOk()
        ->assertJsonPath('overview.documents', 1)
        ->assertJsonPath('overview.documents_direct', 0)
        ->assertJsonPath('overview.recent_activity.0.action', 'upload')
        ->assertJsonPath('overview.folders', 1)
        ->assertJsonPath('overview.comments', 1)
        ->assertJsonPath('overview.people.0.role', 'editor')
        ->assertJsonPath('overview.people.0.inherited', false);
});

it('maps viewer, editor and manager onto the grant ranks and lets them cover the subtree', function (): void {
    pageGrant($this->client, ['role' => 'viewer']);

    $this->withToken($this->memberToken)->getJson("/api/v1/dms/documents/{$this->doc}")->assertOk()->assertJsonPath('data.permission', 'view');
    $this->withToken($this->memberToken)->getJson("/api/v1/dms/folders/{$this->other->id}")->assertNotFound();

    pageGrant($this->client, ['role' => 'manager']);
    $this->withToken($this->memberToken)->getJson("/api/v1/dms/documents/{$this->doc}")->assertJsonPath('data.permission', 'manage');
});

it('treats an expired grant as absent and a future one as live', function (): void {
    pageGrant($this->client, ['role' => 'viewer', 'expires_at' => now()->addDay()->toIso8601String()]);
    $this->withToken($this->memberToken)->getJson("/api/v1/dms/documents/{$this->doc}")->assertOk();

    Assignment::acrossAllWorkspaces()->update(['expires_at' => now()->subMinute()]);

    $this->withToken($this->memberToken)->getJson("/api/v1/dms/documents/{$this->doc}")->assertNotFound();
    $this->withToken($this->memberToken)->getJson('/api/v1/dms/folders')->assertJsonCount(0, 'data');
    $this->withToken($this->memberToken)->getJson('/api/v1/dms/search?q=invoice')->assertJsonCount(0, 'data');
    // The manager still sees the lapsed grant so it can be renewed.
    $this->withToken($this->ownerToken)->getJson("/api/v1/dms/folders/{$this->client}/assignments")->assertJsonPath('data.0.expired', true);
});

it('refuses a grant that already ended', function (): void {
    $this->withToken($this->ownerToken)
        ->postJson("/api/v1/dms/folders/{$this->client}/assignments", ['user_id' => (string) $this->member->getKey(), 'role' => 'viewer', 'expires_at' => now()->subDay()->toIso8601String()])
        ->assertUnprocessable();
});

it('gates grants behind the folder_grants feature', function (): void {
    app(PlanAdmin::class)->grant(PAGE_WS, true, 100, 50, null, null, ['documents.comments']);

    $this->withToken($this->ownerToken)
        ->postJson("/api/v1/dms/folders/{$this->client}/assignments", ['user_id' => (string) $this->member->getKey(), 'role' => 'viewer'])
        ->assertStatus(402)
        ->assertJsonPath('feature', 'documents.folder_grants');
});

it('searches folders and documents by name or description and respects grants', function (): void {
    $this->withToken($this->ownerToken)->getJson('/api/v1/dms/search?q=invoice')
        ->assertJsonCount(2, 'data')
        ->assertJsonCount(1, 'folders');

    $this->withToken($this->ownerToken)->getJson('/api/v1/dms/search?q=march')->assertJsonCount(1, 'data');
    $this->withToken($this->ownerToken)->getJson('/api/v1/dms/search?q=invoice&client_ref=c-1')->assertJsonCount(1, 'data');

    pageGrant($this->client, ['role' => 'viewer']);

    $this->withToken($this->memberToken)->getJson('/api/v1/dms/search?q=invoice')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $this->doc)
        ->assertJsonCount(1, 'folders');
    $this->withToken($this->memberToken)->getJson('/api/v1/dms/search?q=ledger')->assertJsonCount(0, 'folders');
});

it('counts a workspace for the summary card and narrows it for a member', function (): void {
    Comment::acrossAllWorkspaces()->create(['workspace_id' => PAGE_WS, 'document_id' => $this->doc, 'user_id' => (string) $this->owner->getKey(), 'body' => 'looks right']);
    Document::acrossAllWorkspaces()->whereKey($this->doc)->update(['expires_at' => now()->addDays(10)->toDateString()]);

    $this->withToken($this->ownerToken)->getJson('/api/v1/dms/workspaces/'.PAGE_WS.'/summary')
        ->assertOk()
        ->assertJsonPath('data.counts', ['clients' => 1, 'folders' => 3, 'documents' => 2])
        ->assertJsonPath('data.storage.files', 2)
        ->assertJsonPath('data.storage.files_limit', 50)
        ->assertJsonPath('data.storage.bytes_limit', 104857600)
        ->assertJsonPath('data.expiring_soon.0.id', $this->doc)
        ->assertJsonPath('data.recent_comments.0.excerpt', 'looks right')
        ->assertJsonPath('data.recent_activity.0.action', 'upload');

    pageGrant($this->client, ['role' => 'viewer']);

    $this->withToken($this->memberToken)->getJson('/api/v1/dms/workspaces/'.PAGE_WS.'/summary')
        ->assertOk()
        ->assertJsonPath('data.counts', ['clients' => 1, 'folders' => 2, 'documents' => 1]);
});

it('answers the summary with 402 on a free plan and 404 for outsiders', function (): void {
    dmsDefaultPlanOff();
    app(PlanAdmin::class)->grant(PAGE_WS, false, null, null, null, null);

    $this->withToken($this->ownerToken)->getJson('/api/v1/dms/workspaces/'.PAGE_WS.'/summary')->assertStatus(402);

    [, $outsider] = dmsMember('01OTHERWSAAAAAAAAAAAAAAAAA');
    $this->withToken($outsider)->getJson('/api/v1/dms/workspaces/'.PAGE_WS.'/summary')->assertNotFound();
});

it('lists what expires soon, soonest first, within what the caller can see', function (): void {
    Document::acrossAllWorkspaces()->whereKey($this->doc)->update(['expires_at' => now()->addDays(5)->toDateString()]);
    Document::acrossAllWorkspaces()->whereKey($this->secret)->update(['expires_at' => now()->addDays(2)->toDateString()]);
    Folder::acrossAllWorkspaces()->whereKey($this->client)->update(['expires_at' => now()->addDays(400)->toDateString()]);

    $this->withToken($this->ownerToken)->getJson('/api/v1/dms/expiring?days=30')
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $this->secret)
        ->assertJsonPath('data.1.days_left', 5);

    pageGrant($this->client, ['role' => 'viewer']);
    $this->withToken($this->memberToken)->getJson('/api/v1/dms/expiring?days=30')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $this->doc);
});

it('announces expiring documents and grants once, again after a new date', function (): void {
    Event::fake([DocumentExpiring::class, GrantExpiring::class]);
    Document::acrossAllWorkspaces()->whereKey($this->doc)->update(['expires_at' => now()->addDays(3)->toDateString()]);
    pageGrant($this->client, ['role' => 'viewer', 'expires_at' => now()->addDays(2)->toIso8601String()]);

    app(ExpiryScanner::class)->scan(7);
    app(ExpiryScanner::class)->scan(7);

    Event::assertDispatchedTimes(DocumentExpiring::class, 1);
    Event::assertDispatchedTimes(GrantExpiring::class, 1);

    // Moving the date through the API is a new expiry.
    $this->withToken($this->ownerToken)->putJson("/api/v1/dms/documents/{$this->doc}", ['expires_at' => now()->addDays(4)->toDateString()])->assertOk();
    app(ExpiryScanner::class)->scan(7);

    Event::assertDispatchedTimes(DocumentExpiring::class, 2);
});

it('reports storage per client and activity for admins only', function (): void {
    $this->withToken($this->ownerToken)->getJson('/api/v1/dms/reports?days=7')
        ->assertOk()
        ->assertJsonPath('data.storage_by_client.0.client_ref', 'c-1')
        ->assertJsonPath('data.activity.days', 7)
        ->assertJsonPath('data.activity.by_action.upload', 2);

    pageGrant($this->client, ['role' => 'manager']);
    $this->withToken($this->memberToken)->getJson('/api/v1/dms/reports')->assertForbidden();
});

it('summarises a client: subtree counts, storage, since date, last activity and expiring items', function (): void {
    Document::acrossAllWorkspaces()->whereKey($this->doc)->update(['expires_at' => now()->addDays(5)->toDateString()]);

    $this->withToken($this->ownerToken)->getJson('/api/v1/dms/clients/c-1/overview')
        ->assertOk()
        ->assertJsonPath('data.name', 'Acme Traders')
        ->assertJsonPath('data.folder_id', $this->client)
        ->assertJsonPath('data.since', '2026-04-01')
        ->assertJsonPath('data.folders', 1)
        ->assertJsonPath('data.documents', 1)
        ->assertJsonPath('data.storage_bytes', 8 * 1024)
        ->assertJsonPath('data.expiring_soon', 1)
        ->assertJsonPath('data.last_activity_at', fn ($at) => is_string($at));
});

it('hides a client from a member without a grant and 404s an unknown one', function (): void {
    $this->withToken($this->memberToken)->getJson('/api/v1/dms/clients/c-1/overview')->assertNotFound();
    $this->withToken($this->ownerToken)->getJson('/api/v1/dms/clients/nope/overview')->assertNotFound();

    pageGrant($this->client, ['role' => 'viewer']);
    $this->withToken($this->memberToken)->getJson('/api/v1/dms/clients/c-1/overview')->assertOk()->assertJsonPath('data.documents', 1);
});
