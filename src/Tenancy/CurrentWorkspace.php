<?php

declare(strict_types=1);

namespace Magna\Dms\Tenancy;

use Illuminate\Http\Request;
use Magna\Dms\Contracts\RestrictsClientFolders;
use Magna\Dms\Contracts\TenantContext;
use Magna\Dms\Support\ModelId;
use Magna\Users\User;

/**
 * Per-request memo of "which workspace is this user in". Bound with scoped() so
 * nothing leaks between requests under Octane.
 */
final class CurrentWorkspace
{
    /** @var array<string, string|null> */
    private array $workspaceByUser = [];

    /** @var array<string, list<string>|null> */
    private array $refsByUser = [];

    private ?Request $refsRequest = null;

    public function __construct(private readonly TenantContext $tenants) {}

    public function idFor(User $user): ?string
    {
        $key = ModelId::of($user);

        if (! array_key_exists($key, $this->workspaceByUser)) {
            $this->workspaceByUser[$key] = $this->tenants->workspaceIdFor($user);
        }

        return $this->workspaceByUser[$key];
    }

    /**
     * The client references the user is limited to, or null when unlimited.
     * Remembered for the current request only, so a grant removed between two
     * requests is gone on the next one.
     *
     * @return list<string>|null
     */
    public function allowedClientRefs(User $user, string $workspaceId): ?array
    {
        if (! $this->tenants instanceof RestrictsClientFolders) {
            return null;
        }

        $request = request();

        if ($request !== $this->refsRequest) {
            $this->refsRequest = $request;
            $this->refsByUser = [];
        }

        $key = $workspaceId.'|'.ModelId::of($user);

        if (! array_key_exists($key, $this->refsByUser)) {
            $this->refsByUser[$key] = $this->tenants->allowedClientRefs($user, $workspaceId);
        }

        return $this->refsByUser[$key];
    }

    public function roleIn(User $user, string $workspaceId): ?WorkspaceRole
    {
        return $this->tenants->roleIn($user, $workspaceId);
    }
}
