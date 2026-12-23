<?php

declare(strict_types=1);

namespace Magna\Dms\Entitlements;

use Magna\Dms\Models\QuotaGrant;
use Magna\Dms\Services\DmsSettings;

/**
 * The write side of plans-as-data, used by the admin panel: the default plan
 * and per-workspace grants. Every method is a plain data write.
 */
final class PlanAdmin
{
    public function __construct(private readonly DmsSettings $settings) {}

    public function setDefaultPlan(bool $enabled, ?int $storageMb, ?int $files): void
    {
        $this->settings->setDefaultPlan([
            'enabled' => $enabled,
            'storage_mb' => $storageMb,
            'files' => $files,
        ]);
    }

    public function grant(string $workspaceId, bool $enabled, ?int $storageMb, ?int $files, ?string $note, ?string $grantedBy): QuotaGrant
    {
        return QuotaGrant::query()->updateOrCreate(
            ['workspace_id' => $workspaceId],
            ['enabled' => $enabled, 'storage_mb' => $storageMb, 'files' => $files, 'note' => $note, 'granted_by' => $grantedBy],
        );
    }

    public function revoke(string $workspaceId): void
    {
        QuotaGrant::query()->whereKey($workspaceId)->delete();
    }
}
