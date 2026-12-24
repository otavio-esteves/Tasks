<?php

namespace App\Application\Documents\Queries;

use App\Application\Documents\Contracts\DocumentLibraryRepository;
use App\Application\Documents\Data\DocumentLibraryContents;

class ListTeamDocuments
{
    public function __construct(private readonly DocumentLibraryRepository $library) {}

    public function handle(int $teamId, ?int $folderId): DocumentLibraryContents
    {
        return $this->library->contents($teamId, $folderId);
    }
}
