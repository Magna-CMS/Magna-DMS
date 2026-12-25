<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Magna\Dms\Contracts\ClientFolders;
use Magna\Dms\Models\Folder;
use Magna\Dms\Services\ClientOverview;
use Magna\Dms\Services\DocumentAccess;
use Magna\Dms\Support\AssignmentPermission;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The clients of a workspace: each is a top-level folder carrying a client reference. */
final class ClientController extends DmsController
{
    public function index(Request $request, DocumentAccess $access): JsonResponse
    {
        $clients = $access->rootFolders($this->actor($request))
            ->filter(static fn (Folder $folder): bool => $folder->client_ref !== null)
            ->map(static fn (Folder $folder): array => [
                'client_ref' => $folder->client_ref,
                'name' => $folder->client_name,
                'folder_id' => $folder->id,
            ])
            ->values();

        return response()->json(['data' => $clients]);
    }

    /** One client's header numbers; 404 for a client the caller cannot see. */
    public function overview(Request $request, string $client, DocumentAccess $access, ClientFolders $clients, ClientOverview $overview): JsonResponse
    {
        $user = $this->actor($request);
        $workspaceId = $access->workspaceIdFor($user);
        $folder = $workspaceId === null ? null : $clients->find($workspaceId, $client);

        if (! $folder instanceof Folder) {
            throw new NotFoundHttpException('Client not found.');
        }

        $access->authorize($user, $folder, AssignmentPermission::View);

        return response()->json(['data' => $overview->for($folder)]);
    }

    /** Find-or-create the client's folder. Owner or admin only. */
    public function store(Request $request, DocumentAccess $access, ClientFolders $clients): JsonResponse
    {
        $user = $this->actor($request);
        $data = $request->validate([
            'client_ref' => ['required', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:200'],
        ]);

        $workspaceId = $access->authorizeAdmin($user);
        $existed = $clients->find($workspaceId, $data['client_ref']) instanceof Folder;
        $folder = $clients->ensure($workspaceId, $data['client_ref'], trim($data['name']), $user);

        return response()->json(['data' => [
            'client_ref' => $folder->client_ref,
            'name' => $folder->client_name,
            'folder_id' => $folder->id,
        ]], $existed ? Response::HTTP_OK : Response::HTTP_CREATED);
    }
}
