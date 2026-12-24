# Changelog

All notable changes to Magna DMS are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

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
