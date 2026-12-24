<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Magna\Dms\Contracts\ClientFolders;
use Magna\Dms\Models\Folder;
use Magna\Dms\Support\ModelId;
use Magna\Users\User;

/** The default {@see ClientFolders}: a client is `client_ref` + `client_name` on a root folder. */
final class ClientFolderService implements ClientFolders
{
    public function ensure(string $workspaceId, string $clientRef, string $name, User $actor): Folder
    {
        $folder = $this->find($workspaceId, $clientRef);

        if ($folder instanceof Folder) {
            if ($folder->client_name !== $name) {
                $folder->forceFill(['client_name' => $name, 'name' => $name])->save();
            }

            return $folder;
        }

        return Folder::acrossAllWorkspaces()->create([
            'workspace_id' => $workspaceId,
            'parent_id' => null,
            'name' => $name,
            'client_ref' => $clientRef,
            'client_name' => $name,
            'created_by' => ModelId::of($actor),
        ]);
    }

    public function find(string $workspaceId, string $clientRef): ?Folder
    {
        return Folder::acrossAllWorkspaces()
            ->where('workspace_id', $workspaceId)
            ->whereNull('parent_id')
            ->where('client_ref', $clientRef)
            ->first();
    }

    public function all(string $workspaceId): array
    {
        return array_values(Folder::acrossAllWorkspaces()
            ->where('workspace_id', $workspaceId)
            ->whereNull('parent_id')
            ->whereNotNull('client_ref')
            ->orderBy('name')
            ->get()
            ->all());
    }
}
