<?php

declare(strict_types=1);

namespace Magna\Dms\Support;

enum AssignableType: string
{
    case Folder = 'folder';
    case Document = 'document';
}
