<?php

namespace App\Livewire\Team;

use App\Application\Documents\CreateDocumentFolder;
use App\Application\Documents\Data\DocumentUploadData;
use App\Application\Documents\DeleteDocumentFolder;
use App\Application\Documents\DeleteTeamDocument;
use App\Application\Documents\Queries\ListTeamDocuments;
use App\Application\Documents\StoreTeamDocuments;
use App\Domain\Documents\Exceptions\DocumentFolderAlreadyExists;
use App\Domain\Documents\Exceptions\DocumentFolderNotEmpty;
use App\Models\Team;
use App\Models\TeamDocument;
use App\Rules\DocumentFileType;
use App\Rules\UploadBatchSize;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Str;
use Illuminate\View\View;
use League\Flysystem\UnableToRetrieveMetadata;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Throwable;

class DocumentLibrary extends Component
{
    use AuthorizesRequests, WithFileUploads, WithPagination;

    public const MAX_FILES = UploadBatchSize::MAX_FILES;

    public const MAX_FILE_SIZE_KB = UploadBatchSize::MAX_FILE_SIZE_KB;

    #[Locked]
    public Team $team;

    #[Locked]
    public ?int $folderId = null;

    #[Locked]
    public string $editor = '';

    #[Locked]
    public string $feedback = '';

    public string $folderName = '';

    /** @var list<TemporaryUploadedFile> */
    public array $pendingFiles = [];

    public function mount(Team $team): void
    {
        $this->team = $team;
        $this->authorizeLibraryAccess();
    }

    public function placeholder(): string
    {
        return '<p class="loading-status mx-auto max-w-6xl text-sm text-muted-foreground" role="status">Carregando documentos…</p>';
    }

    public function openFolder(?int $folderId): void
    {
        $this->authorizeLibraryAccess();
        $this->folderId = $folderId;
        $this->feedback = '';
        $this->resetEditor();
        $this->resetPage('documentFoldersPage');
        $this->resetPage('teamDocumentsPage');
    }

    public function showFolderForm(): void
    {
        $this->authorizeLibraryAccess();
        $this->resetEditor();
        $this->feedback = '';
        $this->editor = 'folder';
    }

    public function showUploadForm(): void
    {
        $this->authorizeLibraryAccess();
        $this->resetEditor();
        $this->feedback = '';
        $this->editor = 'upload';
    }

    public function cancel(): void
    {
        $this->authorizeLibraryAccess();
        $this->resetEditor();
    }

    public function updatedPendingFiles(): void
    {
        $this->resetValidation();
    }

    public function createFolder(CreateDocumentFolder $createDocumentFolder): void
    {
        $this->authorizeLibraryAccess();
        $this->folderName = trim($this->folderName);
        $this->validate(['folderName' => 'required|string|max:120'], [
            'folderName.required' => 'Informe o nome da pasta.',
            'folderName.max' => 'O nome da pasta deve ter até 120 caracteres.',
        ]);

        try {
            $createDocumentFolder->handle($this->team->id, $this->folderId, $this->folderName);
        } catch (DocumentFolderAlreadyExists $exception) {
            $this->addError('folderName', $exception->getMessage());

            return;
        }

        $this->resetPage('documentFoldersPage');
        $this->resetEditor();
        $this->feedback = 'Pasta criada.';
    }

    public function deleteFolder(int $folderId, DeleteDocumentFolder $deleteFolder): void
    {
        $this->authorize('delete', [TeamDocument::class, $this->team]);
        $this->feedback = '';
        $this->resetErrorBag('deletion');

        try {
            $deleteFolder->handle($this->team->id, $this->folderId, $folderId);
            $this->feedback = 'Pasta excluída.';
        } catch (DocumentFolderNotEmpty $exception) {
            $this->addError('deletion', $exception->getMessage());
        } catch (ModelNotFoundException) {
            abort(404);
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('deletion', 'Não foi possível excluir a pasta. Tente novamente.');
        }
    }

    public function deleteDocument(int $documentId, DeleteTeamDocument $deleteDocument): void
    {
        $this->authorize('delete', [TeamDocument::class, $this->team]);
        $this->feedback = '';
        $this->resetErrorBag('deletion');

        try {
            $deleteDocument->handle($this->team->id, $this->folderId, $documentId);
            $this->feedback = 'Arquivo excluído.';
        } catch (ModelNotFoundException) {
            abort(404);
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('deletion', 'Não foi possível excluir o arquivo. Tente novamente.');
        }
    }

    public function uploadDocuments(StoreTeamDocuments $storeTeamDocuments): void
    {
        $this->authorizeLibraryAccess();
        $this->validate([
            'pendingFiles' => ['required', 'array', 'max:'.self::MAX_FILES],
        ], [
            'pendingFiles.required' => 'Selecione pelo menos um arquivo.',
            'pendingFiles.max' => 'Selecione até cinco arquivos por envio.',
        ]);

        try {
            $this->validate([
                'pendingFiles' => [new UploadBatchSize],
                'pendingFiles.*' => [
                    'bail',
                    'file',
                    new DocumentFileType,
                    'max:'.self::MAX_FILE_SIZE_KB,
                ],
            ], [
                'pendingFiles.*.max' => 'Cada arquivo pode ter até 10 MiB.',
            ]);
        } catch (UnableToRetrieveMetadata) {
            $this->reset('pendingFiles');
            $this->addError('pendingFiles', 'Um dos arquivos não foi recebido. Selecione os arquivos novamente.');

            return;
        }

        try {
            $uploads = array_map($this->uploadData(...), $this->pendingFiles);
            $storeTeamDocuments->handle($this->team->id, $this->folderId, $uploads);
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('pendingFiles', 'Não foi possível enviar os documentos. Tente novamente.');

            return;
        }

        $this->resetPage('teamDocumentsPage');
        $this->resetEditor();
        $this->feedback = count($uploads) === 1 ? 'Documento enviado.' : 'Documentos enviados.';
    }

    public function render(ListTeamDocuments $listTeamDocuments): View
    {
        $this->authorizeLibraryAccess();

        try {
            $contents = $listTeamDocuments->handle($this->team->id, $this->folderId);
            $reload = false;
            foreach (['documentFoldersPage' => $contents->folders, 'teamDocumentsPage' => $contents->documents] as $pageName => $list) {
                if ($list->currentPage() > $list->lastPage()) {
                    $this->setPage($list->lastPage(), $pageName);
                    $reload = true;
                }
            }
            if ($reload) {
                $contents = $listTeamDocuments->handle($this->team->id, $this->folderId);
            }
        } catch (ModelNotFoundException) {
            abort(404);
        }

        return view('livewire.team.document-library', [
            'contents' => $contents,
            'canDelete' => auth()->user()->can('delete', [TeamDocument::class, $this->team]),
        ]);
    }

    private function authorizeLibraryAccess(): void
    {
        $this->authorize('access', [TeamDocument::class, $this->team]);
    }

    private function resetEditor(): void
    {
        $this->reset('editor', 'folderName', 'pendingFiles');
        $this->resetValidation();
    }

    private function uploadData(TemporaryUploadedFile $uploadedFile): DocumentUploadData
    {
        $name = Str::afterLast(str_replace('\\', '/', $uploadedFile->getClientOriginalName()), '/');
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', $name));

        return new DocumentUploadData($uploadedFile->getRealPath(), Str::limit($name ?: 'documento', 240, ''), (int) $uploadedFile->getSize());
    }
}
