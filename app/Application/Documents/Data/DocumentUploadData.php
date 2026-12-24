<?php

namespace App\Application\Documents\Data;

final readonly class DocumentUploadData
{
    public function __construct(
        public string $sourcePath,
        public string $name,
        public int $size,
    ) {}
}
