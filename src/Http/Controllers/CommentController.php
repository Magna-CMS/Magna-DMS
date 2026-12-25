<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Controllers;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Magna\Dms\Http\Requests\CommentRequest;
use Magna\Dms\Http\Resources\CommentResource;
use Magna\Dms\Models\Comment;
use Magna\Dms\Models\Document;
use Magna\Dms\Models\Folder;
use Magna\Dms\Services\CommentService;
use Magna\Dms\Services\DocumentAccess;
use Magna\Dms\Support\AssignmentPermission;
use Magna\Users\User;
use Symfony\Component\HttpFoundation\Response;

/**
 * Staff comments on a document or a folder. Anyone who can see the document may read and
 * post — a view-only person commenting is the point — but only the author
 * rewrites a comment, and the author or a workspace owner/admin removes it.
 */
final class CommentController extends DmsController
{
    public function index(Request $request, Document $document, DocumentAccess $access, CommentService $comments): AnonymousResourceCollection
    {
        $user = $this->actor($request);
        $access->authorize($user, $document, AssignmentPermission::View);

        $thread = $comments->for($document);
        $this->rememberAbilities($request, $comments, $user, $thread->all());

        return CommentResource::collection($thread);
    }

    public function store(CommentRequest $request, Document $document, DocumentAccess $access, CommentService $comments): JsonResponse
    {
        $user = $this->actor($request);
        $access->authorize($user, $document, AssignmentPermission::View);

        $comment = $comments->add($document, $request->body(), $user, $request->mentions())->load('author');
        $this->rememberAbilities($request, $comments, $user, [$comment]);

        return CommentResource::make($comment)->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function folderIndex(Request $request, Folder $folder, DocumentAccess $access, CommentService $comments): AnonymousResourceCollection
    {
        $user = $this->actor($request);
        $access->authorize($user, $folder, AssignmentPermission::View);

        $thread = $comments->forFolder($folder);
        $this->rememberAbilities($request, $comments, $user, $thread->all());

        return CommentResource::collection($thread);
    }

    public function folderStore(CommentRequest $request, Folder $folder, DocumentAccess $access, CommentService $comments): JsonResponse
    {
        $user = $this->actor($request);
        $access->authorize($user, $folder, AssignmentPermission::View);

        $comment = $comments->addToFolder($folder, $request->body(), $user, $request->mentions())->load('author');
        $this->rememberAbilities($request, $comments, $user, [$comment]);

        return CommentResource::make($comment)->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(CommentRequest $request, string $comment, DocumentAccess $access, CommentService $comments): CommentResource
    {
        $user = $this->actor($request);
        [$model, $node] = $this->resolve($user, $comment, $access);

        if (! $comments->canEdit($user, $model)) {
            throw new AuthorizationException('Only the author may edit a comment.');
        }

        $comments->rewrite($model, $node, $request->body(), $request->mentions());
        $this->rememberAbilities($request, $comments, $user, [$model->load('author')]);

        return CommentResource::make($model);
    }

    public function destroy(Request $request, string $comment, DocumentAccess $access, CommentService $comments): JsonResponse
    {
        $user = $this->actor($request);
        [$model] = $this->resolve($user, $comment, $access);

        if (! $comments->canDelete($user, $model)) {
            throw new AuthorizationException('Only the author or a workspace admin may remove a comment.');
        }

        $model->delete();

        return response()->json(['message' => 'Comment removed.']);
    }

    /**
     * The comment and the document or folder it sits on, 404 unless the caller can see it.
     *
     * @return array{Comment, Document|Folder}
     */
    private function resolve(User $user, string $id, DocumentAccess $access): array
    {
        $comment = Comment::acrossAllWorkspaces()->findOrFail($id);
        $node = $comment->folder_id !== null
            ? Folder::acrossAllWorkspaces()->findOrFail($comment->folder_id)
            : Document::acrossAllWorkspaces()->withTrashed()->findOrFail($comment->document_id);
        $access->authorize($user, $node, AssignmentPermission::View);

        return [$comment, $node];
    }

    /** @param  iterable<Comment>  $thread */
    private function rememberAbilities(Request $request, CommentService $comments, User $user, iterable $thread): void
    {
        $map = [];

        foreach ($thread as $comment) {
            $map[$comment->id] = ['edit' => $comments->canEdit($user, $comment), 'delete' => $comments->canDelete($user, $comment)];
        }

        // A FormRequest is a copy of the request the resource later receives.
        $request->attributes->set('dms_comment_abilities', $map);
        request()->attributes->set('dms_comment_abilities', $map);
    }
}
