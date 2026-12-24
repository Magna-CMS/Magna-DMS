<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Magna\Dms\Models\Folder;

/** @mixin Folder */
final class FolderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'name' => $this->name,
            'system_key' => $this->system_key,
            'client_ref' => $this->client_ref,
            'client_name' => $this->client_name,
            'description' => $this->description,
            'status' => $this->status->value,
            'starts_at' => $this->starts_at?->toDateString(),
            'expires_at' => $this->expires_at?->toDateString(),
            'permission' => $this->permissionFor($request),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    private function permissionFor(Request $request): ?string
    {
        $known = $request->attributes->get('dms_permissions');
        $value = is_array($known) ? ($known[$this->id] ?? null) : null;

        return is_string($value) ? $value : null;
    }
}
