# Host integration

How another plugin (a CRM, a billing app, a practice-management tool) uses
Magna DMS as its document store. The DMS never depends on the host: the host
calls the contracts below, and every one of them can be rebound.

| Need | Contract | Default |
|---|---|---|
| One workspace per host record | `Magna\Dms\Contracts\WorkspaceLinker` | `Services\LinkedWorkspaces` |
| Take a person out of a workspace | `Magna\Dms\Contracts\WorkspaceRevoker` | `Services\WorkspaceRevocation` |
| A folder tree per client | `Magna\Dms\Contracts\ClientFolders` | `Services\ClientFolderService` |
| Show a document to a client | `Contracts\ClientSharing` | `Services\ClientSharingService` |
| What a client may see and download | `Contracts\ClientDocuments` | `Services\SharedClientDocuments` |
| Hold files back from clients (optional) | `Contracts\WithholdsDocuments` | none: nothing is held |
| "What can this plan do" | `Magna\Dms\Entitlements\EntitlementSnapshot` over `Contracts\Entitlements` | `Entitlements\DataEntitlements` |
| Which workspace a request is in | `Contracts\TenantContext` | `Tenancy\DatabaseTenantContext` |
| Limit a person to some clients (optional) | `Contracts\RestrictsClientFolders`, implemented on the same class as `TenantContext` | none: nobody is limited |

## Limiting a person to some clients

A host that restricts people to their own clients implements
`RestrictsClientFolders::allowedClientRefs(User $user, string $workspaceId): ?array`
on its `TenantContext`. It returns the `client_ref` values the person may open,
or `null` when they are not limited. The DMS asks on every request (nothing is
cached across requests), then treats any folder naming another client,
and everything under it, exactly as a node of another workspace: 404 `Not found.`
on read, download and write, and absent from listings, search, the summary and
the expiring list. Folders that belong to no client are never restricted; a host
filing a client's files inside a shared or system folder through
`ManagedFolderStorage` must set `FolderSegment::$clientRef` on the client's level.
The recycle bin and the workspace reports span every client, so a limited person
is refused them (403). A host that does not implement the interface changes nothing.

## Showing documents to a client

Nothing is visible to a client until a person shares it; filing it in the client's folder
is not enough.

```php
app(ClientSharing::class)->share($workspaceId, $documentId, $clientRef, $staffUser, $ip);
app(ClientSharing::class)->unshare($workspaceId, $documentId, $clientRef, $staffUser, $ip);

app(ClientDocuments::class)->sharedWith($workspaceId, $clientRef);                  // list<SharedDocument>
app(ClientDocuments::class)->download($workspaceId, $clientRef, $documentId, $ip);  // ?StreamedResponse
```

`share` needs edit permission on the document and refuses (`ClientShareRefused`) a document
under another client's folder or one the host holds. Under a folder that names no client the
DMS cannot check the client, so the host must. `ClientDocuments` takes no user: establish that
the caller is that client first. A new version of a shared document is what the client gets.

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

When someone leaves the host record, revoke them:

```php
app(WorkspaceRevoker::class)->revoke($workspace, $userId, $successor); // bool
```

It removes the membership and every folder and file assignment the user held in
that workspace; uploads and comments stay. A workspace keeps an owner: if the
user is the only one, `$successor` is made owner first, and without a successor
the membership is kept and `false` returned.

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

Folders take comments too (1.4.0): `GET`/`POST /folders/{folder}/comments`, same
`documents.comments` gate and the same `PUT`/`DELETE /comments/{id}` to edit or remove.
A comment has either `document_id` or `folder_id` set. A host listens for
`FolderCommentPosted` (`comment`, `folder`, `mentioned`) as it does for `CommentPosted`.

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
  "features": { "documents": true, "comments": true, "sync": true, "shared_workspaces": false, "folder_grants": true },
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
- `features.folder_grants` — granting a member access to a folder subtree
  (else 402, `feature: "documents.folder_grants"`). Without it only the
  workspace owner/admin see everything; no per-folder access can be handed out.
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
`documents.shared_workspaces`, `documents.folder_grants` (constants on `Contracts\Entitlements`).

A host that bills elsewhere can instead bind its own `Entitlements`
implementation; the snapshot and the 402 gates follow it with no other change.

## 5. Project pages, grants, summary and search (1.3.0)

A client folder (section 2) is the "project page": a top-level folder with a
`client_ref`. Folders carry `description`, `status` (`active` | `archived` |
`expired`), `starts_at` and `expires_at` (dates, all optional); documents carry
`description` and `expires_at`. Send them on `POST /folders`, `PUT /folders/{id}`
and `PUT /documents/{id}`; a key left out is left untouched.

