<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Magna\Dms\Models\WorkspaceMember;
use Magna\Users\User;

/** @mixin WorkspaceMember */
final class WorkspaceMemberResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $user = User::query()->find($this->user_id);

        return [
            'user_id' => $this->user_id,
            'name' => $user?->name,
            'email' => $user?->email,
            'role' => $this->role,
            'joined_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
