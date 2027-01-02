<?php

declare(strict_types=1);

namespace Magna\Dms\Support;

use Illuminate\Support\Carbon;

/** A shared document as a client may know it: no folder, no people, no notes. */
final readonly class SharedDocument
{
    public function __construct(
        public string $documentId,
        public string $title,
        public string $documentType,
        public string $fileName,
        public string $mimeType,
        public int $sizeBytes,
        public ?Carbon $sharedAt,
    ) {}
}
