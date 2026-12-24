<?php

namespace App\Application\Documents\Queries;

use App\Application\Documents\Contracts\DocumentLibraryRepository;
use App\Models\TeamDocument;

class GetTeamDocument
{
    public function __construct(private readonly DocumentLibraryRepository $library) {}

    public function handle(int $teamId, int $documentId): TeamDocument
    {
        return $this->library->getDocument($teamId, $documentId);
    }
}
