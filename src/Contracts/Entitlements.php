<?php

declare(strict_types=1);

namespace Magna\Dms\Contracts;

/**
 * The entitlement gate: which workspaces may use documents, and how much. The
 * default reads plans from the database; a host that bills or meters
 * differently binds its own implementation without touching any DMS route.
 */
interface Entitlements
{
    public const FEATURE = 'documents';

    public const LIMIT_STORAGE_MB = 'documents.storage_mb';

    public const LIMIT_FILES = 'documents.files';

    /** Whether the workspace may use this feature at all. */
    public function allows(string $workspaceId, string $feature): bool;

    /** A numeric limit for the workspace; null means unlimited. */
    public function limit(string $workspaceId, string $limitKey): ?int;
}
