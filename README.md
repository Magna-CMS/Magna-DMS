<p align="center">
  <img src="screenshots/magna-dms-logo.svg" alt="Magna DMS" width="96">
</p>

# Magna DMS

**[Website](https://magna.jrstudios.dev) · [Documentation](https://magna.jrstudios.dev/docs)**

Document management for [Magna CMS](https://github.com/Magna-CMS/Magna): keep a
team's files in nested folders, with version history, per-file permissions, a
recycle bin, search and an audit log. It ships as a Magna plugin with a REST API
and a small Filament admin for usage and plans.

![PHP 8.3+](https://img.shields.io/badge/PHP-8.3%2B-777BB4)
![Laravel 13](https://img.shields.io/badge/Laravel-13-FF2D20)
![Filament 5](https://img.shields.io/badge/Filament-5-f59e0b)
![License MIT](https://img.shields.io/badge/license-MIT-22c55e)

## Screenshots

### Web portal

| Your files | Inside a folder |
|---|---|
| ![Workspace root](screenshots/03-portal-files.png) | ![A folder with documents and sharing](screenshots/04-portal-folder.png) |
| **A document** | **People** |
| ![Versions, preview and sharing](screenshots/05-portal-document.png) | ![Workspace members and roles](screenshots/06-portal-people.png) |

### Admin

| Storage usage | Plans & grants |
|---|---|
| ![Per-workspace file counts, storage and recent uploads](screenshots/01-storage-usage.png) | ![Default plan and per-workspace grants](screenshots/02-plans-and-grants.png) |

## What it does

- **Workspaces.** Every team gets a private workspace; nothing in one is
  reachable from another. A person can belong to several and pick one per request
  with the `X-Workspace-Id` header.
- **Folders and files.** Nested folders, uploads, rename, soft delete.
- **Versions.** Upload a new version of a file; every version is kept, with a
  SHA-256 checksum.
- **Per-file permissions.** Owners and admins reach everything in their
  workspace. Members see only what is assigned to them, at `view`, `upload`,
  `edit` or `manage`, on a folder or a single document, cascading downwards.
- **Recycle bin.** Restore a deleted document or purge it for good.
- **Search** across the documents a person may open.
- **Audit log** of views, downloads, uploads, new versions, edits, deletions,
  restores and purges.
- **Quotas, if you want them.** Limit file count and storage per workspace. The
  default plan is on and unlimited; plans are rows in the database, so changing
  one is a data write, never a deploy.
- **Safe by default.** Files live on a private disk under generated names, risky
  extensions are refused, and bytes are only ever streamed back as attachments
  after an access check.

**Web portal.** Signed-in users open `/dms` for a file browser: folders, upload,
search, versions, sharing, people and the recycle bin. It sits behind Magna's own
sign-in, so two-factor and your login rules apply. It is a Vue app talking to the
API below; the built bundle is committed in `public/app`, so installing needs no
Node. You can also use the API from another plugin (see below).

## Requirements

- Magna CMS 1.7 or newer
- PHP 8.3+

## Install

From a Magna site, add the plugin and enable it from the plugin manager, or:

```bash
composer require magna-cms/dms
php artisan migrate
```

Enabling the plugin registers its routes under `/api/v1/dms`, its private
storage disk, and two admin pages (Storage usage, Plans & grants).

## Quick start

All routes need a Magna management token (`Authorization: Bearer ...`).

```bash
# 1. Make a workspace (you become its owner)
curl -X POST /api/v1/dms/workspaces -d name="Acme"

# 2. Make a folder and upload into it
curl -X POST /api/v1/dms/folders -d name="Contracts"
curl -X POST /api/v1/dms/folders/{folder}/documents -F file=@nda.pdf

# 3. Add a teammate and let them view the folder
curl -X POST /api/v1/dms/workspaces/{workspace}/members -d email=sam@acme.test -d role=member
curl -X POST /api/v1/dms/folders/{folder}/assignments -d user_id={user} -d permission=view
```

## API

| Area | Routes |
|---|---|
| Workspaces | `GET/POST /workspaces`, `GET/PUT /workspaces/{id}` |
| Members | `GET/POST /workspaces/{id}/members`, `PUT/DELETE /workspaces/{id}/members/{userId}` |
| Folders | `GET/POST /folders`, `GET/PUT/DELETE /folders/{id}` |
| Documents | `GET/POST /folders/{id}/documents`, `GET/PUT/DELETE /documents/{id}`, `GET /documents/{id}/download` |
| Versions | `GET/POST /documents/{id}/versions` |
| Permissions | `GET/POST /folders/{id}/assignments`, `GET/POST /documents/{id}/assignments`, `DELETE .../{userId}` |
| Search | `GET /search?q=` |
| Recycle bin | `GET /recycle-bin`, `POST /recycle-bin/{id}/restore`, `DELETE /recycle-bin/{id}` |
| Usage | `GET /usage` |

Errors are JSON. A quota or plan refusal is `402` with `{message, reason}` where
`reason` is `not_entitled`, `files_limit` or `storage_limit`. Something in
another workspace is `404`, never `403`, so its existence is not disclosed.

## Configuration

`config/dms.php`:

| Key | Default | |
|---|---|---|
| `disk` | `magna_dms` | Private disk, registered at runtime under `storage/app/magna-dms`. |
| `max_upload_kilobytes` | `25600` | Per-file cap on the HTTP API. |
| `blocked_upload_extensions` | executables and scripts | Refused on upload. |
| `default_plan` | on, unlimited | Seed for the default plan. The live plan is edited in the admin. |

To meter workspaces, open **Plans & grants** in the admin: set limits on the
default plan, or switch it off and grant workspaces one by one.

## Using it from another plugin

Resolve `Magna\Dms\Contracts\ManagedFolderStorage` to find-or-create a folder
path and store files in it without touching DMS tables. See
[docs/STORAGE-CONTRACT.md](docs/STORAGE-CONTRACT.md).

Two more seams can be rebound by a host that has its own idea of tenancy or
billing: `TenantContext` (which workspace, which role) and `Entitlements` (what a
workspace may do). `WorkspaceLinker`, `ClientFolders` and the entitlement snapshot
let a host give each of its records a workspace, per-client folders and plan-gated
features; see [docs/HOST-INTEGRATION.md](docs/HOST-INTEGRATION.md).

## Development

The portal source is `resources/app`. After changing it, rebuild into `public/app`:

```bash
cd resources/app && npm install && npm run build
```

The plugin is tested through a Magna checkout's toolchain: Pint, PHPStan at
level 9 and Pest.

```bash
composer plugin-check -- magna/dms
```

## Contributing

Issues and pull requests are welcome. See [CONTRIBUTING.md](CONTRIBUTING.md).
Report security problems privately, as described in [SECURITY.md](SECURITY.md).

## License

MIT. See [LICENSE](LICENSE).
