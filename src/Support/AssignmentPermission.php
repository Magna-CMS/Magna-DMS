<?php

declare(strict_types=1);

namespace Magna\Dms\Support;

/**
 * What an assignment grants on one node. Ranked: a stronger grant includes
 * every weaker one.
 */
enum AssignmentPermission: string
{
    case View = 'view';
    case Upload = 'upload';
    case Edit = 'edit';
    case Manage = 'manage';

    public function rank(): int
    {
        return match ($this) {
            self::View => 1,
            self::Upload => 2,
            self::Edit => 3,
            self::Manage => 4,
        };
    }

    public function atLeast(self $other): bool
    {
        return $this->rank() >= $other->rank();
    }
}
