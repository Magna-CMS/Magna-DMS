<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Magna\Dms\Models\Workspace;

/** @mixin Workspace */
final class WorkspaceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'external_type' => $this->external_type,
            'external_id' => $this->external_id,
            'role' => $this->additional['role'] ?? null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
