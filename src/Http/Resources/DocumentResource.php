<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Magna\Dms\Models\Document;

/** @mixin Document */
final class DocumentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'folder_id' => $this->folder_id,
            'title' => $this->title,
            'description' => $this->description,
            'document_type' => $this->document_type,
            'expires_at' => $this->expires_at?->toDateString(),
            'current_version' => $this->whenLoaded('currentVersion', fn () => $this->currentVersion === null ? null : VersionResource::make($this->currentVersion)),
            'permission' => $this->permissionFor($request),
            'shared_client_ref' => $this->shared_client_ref,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    private function permissionFor(Request $request): ?string
    {
        $known = $request->attributes->get('dms_permissions');
        $value = is_array($known) ? ($known[$this->id] ?? null) : null;

        return is_string($value) ? $value : null;
    }
}
