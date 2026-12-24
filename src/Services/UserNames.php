<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Magna\Dms\Support\ModelId;
use Magna\Users\User;

/** Display names for ids stored on DMS rows, in one query. */
final class UserNames
{
    /**
     * @param  iterable<mixed>  $ids
     * @return array<string, string>
     */
    public function for(iterable $ids): array
    {
        $wanted = [];

        foreach ($ids as $id) {
            if (is_string($id) && $id !== '') {
                $wanted[$id] = $id;
            }
        }

        if ($wanted === []) {
            return [];
        }

        $names = [];

        foreach (User::query()->whereKey(array_values($wanted))->get(['id', 'name']) as $user) {
            $names[ModelId::of($user)] = $user->name;
        }

        return $names;
    }
}
