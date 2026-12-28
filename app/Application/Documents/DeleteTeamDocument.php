<?php

namespace App\Application\Documents;

use App\Application\Documents\Contracts\DocumentLibraryRepository;

class DeleteTeamDocument
{
    public function __construct(private readonly DocumentLibraryRepository $library) {}

    public function handle(int $teamId, ?int $folderId, int $documentId): void
    {
        $this->library->deleteDocument($teamId, $folderId, $documentId);
    }
}
