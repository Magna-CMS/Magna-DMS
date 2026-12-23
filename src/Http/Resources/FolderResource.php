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
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
