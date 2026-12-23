<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Controllers;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Magna\Dms\Models\Document;
use Magna\Dms\Models\Folder;
use Magna\Dms\Services\DocumentAccess;
use Magna\Users\User;

abstract class DmsController extends Controller
{
    /**
     * Notes the caller's permission on each node so a resource can report it:
     * the screen decides which buttons to show from this, the server still
     * refuses what the caller may not do.
     *
     * @param  iterable<Folder|Document>  $nodes
     */
    protected function rememberPermissions(Request $request, DocumentAccess $access, iterable $nodes): void
    {
        $user = $this->actor($request);
        $known = $request->attributes->get('dms_permissions');
        $map = is_array($known) ? $known : [];

        foreach ($nodes as $node) {
            $map[$node->id] = $access->permissionFor($user, $node)?->value;
        }

        // A FormRequest is a copy of the request the resource later receives,
        // so the map is written to both.
        $request->attributes->set('dms_permissions', $map);
        request()->attributes->set('dms_permissions', $map);
    }

    protected function actor(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new AuthenticationException;
        }

        return $user;
    }
}
