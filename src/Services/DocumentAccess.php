<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Magna\Dms\Models\Assignment;
use Magna\Dms\Models\Document;
use Magna\Dms\Models\Folder;
use Magna\Dms\Support\AssignableType;
use Magna\Dms\Support\AssignmentPermission;
use Magna\Dms\Support\ModelId;
use Magna\Dms\Tenancy\CurrentWorkspace;
use Magna\Dms\Tenancy\WorkspaceRole;
use Magna\Users\User;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Works out what a person may do with one folder or document.
 *
 * Owner and admin of the workspace hold Manage over all of it. Member hold
 * only what an assignment grants on the node or on a folder above it
 * (assignments cascade downwards, never up).
 *
 * A node of another workspace is answered with a 404, not a 403: route-model
 * binding runs before the scope can know the caller, so this is the layer that
 * keeps workspaces apart and it must not confirm the row exists.
 */
final class DocumentAccess
{
    private const MAX_DEPTH = 50;

    public function __construct(private readonly CurrentWorkspace $workspaces) {}

    public function workspaceIdFor(User $user): ?string
    {
        return $this->workspaces->idFor($user);
    }

    public function permissionFor(User $user, Folder|Document $node): ?AssignmentPermission
    {
        $workspaceId = $this->workspaces->idFor($user);

        if ($workspaceId === null || $node->workspace_id !== $workspaceId) {
            return null;
        }

        $role = $this->workspaces->roleIn($user, $workspaceId);

        if ($role === null) {
            return null;
        }

        if (! $this->clientAllowed($user, $workspaceId, $node)) {
            return null;
        }

        if ($role->managesAll()) {
            return AssignmentPermission::Manage;
        }

        return $this->fromAssignments($user, $node);
    }

    public function can(User $user, Folder|Document $node, AssignmentPermission $needed): bool
    {
        $held = $this->permissionFor($user, $node);

        return $held !== null && $held->atLeast($needed);
    }

    /**
     * @throws NotFoundHttpException another workspace's node, or none reachable
     * @throws AuthorizationException reachable, but not strongly enough
     */
    public function authorize(User $user, Folder|Document $node, AssignmentPermission $needed): void
    {
        $held = $this->permissionFor($user, $node);

        if ($held === null) {
            throw new NotFoundHttpException('Not found.');
        }

        if (! $held->atLeast($needed)) {
            throw new AuthorizationException('You do not have permission to do that.');
        }
    }

    /** Owner / admin only: creating top-level folders, the recycle bin. */
    public function authorizeAdmin(User $user): string
    {
        $workspaceId = $this->workspaces->idFor($user);
        $role = $workspaceId !== null ? $this->workspaces->roleIn($user, $workspaceId) : null;

        if ($workspaceId === null || $role === null || ! $role->managesAll()) {
            throw new AuthorizationException('Only a workspace owner or admin may do that.');
        }

        return $workspaceId;
    }

    /**
     * Owner / admin who is not limited to some clients: the recycle bin and
     * the workspace-wide reports span every client, so a limited person is refused.
     */
    public function authorizeUnrestrictedAdmin(User $user): string
    {
        $workspaceId = $this->authorizeAdmin($user);

        if ($this->workspaces->allowedClientRefs($user, $workspaceId) !== null) {
            throw new AuthorizationException('Only a workspace owner or admin may do that.');
        }

        return $workspaceId;
    }

    /**
     * Top-level folders this user may open: all of them for a admin, and for
     * member the folders they were assigned, minus any already inside another
     * assigned folder.
     *
     * @return Collection<int, Folder>
     */
    public function rootFolders(User $user): Collection
    {
        $workspaceId = $this->workspaces->idFor($user);

        if ($workspaceId === null) {
            return new Collection;
        }

        $role = $this->workspaces->roleIn($user, $workspaceId);

        if ($role === null) {
            return new Collection;
        }

        return $this->withinClientLimit($user, $workspaceId, $this->unrestrictedRoots($user, $workspaceId, $role));
    }

    /** @return Collection<int, Folder> */
    private function unrestrictedRoots(User $user, string $workspaceId, WorkspaceRole $role): Collection
    {
        if ($role->managesAll()) {
            return Folder::query()->where('workspace_id', $workspaceId)->whereNull('parent_id')->orderBy('name')->get();
        }

        $assigned = array_values($this->userAssignments($user, $workspaceId, AssignableType::Folder)->map(fn (Assignment $a): string => $a->assignable_id)->all());

        if ($assigned === []) {
            return new Collection;
        }

        return Folder::query()
            ->where('workspace_id', $workspaceId)
            ->whereIn('id', $assigned)
            ->orderBy('name')
            ->get()
            ->reject(fn (Folder $folder): bool => $this->hasAssignedAncestor($folder, $assigned))
            ->values();
    }

