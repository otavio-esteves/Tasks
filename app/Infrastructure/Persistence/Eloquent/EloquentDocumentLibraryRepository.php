<?php

namespace App\Infrastructure\Persistence\Eloquent;

use App\Application\Documents\Contracts\DocumentLibraryRepository;
use App\Application\Documents\Data\DocumentLibraryContents;
use App\Domain\Documents\Exceptions\DocumentFolderAlreadyExists;
use App\Domain\Documents\Exceptions\DocumentFolderNotEmpty;
use App\Models\DocumentFolder;
use App\Models\Team;
use App\Models\TeamDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class EloquentDocumentLibraryRepository implements DocumentLibraryRepository
{
    public function contents(int $teamId, ?int $folderId): DocumentLibraryContents
    {
        $folder = $this->findFolder($teamId, $folderId);

        $folders = $this->foldersQuery($teamId, $folderId)
            ->orderBy('name')->orderBy('id')->paginate(20, ['*'], 'documentFoldersPage');

        $documents = $this->documentsQuery($teamId, $folderId)
            ->orderByDesc('id')->paginate(20, ['id', 'name', 'size', 'created_at'], 'teamDocumentsPage');

        return new DocumentLibraryContents($folder, $folders, $documents);
    }

    public function createFolder(int $teamId, ?int $parentId, string $name): void
    {
        DB::transaction(function () use ($teamId, $parentId, $name): void {
            Team::query()->lockForUpdate()->findOrFail($teamId);
            $this->findFolder($teamId, $parentId);

            if ($this->foldersQuery($teamId, $parentId)->whereRaw('LOWER(name) = LOWER(?)', [$name])->exists()) {
                throw new DocumentFolderAlreadyExists;
            }

            DocumentFolder::query()->create(['team_id' => $teamId, 'parent_id' => $parentId, 'name' => $name]);
        });
    }

    public function deleteFolder(int $teamId, ?int $parentId, int $folderId): void
    {
        DB::transaction(function () use ($teamId, $parentId, $folderId): void {
            // A criação de pastas e o envio de arquivos usam o mesmo bloqueio.
            Team::query()->lockForUpdate()->findOrFail($teamId);
            $folder = $this->foldersQuery($teamId, $parentId)->lockForUpdate()->findOrFail($folderId);

            if (DocumentFolder::query()->where('parent_id', $folder->id)->exists()
                || TeamDocument::query()->where('folder_id', $folder->id)->exists()) {
                throw new DocumentFolderNotEmpty;
            }

            $folder->delete();
        });
    }

    public function store(int $teamId, ?int $folderId, array $uploads): void
    {
        $disk = Storage::disk('local');
        $paths = [];

        try {
            DB::transaction(function () use ($teamId, $folderId, $uploads, $disk, &$paths): void {
                Team::query()->lockForUpdate()->findOrFail($teamId);
                $this->findFolder($teamId, $folderId);

                foreach ($uploads as $upload) {
                    $path = $disk->putFile("team-documents/{$teamId}", new File($upload->sourcePath));
                    if ($path === false) {
                        throw new RuntimeException('Não foi possível gravar o documento.');
                    }

                    $paths[] = $path;
                    TeamDocument::query()->create([
                        'team_id' => $teamId,
                        'folder_id' => $folderId,
                        'name' => $upload->name,
                        'path' => $path,
                        'size' => $upload->size,
                    ]);
                }
            });
        } catch (Throwable $exception) {
            $disk->delete($paths);

            throw $exception;
        }
    }

    public function deleteDocument(int $teamId, ?int $folderId, int $documentId): void
    {
        DB::transaction(function () use ($teamId, $folderId, $documentId): void {
            $document = $this->documentsQuery($teamId, $folderId)->lockForUpdate()->findOrFail($documentId);
            if (! $document->delete() || ! Storage::disk('local')->delete($document->path)) {
                throw new RuntimeException('Não foi possível excluir o arquivo.');
            }
        });
    }

    public function getDocument(int $teamId, int $id): TeamDocument
    {
        return TeamDocument::query()->where('team_id', $teamId)->findOrFail($id);
    }

    public function documentsInFolder(int $teamId, ?int $folderId): iterable
    {
        $this->findFolder($teamId, $folderId);

        return $this->documentsQuery($teamId, $folderId)
            ->select('id', 'name', 'path', 'size')->lazyByIdDesc();
    }

    /** @return Builder<DocumentFolder> */
    private function foldersQuery(int $teamId, ?int $parentId): Builder
    {
        return DocumentFolder::query()->where('team_id', $teamId)->where('parent_id', $parentId);
    }

    /** @return Builder<TeamDocument> */
    private function documentsQuery(int $teamId, ?int $folderId): Builder
    {
        return TeamDocument::query()->where('team_id', $teamId)->where('folder_id', $folderId);
    }

    private function findFolder(int $teamId, ?int $id): ?DocumentFolder
    {
        return $id === null ? null : DocumentFolder::query()->where('team_id', $teamId)->findOrFail($id);
    }
}
