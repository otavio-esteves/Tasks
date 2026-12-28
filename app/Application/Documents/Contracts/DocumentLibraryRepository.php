<?php

namespace App\Application\Documents\Contracts;

use App\Application\Documents\Data\DocumentLibraryContents;
use App\Application\Documents\Data\DocumentUploadData;
use App\Models\TeamDocument;

interface DocumentLibraryRepository
{
    public function contents(int $teamId, ?int $folderId): DocumentLibraryContents;

    public function createFolder(int $teamId, ?int $parentId, string $name): void;

    public function deleteFolder(int $teamId, ?int $parentId, int $folderId): void;

    /** @param list<DocumentUploadData> $uploads */
    public function store(int $teamId, ?int $folderId, array $uploads): void;

    public function deleteDocument(int $teamId, ?int $folderId, int $documentId): void;

    public function getDocument(int $teamId, int $id): TeamDocument;

    /** @return iterable<TeamDocument> */
    public function documentsInFolder(int $teamId, ?int $folderId): iterable;
}