    /** The client this node belongs to: the nearest folder at or above it that names one. */
    public function clientRefOf(Folder|Document $node): ?string
    {
        $folder = $node instanceof Document ? Folder::acrossAllWorkspaces()->find($node->folder_id) : $node;

        if (! $folder instanceof Folder) {
            return null;
        }

        foreach ($this->folderChain($folder) as $id) {
            $ancestor = $id === $folder->id ? $folder : Folder::acrossAllWorkspaces()->find($id);

            if ($ancestor instanceof Folder && $ancestor->client_ref !== null) {
                return $ancestor->client_ref;
            }
        }

        return null;
    }

    /**
     * Drops the folders of clients the person is not limited to. For listing the
     * children of a folder already authorised: a shared or system folder can
     * hold one folder per client.
     *
     * @param  Collection<int, Folder>  $folders
     * @return Collection<int, Folder>
     */
    public function withinClientLimit(User $user, string $workspaceId, Collection $folders): Collection
    {
        $allowed = $this->workspaces->allowedClientRefs($user, $workspaceId);

        return $folders->filter(fn (Folder $folder): bool => $this->refAllowed($folder->client_ref, $allowed))->values();
    }

    /**
     * The folder and its ancestors, nearest first.
     *
     * @return list<string>
     */
    public function folderChain(Folder $folder): array
    {
        $ids = [$folder->id];
        $current = $folder;

        for ($depth = 0; $depth < self::MAX_DEPTH && $current->parent_id !== null; $depth++) {
            $parent = Folder::acrossAllWorkspaces()->find($current->parent_id);

            if (! $parent instanceof Folder || $parent->workspace_id !== $folder->workspace_id) {
                break;
            }

            $ids[] = $parent->id;
            $current = $parent;
        }

        return $ids;
    }

    /**
     * Where a folder sits: its ancestors then itself, outermost first, as
     * id and name pairs for a breadcrumb.
     *
     * @return list<array{id: string, name: string}>
     */
    public function breadcrumbs(Folder $folder): array
    {
        $crumbs = [];

        foreach (array_reverse($this->folderChain($folder)) as $id) {
            $node = $id === $folder->id ? $folder : Folder::acrossAllWorkspaces()->find($id);

            if ($node instanceof Folder) {
                $crumbs[] = ['id' => $node->id, 'name' => $node->name];
            }
        }

        return $crumbs;
    }

    private function clientAllowed(User $user, string $workspaceId, Folder|Document $node): bool
    {
        $allowed = $this->workspaces->allowedClientRefs($user, $workspaceId);

        return $allowed === null || $this->refAllowed($this->clientRefOf($node), $allowed);
    }

    /** @param  list<string>|null  $allowed */
    private function refAllowed(?string $ref, ?array $allowed): bool
    {
        return $allowed === null || $ref === null || in_array($ref, $allowed, true);
    }

    private function fromAssignments(User $user, Folder|Document $node): ?AssignmentPermission
    {
        $folder = $node instanceof Document
            ? Folder::acrossAllWorkspaces()->find($node->folder_id)
            : $node;

        $folderIds = $folder instanceof Folder ? $this->folderChain($folder) : [];

        $held = null;

        foreach ($this->userAssignments($user, $node->workspace_id) as $assignment) {
            $applies = match ($assignment->assignable_type) {
                AssignableType::Folder => in_array($assignment->assignable_id, $folderIds, true),
                AssignableType::Document => $node instanceof Document && $assignment->assignable_id === $node->id,
            };

            if ($applies && ($held === null || $assignment->permission->atLeast($held))) {
                $held = $assignment->permission;
            }
        }

        return $held;
    }

    /** @var array<string, Collection<int, Assignment>> */
    private array $assignmentCache = [];

    /** @return Collection<int, Assignment> */
    private function userAssignments(User $user, string $workspaceId, ?AssignableType $type = null): Collection
    {
        $key = $workspaceId.'|'.ModelId::of($user);

        $this->assignmentCache[$key] ??= Assignment::acrossAllWorkspaces()
            ->where('workspace_id', $workspaceId)
            ->where('user_id', ModelId::of($user))
            // A lapsed grant is as good as none.
            ->where(static fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', Carbon::now()))
            ->get();

        $all = $this->assignmentCache[$key];

        return $type === null ? $all : $all->filter(fn (Assignment $a): bool => $a->assignable_type === $type)->values();
    }

    /** Drops cached grants after the assignment endpoints change them. */
    public function forgetAssignments(): void
    {
        $this->assignmentCache = [];
    }

    /** @param  list<string>  $assignedIds */
    private function hasAssignedAncestor(Folder $folder, array $assignedIds): bool
    {
        $chain = $this->folderChain($folder);
        array_shift($chain);

        return array_intersect($chain, $assignedIds) !== [];
    }
}
