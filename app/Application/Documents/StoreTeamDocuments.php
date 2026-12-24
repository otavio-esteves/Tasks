<?php

namespace App\Application\Documents;

use App\Application\Documents\Contracts\DocumentLibraryRepository;
use App\Application\Documents\Data\DocumentUploadData;

class StoreTeamDocuments
{
    public function __construct(private readonly DocumentLibraryRepository $library) {}

    /** @param list<DocumentUploadData> $uploads */
    public function handle(int $teamId, ?int $folderId, array $uploads): void
    {
        $this->library->store($teamId, $folderId, $uploads);
    }
}
