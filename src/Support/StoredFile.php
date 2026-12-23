<?php

declare(strict_types=1);

namespace Magna\Dms\Support;

/** What a plugin keeps after handing a file to the DMS. */
final readonly class StoredFile
{
    public function __construct(
        public string $documentId,
        public string $versionId,
        public string $folderId,
        public string $fileName,
        public int $sizeBytes,
        public string $sha256,
    ) {}
}
