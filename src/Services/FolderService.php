<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Illuminate\Validation\ValidationException;
use Magna\Dms\Models\Comment;
use Magna\Dms\Models\Document;
use Magna\Dms\Models\Folder;
use Magna\Dms\Support\ModelId;
use Magna\Users\User;

/**
 * Folder creation, rename and removal. Authorisation stays with the caller
 * ({@see DocumentAccess}); this only enforces the shape of the tree.
 */
final class FolderService
{
    /** @param  array<string, mixed>  $metadata  description, status, starts_at, expires_at */
    public function create(string $workspaceId, ?Folder $parent, string $name, User $actor, array $metadata = []): Folder
    {
        return Folder::acrossAllWorkspaces()->create([
            ...$metadata,
            'workspace_id' => $workspaceId,
            'parent_id' => $parent?->id,
            'name' => $name,
            // A client's sub-folders belong to that client.
            'client_ref' => $parent?->client_ref,
            'client_name' => $parent?->client_name,
            'created_by' => ModelId::of($actor),
        ]);
    }

    /** @param  array<string, mixed>  $metadata */
    public function rename(Folder $folder, string $name, array $metadata = []): Folder
    {
        $folder->name = $name;
        $folder->fill($metadata);

        if ($folder->parent_id === null && $folder->client_ref !== null) {
            $folder->client_name = $name;
        }

        $folder->save();

        return $folder;
    }

    /** @throws ValidationException when the folder still holds anything */
    public function delete(Folder $folder): void
    {
        $hasChildren = Folder::acrossAllWorkspaces()->where('parent_id', $folder->id)->exists();
        $hasDocuments = Document::acrossAllWorkspaces()->withTrashed()->where('folder_id', $folder->id)->exists();

        if ($hasChildren || $hasDocuments) {
            throw ValidationException::withMessages(['folder' => 'A folder must be empty before it is removed.']);
        }

        Comment::acrossAllWorkspaces()->where('folder_id', $folder->id)->delete();
        $folder->delete();
    }
}
