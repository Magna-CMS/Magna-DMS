<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Magna\Dms\Events\CommentPosted;
use Magna\Dms\Events\FolderCommentPosted;
use Magna\Dms\Models\Comment;
use Magna\Dms\Models\Document;
use Magna\Dms\Models\Folder;
use Magna\Dms\Models\WorkspaceMember;
use Magna\Dms\Support\ModelId;
use Magna\Dms\Tenancy\CurrentWorkspace;
use Magna\Users\User;

/**
 * Staff comments on documents. Who may read or post is the document's own
 * permission ({@see DocumentAccess}); this class holds what a thread is for:
 * only the author rewrites a comment, the author or a workspace owner/admin
 * removes it, and only people in the workspace can be named.
 */
final class CommentService
{
    public function __construct(private readonly CurrentWorkspace $workspaces) {}

    /** @param  list<string>  $mentions */
    public function add(Document $document, string $body, User $author, array $mentions = []): Comment
    {
        $named = $this->namable($document->workspace_id, $mentions, ModelId::of($author));

        $comment = Comment::acrossAllWorkspaces()->create([
            'workspace_id' => $document->workspace_id,
            'document_id' => $document->id,
            'user_id' => ModelId::of($author),
            'body' => $body,
            'mentions' => $named,
        ]);

        CommentPosted::dispatch($comment, $document, $named);

        return $comment;
    }

    /** @param  list<string>  $mentions */
    public function addToFolder(Folder $folder, string $body, User $author, array $mentions = []): Comment
    {
        $named = $this->namable($folder->workspace_id, $mentions, ModelId::of($author));

        $comment = Comment::acrossAllWorkspaces()->create([
            'workspace_id' => $folder->workspace_id,
            'folder_id' => $folder->id,
            'user_id' => ModelId::of($author),
            'body' => $body,
            'mentions' => $named,
        ]);

        FolderCommentPosted::dispatch($comment, $folder, $named);

        return $comment;
    }

    /**
     * Replaces the text and the people named. Only people not already named are
     * announced, so fixing a typo does not notify everyone again.
     *
     * @param  list<string>  $mentions
     */
    public function rewrite(Comment $comment, Document|Folder $node, string $body, array $mentions): Comment
    {
        $named = $this->namable($comment->workspace_id, $mentions, $comment->user_id);
        $fresh = array_values(array_diff($named, $comment->mentions ?? []));

        $comment->forceFill(['body' => $body, 'mentions' => $named, 'edited_at' => Carbon::now()])->save();

        if ($fresh !== []) {
            $node instanceof Document
                ? CommentPosted::dispatch($comment, $node, $fresh)
                : FolderCommentPosted::dispatch($comment, $node, $fresh);
        }

        return $comment;
    }

    /** @return Collection<int, Comment> oldest first */
    public function for(Document $document): Collection
    {
        return Comment::acrossAllWorkspaces()
            ->where('document_id', $document->id)
            ->with('author')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    /** @return Collection<int, Comment> oldest first */
    public function forFolder(Folder $folder): Collection
    {
        return Comment::acrossAllWorkspaces()
            ->where('folder_id', $folder->id)
            ->with('author')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    public function canEdit(User $user, Comment $comment): bool
    {
        return $comment->user_id !== null && $comment->user_id === ModelId::of($user);
    }

    public function canDelete(User $user, Comment $comment): bool
    {
        if ($this->canEdit($user, $comment)) {
            return true;
        }

        return $this->workspaces->roleIn($user, $comment->workspace_id)?->managesAll() ?? false;
    }

    /**
     * Mentioned ids that are members of the workspace, minus the author.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function namable(string $workspaceId, array $ids, ?string $authorId): array
    {
        $ids = array_values(array_unique(array_filter($ids, static fn (string $id): bool => $id !== $authorId)));

        if ($ids === []) {
            return [];
        }

        $members = WorkspaceMember::query()
            ->where('workspace_id', $workspaceId)
            ->whereIn('user_id', $ids)
            ->get()
            ->map(static fn (WorkspaceMember $member): string => $member->user_id)
            ->all();

        return array_values(array_intersect($ids, $members));
    }
}