`GET /folders/{id}` returns the folder plus an `overview` for the header:

```json
{ "data": { "id": "01J...", "name": "Acme Traders", "client_ref": "c-1", "description": "GST + audit",
            "status": "active", "starts_at": "2026-04-01", "expires_at": "2027-03-31" },
  "breadcrumbs": [],
  "overview": { "documents": 12, "folders": 3, "comments": 5,
                "people": [ { "user_id": "7", "name": "Asha", "role": "editor",
                              "expires_at": null, "expired": false, "inherited": false } ] } }
```

`people` lists everyone granted on this folder or any folder above it
(`inherited: true`); the nearest grant wins per person. `documents`, `folders`
and `comments` count the whole subtree.

### Folder grants

`POST /folders/{id}/assignments` with `{ "user_id", "role": "viewer|editor|manager",
"expires_at": "2026-12-31T00:00:00Z" }` (`expires_at` optional, must be in the
future; the older `permission` key - view/upload/edit/manage - still works).
`viewer` = view, `editor` = edit (includes upload), `manager` = manage. A grant
covers every sub-folder and document below the folder. Resolution: workspace
owner/admin see everything; otherwise the nearest grant on the folder or an
ancestor decides; otherwise no access (404). **An expired grant is exactly as if
it did not exist**; the manager's `GET .../assignments` still lists it with
`expired: true` so it can be renewed. Creating a grant needs the
`documents.folder_grants` feature (402 otherwise); reading and removing do not.

Out of scope: inviting someone by email. A grant is for an existing workspace
member; invite flows belong to the host's identity story.

### Summary

`GET /workspaces/{workspace}/summary` (any member; 402 when `documents` is off):

```json
{ "data": {
  "workspace_id": "01J...",
  "counts":  { "clients": 4, "folders": 19, "documents": 212 },
  "storage": { "files": 212, "files_limit": 5000, "bytes": 734003200, "bytes_limit": 10737418240 },
  "expiring_soon":   [ { "type": "document", "id": "...", "name": "Lease", "folder_id": "...", "client_ref": "c-1", "expires_at": "2026-12-30", "days_left": 6 } ],
  "recent_activity": [ { "action": "upload", "document_id": "...", "document_title": "ITR", "user_id": "7", "user_name": "Asha", "at": "2026-12-24T10:00:00+00:00" } ],
  "recent_comments": [ { "id": "...", "document_id": "...", "document_title": "ITR", "user_id": "7", "user_name": "Asha", "excerpt": "Check 26AS", "at": "..." } ]
} }
```

`counts`, `expiring_soon`, `recent_activity` and `recent_comments` are cut to
what the caller may see (a member sees their granted subtrees only);
`storage` is the workspace's own quota meter. `expiring_soon` is the next 5
items within 30 days; `recent_activity` leaves out plain views.

### Expiring, search, reports

- `GET /expiring?days=30` - folders and documents ending in the next N days
  (1-365), soonest first, only what the caller can see.
- `GET /search?q=&client_ref=` - name and description of folders and documents.
  `data` is the matching documents, `folders` the matching folders; both are
  restricted to what the caller may open. `client_ref` limits to one client.
- `GET /reports?days=30` (owner/admin) - `storage_by_client` (documents and
  bytes per top-level folder) and `activity` (`by_action`, `by_day`).

### Folder and client overviews (1.4.0)

`GET /folders/{folder}` returns an `overview`: `people`, `documents` (whole subtree),
`documents_direct`, `folders` (descendants), `comments` (documents and folders in the
subtree) and `recent_activity` (last 10 non-view entries: `action`, `document_id`,
`document_title`, `user_id`, `user_name`, `at`).

`GET /clients/{client_ref}/overview` returns `data`: `client_ref`, `name`, `folder_id`,
`since` (earliest `starts_at` under the client, or null), `folders`, `documents`,
`storage_bytes`, `last_activity_at` and `expiring_soon` (documents and folders expiring
within 30 days). 404 when the client is unknown or the caller has no access.

### Events (the DMS notifies nobody itself)

`php artisan dms:expiry-scan --days=14` (schedule it daily from the host) fires
`Magna\Dms\Events\DocumentExpiring($document, $daysLeft)` and
`Magna\Dms\Events\GrantExpiring($grant, $daysLeft)` once per expiry date. The
host listens and delivers however it likes. A row is announced once; changing
its `expires_at` re-arms it. Together with `CommentPosted` these are the only
events.
