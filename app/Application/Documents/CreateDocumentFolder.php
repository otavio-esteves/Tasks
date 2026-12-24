<?php

namespace App\Application\Documents;

use App\Application\Documents\Contracts\DocumentLibraryRepository;

class CreateDocumentFolder
{
    public function __construct(private readonly DocumentLibraryRepository $library) {}

    public function handle(int $teamId, ?int $parentId, string $name): void
    {
        $this->library->createFolder($teamId, $parentId, $name);
    }
}
