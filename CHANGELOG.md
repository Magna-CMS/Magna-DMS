# Changelog

All notable changes to Magna DMS are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Client sharing: a document is visible to a client only while it is shared with them.
  `Contracts\ClientSharing` (share and unshare, needs edit on the document),
  `Contracts\ClientDocuments` (list and download for one client) and the optional
  `Contracts\WithholdsDocuments` (a host's held files stay out). Document resources carry
  `shared_client_ref`. `dms_documents` gains `shared_client_ref`, `shared_at`, `shared_by`.
- `Contracts\WorkspaceRevoker`: a host removes a person from a workspace, membership and
  folder and file assignments together, keeping the workspace owned.
- `Contracts\RestrictsClientFolders`: optional companion to `TenantContext` that lets a
  host limit a person to some clients. Folders, documents, downloads, versions, comments,
  search, summary and expiring lists hide every other client's tree (404, as for another
  workspace); the recycle bin and workspace reports refuse a limited person. No change for
  a host that does not implement it.
- `Support\FolderSegment` takes an optional `clientRef`, so a folder filed by another
  plugin inside a shared or system folder belongs to that client. A client limit follows
  the nearest folder that names a client, in child listings and folder overviews too.

## [1.4.0] - 2026-12-25

### Added

- Folder comments: `GET`/`POST /folders/{folder}/comments`, gated on `documents.comments`
  like document comments; edit and remove reuse `PUT`/`DELETE /comments/{comment}`.
  `dms_comments` gains a nullable `folder_id` (and `document_id` becomes nullable).
  A comment now carries `folder_id` beside `document_id`. New `FolderCommentPosted` event.
- Folder overview (`GET /folders/{folder}`, `overview`): `documents_direct` and
  `recent_activity` (last 10 non-view log entries under the folder); `comments` now
  counts folder comments too.
- `GET /clients/{client_ref}/overview`: `since` (earliest folder `starts_at`), `folders`,
  `documents`, `storage_bytes`, `last_activity_at` and `expiring_soon` (30 days) for the
  client subtree.

Includes the 1.3.1 fixes (plans-page feature list, `dms_*` table-collision guard).

## [1.3.1] - 2026-12-25

### Fixed

- Plans page: the optional feature list is kept when a plan or grant is saved.
- Install refuses, naming the tables, when another package already uses the `dms_` table prefix.

## [1.3.0] - 2026-12-24

### Added

- Folder metadata: `description`, `status`, `starts_at`, `expires_at`; document
  `expires_at`. `GET /folders/{id}` adds an `overview` (people, subtree counts,
  comment count).
- Time-limited folder grants with `viewer`/`editor`/`manager` roles; an expired
  grant is absent. New plan feature `documents.folder_grants`.
- `GET /workspaces/{id}/summary`, `GET /expiring`, `GET /reports`; `/search` now
  matches descriptions and folders and only searches what the caller can see.
- `dms:expiry-scan` with `DocumentExpiring` and `GrantExpiring` events.

## [1.2.0] - 2026-12-24

### Added

- `WorkspaceLinker` contract: a host record gets one workspace by a free-form
  type and id (`external_type` / `external_id`), idempotently, with no
  dependency in either direction.
- Client folders: `ClientFolders` contract, `GET/POST /clients`,
  `GET /folders?client_ref=`. A client is a reference and label on a top-level
  folder; sub-folders inherit it.
- Staff comments on documents with mentions, author-only edits, author-or-admin
  removal and a `CommentPosted` event for hosts to deliver notifications.
- Optional plan features (`documents.comments`, `documents.sync`,
  `documents.shared_workspaces`), a per-plan `features` list, 402 gates for
  comments and for adding members, and `EntitlementSnapshot` /
  `GET /workspaces/{id}/entitlements` as the single "what can this plan do" shape.
- `docs/HOST-INTEGRATION.md`.

### Changed

- Existing plans keep every feature (`features = null` means all). Saving the
  default plan or a grant from the admin page resets its feature list to all.

## [1.1.0] - 2026-12-24

### Added

- Web portal at `/dms`: a Vue single-page app for files, folders, versions,
  sharing, people and the recycle bin, behind the Magna sign-in.
- `GET /api/v1/dms/me`, folder breadcrumbs and per-resource `permission` fields.

## [1.0.0] - 2026-12-24

### Added

- Workspaces as the tenant, with owner / admin / member roles and an API to
  create workspaces and manage their members.
- Nested folders, documents, version history, search, recycle bin (restore and
  purge) and an access log.
- Per-file permissions: view, upload, edit and manage, assigned on a folder or a
  single document and cascading downwards.
- Private storage disk with upload hardening (extension blocklist, size cap,
  generated storage names, attachment-only downloads).
- Optional quotas as data: a default plan plus per-workspace grants for file
  count and storage, enforced on every upload and new version.
- `ManagedFolderStorage` contract so other plugins can file bytes into a
  workspace's folders; `TenantContext` and `Entitlements` seams a host can
  rebind.
- Filament pages for per-workspace usage and for plans and grants.

### Credits

- Began as a fork of an internal ERP document module, rebuilt as a general
  purpose, standalone plugin.
