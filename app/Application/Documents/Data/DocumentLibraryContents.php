<?php

namespace App\Application\Documents\Data;

use App\Models\DocumentFolder;
use App\Models\TeamDocument;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class DocumentLibraryContents
{
    /**
     * @param  LengthAwarePaginator<int, DocumentFolder>  $folders
     * @param  LengthAwarePaginator<int, TeamDocument>  $documents
     */
    public function __construct(
        public ?DocumentFolder $folder,
        public LengthAwarePaginator $folders,
        public LengthAwarePaginator $documents,
    ) {}
}
