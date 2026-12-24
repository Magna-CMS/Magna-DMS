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

    /** Optional features of a plan; each also requires {@see self::FEATURE}. */
    public const FEATURE_COMMENTS = 'documents.comments';

    public const FEATURE_SYNC = 'documents.sync';

    public const FEATURE_SHARED_WORKSPACES = 'documents.shared_workspaces';

    /** Granting members access to a folder subtree, optionally time-limited. */
    public const FEATURE_FOLDER_GRANTS = 'documents.folder_grants';

    /** Every optional feature key, in the order they are reported. */
    public const OPTIONAL_FEATURES = [
        self::FEATURE_COMMENTS,
        self::FEATURE_SYNC,
        self::FEATURE_SHARED_WORKSPACES,
        self::FEATURE_FOLDER_GRANTS,
    ];

    /** Whether the workspace may use this feature at all. */
    public function allows(string $workspaceId, string $feature): bool;

    /** A numeric limit for the workspace; null means unlimited. */
    public function limit(string $workspaceId, string $limitKey): ?int;
}
