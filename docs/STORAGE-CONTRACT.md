# Magna DMS — storage contract

How another plugin files bytes into a workspace's document store without
touching DMS tables. The contract is `Magna\Dms\Contracts\ManagedFolderStorage`;
the default implementation is bound by the plugin and resolved from the
container.

```php
use Magna\Dms\Contracts\ManagedFolderStorage;
use Magna\Dms\Support\FolderPath;
use Magna\Dms\Support\FolderSegment;

$storage = app(ManagedFolderStorage::class);

$path = new FolderPath($workspace->id, [
    new FolderSegment('invoices', 'Invoices'),               // key, label
    new FolderSegment('year:2026', '2026'),
    new FolderSegment('customer:'.$customer->id, $customer->name),
]);

$stored = $storage->store($path, $uploadedFile);            // StoredFile
```

A path is 1 to 8 segments, outermost first. Each segment has a **key** (the
caller's stable identifier, which makes folder creation idempotent) and a
**name** (only the label people see).

## Methods

| Method | Does |
|---|---|
| `folderFor(FolderPath): string` | Finds or creates every folder on the path and returns the id of the innermost one. Idempotent per (workspace, segment keys); safe under parallel uploads. |
| `store(FolderPath, UploadedFile, ?string $uploadedBy = null, ?string $ip = null): StoredFile` | Stores the file as a new document in that folder, through the same entitlement and quota guard as the HTTP API, and writes the access-log entry. |
| `discard(string $workspaceId, string $documentId): void` | Permanently removes a stored file (bytes and rows), e.g. when an upload is rejected. Frees quota. A document of another workspace is ignored. |

`StoredFile` carries `documentId`, `versionId`, `folderId`, `fileName`,
`sizeBytes` and `sha256`. Keep these in your own row; the DMS does not know what
your files mean.

## Failures

`store()` throws `Magna\Dms\Exceptions\EntitlementException` when the workspace
may not store the file. Its `reason` property is machine-readable:

| `reason` | Meaning |
|---|---|
| `not_entitled` | The `documents` feature is off for the workspace. |
| `files_limit` | `documents.files` reached. |
| `storage_limit` | `documents.storage_mb` would be exceeded. |

Over HTTP the same exception renders as `402` with `{message, reason}`.

## Rules for callers

- **The workspace is always explicit.** The service is trusted server code and
  does not read the signed-in user; pass the workspace that owns the data and
  check yourself that the caller may act in it.
- **Validate first.** Mime type, size and extension limits for your own uploads
  belong to you. The DMS adds only its blocklist
  (`dms.blocked_upload_extensions`) and size cap on its HTTP routes; the contract
  does not re-validate a file you already vetted.
- **Quarantine is yours.** The DMS stores the file immediately. If an upload is
  not trusted yet, do not hand its document id to anyone until it is.
- **Keys are per workspace.** The same key in two workspaces yields two folders.
- **Names are labels.** Renaming something later does not rename its folder; the
  key, not the name, identifies it.

## Entitlements seam

The DMS asks `Magna\Dms\Contracts\Entitlements` (`allows($workspaceId,
'documents')`, `limit($workspaceId, 'documents.storage_mb' | 'documents.files')`).
The default binding, `DataEntitlements`, reads plans as data: a per-workspace row
in `dms_quota_grants` wins over the default plan in `dms_settings`. The default
plan ships **on and unlimited**; edit it, or grant per workspace, from the admin
page *Plans & grants*. A host that bills differently binds its own
`Entitlements` over the default and every route and service follows it.

## Tenancy seam

The DMS asks `Magna\Dms\Contracts\TenantContext` (`workspaceIdFor(User)`,
`roleIn(User, workspaceId)`). The default binding reads the DMS's own
`dms_workspace_members` table and honours an `X-Workspace-Id` header for people
in several workspaces. A host with its own tenancy binds its own implementation.
