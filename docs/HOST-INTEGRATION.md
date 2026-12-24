# Host integration

How another plugin (a CRM, a billing app, a practice-management tool) uses
Magna DMS as its document store. The DMS never depends on the host: the host
calls the contracts below, and every one of them can be rebound.

| Need | Contract | Default |
|---|---|---|
| One workspace per host record | `Magna\Dms\Contracts\WorkspaceLinker` | `Services\LinkedWorkspaces` |
| A folder tree per client | `Magna\Dms\Contracts\ClientFolders` | `Services\ClientFolderService` |
| "What can this plan do" | `Magna\Dms\Entitlements\EntitlementSnapshot` over `Contracts\Entitlements` | `Entitlements\DataEntitlements` |
| Which workspace a request is in | `Contracts\TenantContext` | `Tenancy\DatabaseTenantContext` |

## 1. Workspace per host record

```php
$linker = app(WorkspaceLinker::class);

$workspace = $linker->attach('practice', $practice->id, $practice->name, $owner); // idempotent
$linker->ensureMember($workspace, $staffUser, WorkspaceRole::Member);
$linker->find('practice', $practice->id);   // ?Workspace
$linker->detach('practice', $practice->id); // unlink; the workspace and its files stay
```

`type` and `id` are free-form strings the host owns; they are stored on the
workspace row (`external_type`, `external_id`, unique together) and returned by
the API as `external_type` / `external_id`. There is no foreign key either way.
`attach` never renames an existing workspace and adds `$owner` only if they are
not a member already.

## 2. Client folders

A client is a reference and a label on one top-level folder; sub-folders created
beneath it inherit both (`client_ref`, `client_name` on every folder resource).

```php
$clients = app(ClientFolders::class);
$folder = $clients->ensure($workspace->id, $client->id, $client->name, $actor); // find-or-create, applies a new label
$clients->find($workspace->id, $client->id); // ?Folder
$clients->all($workspace->id);               // list<Folder>
```

HTTP, under `/api/v1/dms`:

- `GET /clients` — clients the caller can open: `[{client_ref, name, folder_id}]`
- `POST /clients` `{client_ref, name}` — find-or-create; 201 new, 200 existing; owner/admin only
- `GET /folders?client_ref=…` — top-level folders for one client

Access to a client's tree uses the ordinary folder assignments: assign a member
to the client folder and everything beneath it follows.

## 3. Comments

Staff comments on a document, behind the optional `documents.comments` feature.

- `GET /documents/{id}/comments`, `POST /documents/{id}/comments` `{body, mentions?: [memberId]}`
- `PUT /comments/{id}` (author only), `DELETE /comments/{id}` (author, or a workspace owner/admin)

Anyone who can see the document may read and post. Only workspace members can
be named; the author is never a mention. Edits are stamped (`edited_at`). The DMS
sends no notifications: it fires `Magna\Dms\Events\CommentPosted`
(`$comment`, `$document`, `$mentioned` = member ids newly named) and the host
delivers however it likes.

## 4. Entitlements

One shape answers "what can this workspace's plan do". In process:

```php
app(EntitlementSnapshot::class)->forWorkspace($workspaceId);
app(EntitlementSnapshot::class)->forLink('practice', $practice->id); // null if not linked
```

Over HTTP, for any member (not behind the plan gate, so a workspace with no plan
can read it to decide which upsell to show):

`GET /api/v1/dms/workspaces/{workspace}/entitlements`

```json
{ "data": {
  "workspace_id": "01J…",
  "enabled": true,
  "features": { "documents": true, "comments": true, "sync": true, "shared_workspaces": false },
  "limits":   { "files": 5000, "storage_mb": 10240, "storage_bytes": 10737418240 },
  "usage":    { "files": 312, "storage_bytes": 734003200 },
  "within_quota": true
} }
```

- `enabled` / `features.documents` — the plan has server documents at all. When
  false, **every** other feature is false and every document route answers 402.
- `features.comments` — comment routes (else 402, `feature: "documents.comments"`).
- `features.shared_workspaces` — adding a second member (else 402,
  `feature: "documents.shared_workspaces"`).
- `features.sync` — a flag for clients: the DMS does not enforce it, a sync
  client reads it to decide whether to sync.
- `limits.*` — `null` means unlimited. `within_quota` is a convenience over
  `usage` vs `limits`.

A plan is data. The host maps its own plans onto grants:

```php
$plans = app(PlanAdmin::class);
$plans->grant($workspaceId, true, storageMb: 10240, files: 5000, note: null, grantedBy: null, features: null); // null = all optional features
$plans->grant($workspaceId, true, null, null, null, null, ['documents.comments']);                            // only comments
$plans->revoke($workspaceId);                                                                                  // back to the default plan
```

A **free** plan with no server features is a workspace whose grant (or the
default plan) has `enabled = false`: `PlanAdmin::setDefaultPlan(false, null, null)`
makes that the default for every workspace, then grant premium workspaces
individually. Feature keys: `documents.comments`, `documents.sync`,
`documents.shared_workspaces` (constants on `Contracts\Entitlements`).

A host that bills elsewhere can instead bind its own `Entitlements`
implementation; the snapshot and the 402 gates follow it with no other change.
