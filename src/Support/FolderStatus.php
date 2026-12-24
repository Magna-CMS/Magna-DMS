<?php

declare(strict_types=1);

namespace Magna\Dms\Support;

/** Where a client folder stands: working, shelved, or past its end date. */
enum FolderStatus: string
{
    case Active = 'active';
    case Archived = 'archived';
    case Expired = 'expired';
}
