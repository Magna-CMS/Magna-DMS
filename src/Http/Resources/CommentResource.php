<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Magna\Dms\Models\Comment;
use Magna\Dms\Support\ModelId;
use Magna\Users\User;

/** @mixin Comment */
final class CommentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $author = $this->author;
        $known = $request->attributes->get('dms_comment_abilities');
        $abilities = is_array($known) && is_array($known[$this->id] ?? null) ? $known[$this->id] : [];

        return [
            'id' => $this->id,
            'document_id' => $this->document_id,
            'folder_id' => $this->folder_id,
            'body' => $this->body,
            'author' => $author instanceof User ? ['id' => $this->user_id, 'name' => $author->name] : null,
            'mentions' => $this->mentioned(),
            'created_at' => $this->created_at?->toIso8601String(),
            // Said out loud: a thread whose entries change silently records the last edit, not what was said.
            'edited_at' => $this->edited_at?->toIso8601String(),
            'can_edit' => ($abilities['edit'] ?? false) === true,
            'can_delete' => ($abilities['delete'] ?? false) === true,
        ];
    }

    /**
     * Looked up rather than read from the text, so a renamed person still
     * reads correctly; anyone since deleted drops out.
     *
     * @return list<array{id: string, name: string}>
     */
    private function mentioned(): array
    {
        $ids = $this->mentions ?? [];

        if ($ids === []) {
            return [];
        }

        return array_values(User::query()->whereKey($ids)->get(['id', 'name'])
            ->map(static fn (User $user): array => ['id' => ModelId::of($user), 'name' => $user->name])
            ->all());
    }
}
