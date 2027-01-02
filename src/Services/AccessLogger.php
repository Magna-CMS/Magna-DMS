<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Illuminate\Support\Carbon;
use Magna\Dms\Models\AccessLogEntry;

/**
 * Records who viewed, downloaded or changed a document.
 */
final class AccessLogger
{
    public const VIEW = 'view';

    public const DOWNLOAD = 'download';

    public const UPLOAD = 'upload';

    public const VERSION = 'version';

    public const EDIT = 'edit';

    public const DELETE = 'delete';

    public const RESTORE = 'restore';

    public const PURGE = 'purge';

    public const CLIENT_SHARE = 'client_share';

    public const CLIENT_UNSHARE = 'client_unshare';

    /** A client's own download: there is no user to name. */
    public const CLIENT_DOWNLOAD = 'client_download';

    public function record(string $workspaceId, ?string $documentId, string $action, ?string $userId, ?string $ip): void
    {
        AccessLogEntry::acrossAllWorkspaces()->create([
            'workspace_id' => $workspaceId,
            'document_id' => $documentId,
            'user_id' => $userId,
            'action' => $action,
            'ip_address' => $ip,
            'created_at' => Carbon::now(),
        ]);
    }
}
