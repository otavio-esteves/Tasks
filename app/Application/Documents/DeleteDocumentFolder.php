<?php

namespace App\Application\Documents;

use App\Application\Documents\Contracts\DocumentLibraryRepository;

class DeleteDocumentFolder
{
    public function __construct(private readonly DocumentLibraryRepository $library) {}

    public function handle(int $teamId, ?int $parentId, int $folderId): void
    {
        $this->library->deleteFolder($teamId, $parentId, $folderId);
    }
}
