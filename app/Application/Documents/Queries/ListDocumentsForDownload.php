<?php

namespace App\Application\Documents\Queries;

use App\Application\Documents\Contracts\DocumentLibraryRepository;
use App\Models\TeamDocument;

class ListDocumentsForDownload
{
    public function __construct(private readonly DocumentLibraryRepository $library) {}

    /** @return iterable<TeamDocument> */
    public function handle(int $teamId, ?int $folderId): iterable
    {
        return $this->library->documentsInFolder($teamId, $folderId);
    }
}
