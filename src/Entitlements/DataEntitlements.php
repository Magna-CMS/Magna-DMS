<?php

declare(strict_types=1);

namespace Magna\Dms\Entitlements;

use Magna\Dms\Contracts\Entitlements;
use Magna\Dms\Models\QuotaGrant;
use Magna\Dms\Services\DmsSettings;

/**
 * Default entitlement source: plans as data.
 *
 * A workspace grant (`dms_quota_grants`) wins over the default plan; the default
 * plan ships ON and unlimited. Everything here is read from rows the owner edits in the
 * admin panel, so granting a quota is a write, never a deploy.
 */
final class DataEntitlements implements Entitlements
{
    public function __construct(private readonly DmsSettings $settings) {}

    public function allows(string $workspaceId, string $feature): bool
    {
        if ($feature !== self::FEATURE && ! in_array($feature, self::OPTIONAL_FEATURES, true)) {
            return false;
        }

        $plan = $this->plan($workspaceId);

        if (! $plan['enabled']) {
            return false;
        }

        // null = every optional feature; a list names the ones the plan carries.
        return $feature === self::FEATURE
            || $plan['features'] === null
            || in_array($feature, $plan['features'], true);
    }

    public function limit(string $workspaceId, string $limitKey): ?int
    {
        $plan = $this->plan($workspaceId);

        return match ($limitKey) {
            self::LIMIT_STORAGE_MB => $plan['storage_mb'],
            self::LIMIT_FILES => $plan['files'],
            default => null,
        };
    }

    /** @return array{enabled: bool, storage_mb: int|null, files: int|null, features: list<string>|null} */
    private function plan(string $workspaceId): array
    {
        $grant = QuotaGrant::query()->find($workspaceId);

        if ($grant instanceof QuotaGrant) {
            return [
                'enabled' => $grant->enabled,
                'storage_mb' => $grant->storage_mb,
                'files' => $grant->files,
                'features' => $grant->features,
            ];
        }

        return $this->settings->defaultPlan();
    }
}
