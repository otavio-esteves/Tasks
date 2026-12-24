<?php

namespace Tests\Feature\Documents;

use App\Application\Documents\Data\DocumentUploadData;
use App\Application\Documents\StoreTeamDocuments;
use App\Application\System\Data\SystemAccessData;
use App\Application\System\UpdateSystemAccess;
use App\Application\Teams\DeleteTeam;
use App\Domain\Teams\Exceptions\TeamHasActiveDependencies;
use App\Livewire\Team\DocumentLibrary;
use App\Models\DocumentFolder;
use App\Models\Team;
use App\Models\TeamDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\Exception\FileNotFoundException;
use Tests\TestCase;
use ZipArchive;

class DocumentLibraryTest extends TestCase
{
    use RefreshDatabase;

    public function test_team_member_can_create_nested_folders_upload_and_download_documents(): void
    {
        Storage::fake('local');
        $team = Team::factory()->create();
        $user = User::factory()->forTeam($team)->create();

        $library = Livewire::actingAs($user)->test(DocumentLibrary::class, ['team' => $team])
            ->call('showFolderForm')
            ->set('folderName', 'Contratos')
            ->call('createFolder')
            ->assertHasNoErrors()
            ->assertSee('Contratos')
            ->call('showFolderForm')
            ->set('folderName', 'contratos')
            ->call('createFolder')
            ->assertHasErrors('folderName');

        $parent = DocumentFolder::query()->sole();
        $library->call('openFolder', $parent->id)
            ->call('showFolderForm')
            ->set('folderName', '2026')
            ->call('createFolder')
            ->assertHasNoErrors();

        $child = DocumentFolder::query()->where('parent_id', $parent->id)->sole();
        $library->call('openFolder', $child->id)
            ->call('showUploadForm')
            ->set('pendingFiles', [
                UploadedFile::fake()->createWithContent('condicoes.pdf', "%PDF-1.4\n%%EOF"),
                UploadedFile::fake()->createWithContent('leia-me.txt', 'Documentos da equipe.'),
            ])
            ->call('uploadDocuments')
            ->assertHasNoErrors()
            ->assertSee('condicoes.pdf')
            ->assertSee('leia-me.txt');

        $this->assertDatabaseCount('team_documents', 2);
        $document = TeamDocument::query()->where('name', 'condicoes.pdf')->sole();
        $this->assertSame($team->id, $document->team_id);
        $this->assertSame($child->id, $document->folder_id);
        Storage::disk('local')->assertExists($document->path);

        $this->actingAs($user)->get(route('teams.documents.download', [$team, $document]))
            ->assertDownload('condicoes.pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $library->call('openFolder', $parent->id)->assertDontSee('condicoes.pdf');
    }

    public function test_a_failed_batch_keeps_neither_the_files_nor_the_records(): void
    {
        Storage::fake('local');
        $team = Team::factory()->create();
        $file = UploadedFile::fake()->createWithContent('notas.txt', 'A primeira parte do envio.');

        try {
            app(StoreTeamDocuments::class)->handle($team->id, null, [
                new DocumentUploadData($file->getPathname(), 'notas.txt', (int) $file->getSize()),
                new DocumentUploadData($file->getPathname().'-missing', 'faltando.txt', 0),
            ]);
            $this->fail('O envio deveria falhar quando um arquivo temporário está ausente.');
        } catch (FileNotFoundException) {
            $this->assertDatabaseCount('team_documents', 0);
            $this->assertSame([], Storage::disk('local')->allFiles('team-documents'));
        }
    }

    public function test_office_packages_and_jpeg_files_are_accepted_but_mismatched_content_is_rejected(): void
    {
        Storage::fake('local');
        $team = Team::factory()->create();
        $user = User::factory()->forTeam($team)->create();

        $library = Livewire::actingAs($user)->test(DocumentLibrary::class, ['team' => $team])
            ->call('showUploadForm')
            ->set('pendingFiles', [
                $this->officeFile('minuta.docx', 'word/document.xml'),
                $this->officeFile('planilha.XLSX', 'xl/workbook.xml'),
                UploadedFile::fake()->image('foto.jpg'),
                UploadedFile::fake()->image('imagem.jpeg'),
                UploadedFile::fake()->createWithContent('precos.csv', "Item,Preço\nCaderno,5"),
            ])
            ->call('uploadDocuments')
            ->assertHasNoErrors();

        $this->assertSame(['foto.jpg', 'imagem.jpeg', 'minuta.docx', 'planilha.XLSX', 'precos.csv'], TeamDocument::query()->orderBy('name')->pluck('name')->all());

        $library->call('showUploadForm')
            ->set('pendingFiles', [
                $this->officeFile('planilha.docx', 'xl/workbook.xml'),
                UploadedFile::fake()->createWithContent('imagem.pdf', 'Um arquivo de texto.'),
            ])
            ->call('uploadDocuments')
            ->assertHasErrors(['pendingFiles.0', 'pendingFiles.1']);

        $this->assertDatabaseCount('team_documents', 5);
    }

    public function test_bulk_download_includes_the_whole_folder_and_preserves_duplicate_names(): void
    {
        $disk = Storage::fake('local');
        $team = Team::factory()->create();
        $user = User::factory()->forTeam($team)->create();
        $folder = DocumentFolder::query()->create(['team_id' => $team->id, 'name' => 'Contratos']);
        $child = DocumentFolder::query()->create(['team_id' => $team->id, 'parent_id' => $folder->id, 'name' => 'Histórico']);

        $addDocument = function (?int $folderId, string $name, string $contents) use ($disk, $team): void {
            $path = 'team-documents/'.$contents.'.txt';
            $disk->put($path, $contents);
            TeamDocument::query()->create(['team_id' => $team->id, 'folder_id' => $folderId, 'name' => $name, 'path' => $path, 'size' => strlen($contents)]);
        };

        foreach (range(1, 21) as $i) {
            $addDocument($folder->id, "Arquivo {$i}.txt", "texto-{$i}");
        }
        $addDocument($folder->id, 'Orçamento.txt', 'original');
        $addDocument($folder->id, 'Orçamento.txt', 'revisado');
        $addDocument($folder->id, '../Nota.txt', 'nota');
        $addDocument($child->id, 'Histórico.txt', 'historico');
        $addDocument(null, 'Raiz.txt', 'raiz');

        Livewire::actingAs($user)->test(DocumentLibrary::class, ['team' => $team])
            ->call('openFolder', $folder->id)
            ->assertSee('Baixar todos')
            ->assertSee(route('teams.documents.download-all', [$team, $folder]), false);

        $response = $this->actingAs($user)->get(route('teams.documents.download-all', [$team, $folder]))
            ->assertDownload('documentos.zip')
            ->assertHeader('Content-Type', 'application/zip')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertInstanceOf(BinaryFileResponse::class, $response->baseResponse);
        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::RDONLY));

        try {
            $this->assertSame(24, $zip->numFiles);
            $this->assertSame('texto-1', $zip->getFromName('Arquivo 1.txt'));
            $this->assertSame('revisado', $zip->getFromName('Orçamento.txt'));
            $this->assertSame('original', $zip->getFromName('Orçamento (2).txt'));
            $this->assertSame('nota', $zip->getFromName('_Nota.txt'));
            $this->assertFalse($zip->locateName('Histórico.txt'));
            $this->assertFalse($zip->locateName('Raiz.txt'));
        } finally {
            $zip->close();
            ob_start();
            try {
                $response->baseResponse->sendContent();
            } finally {
                ob_end_clean();
            }
        }

        $this->assertFileDoesNotExist($path);
    }

    public function test_document_upload_rejects_a_batch_above_thirty_mib_before_persisting(): void
    {
        Storage::fake('local');
        $team = Team::factory()->create();
        $user = User::factory()->forTeam($team)->create();
        $files = array_map(fn ($id) => UploadedFile::fake()->create("arquivo-{$id}.txt", 9216, 'text/plain'), range(1, 4));

        Livewire::actingAs($user)->test(DocumentLibrary::class, ['team' => $team])
            ->call('showUploadForm')->set('pendingFiles', $files)->call('uploadDocuments')
            ->assertHasErrors('pendingFiles')->assertSee('30 MiB');
        $this->assertDatabaseCount('team_documents', 0);

        $this->actingAs($user)->postJson(route('livewire.upload-file'), ['files' => $files])
            ->assertUnprocessable()->assertJsonValidationErrors('files');
    }

    public function test_excess_files_and_missing_temporary_uploads_are_validation_errors(): void
    {
        Storage::fake('local');
        $team = Team::factory()->create();
        $user = User::factory()->forTeam($team)->create();
        $library = Livewire::actingAs($user)->test(DocumentLibrary::class, ['team' => $team])->call('showUploadForm');

        $files = array_map(
            fn (int $i) => UploadedFile::fake()->createWithContent("arquivo-{$i}.txt", 'Documento de teste.'),
            range(1, DocumentLibrary::MAX_FILES + 1),
        );

        $library->set('pendingFiles', $files);
        $library->get('pendingFiles.'.DocumentLibrary::MAX_FILES)->delete();
        $library->call('uploadDocuments')->assertHasErrors(['pendingFiles' => 'max']);

        $library->set('pendingFiles', [UploadedFile::fake()->createWithContent('temporário.txt', 'Documento de teste.')]);
        $upload = $library->get('pendingFiles.0');
        $upload->delete();
        mkdir($upload->getRealPath());
        $library->call('uploadDocuments')
            ->assertHasErrors('pendingFiles.0')
            ->assertSee('Selecione os arquivos novamente.');

        $this->assertDatabaseCount('team_documents', 0);
    }

    public function test_team_boundary_applies_to_folders_uploads_and_downloads(): void
    {
        Storage::fake('local');
        $team = Team::factory()->create();
        $otherTeam = Team::factory()->create();
        $user = User::factory()->forTeam($team)->create();
        $otherFolder = DocumentFolder::query()->create(['team_id' => $otherTeam->id, 'name' => 'Pasta privada']);
        $otherDocument = TeamDocument::query()->create([
            'team_id' => $otherTeam->id,
            'folder_id' => $otherFolder->id,
            'name' => 'privado.txt',
            'path' => 'team-documents/private.txt',
            'size' => 1,
        ]);

        Livewire::actingAs($user)->test(DocumentLibrary::class, ['team' => $team])
            ->assertDontSee('Pasta privada')
            ->call('openFolder', $otherFolder->id)->assertNotFound();
        Livewire::actingAs($user)->test(DocumentLibrary::class, ['team' => $otherTeam])->assertForbidden();
        Livewire::actingAs($user)->test(DocumentLibrary::class, ['team' => $team])
            ->set('pendingFiles', [UploadedFile::fake()->createWithContent('pagina.html', '<html>Exemplo</html>')])
            ->call('uploadDocuments')->assertHasErrors('pendingFiles.0');

        $this->actingAs($user)->get(route('teams.documents.download', [$otherTeam, $otherDocument]))->assertForbidden();
        $this->get(route('teams.documents.download', [$team, $otherDocument]))->assertNotFound();
        $this->get(route('teams.documents.download-all', [$otherTeam]))->assertForbidden();
        $this->get(route('teams.documents.download-all', [$team, $otherFolder]))->assertNotFound();
        $this->get(route('teams.documents.download-all', [$team]))->assertNotFound();
        $this->assertDatabaseCount('team_documents', 1);
    }

    public function test_public_visitor_sees_the_sign_in_prompt_and_cannot_download(): void
    {
        $team = Team::factory()->create();
        $visitor = User::factory()->forTeam($team)->create();
        $document = TeamDocument::query()->create(['team_id' => $team->id, 'name' => 'equipe.txt', 'path' => 'team-documents/equipe.txt', 'size' => 1]);
        app(UpdateSystemAccess::class)->handle(new SystemAccessData(loginRequired: false, publicUserId: $visitor->id));

        $this->get(route('teams.tasks', ['team' => $team, 'view' => 'documents']))
            ->assertOk()
            ->assertSee('Entre para acessar os documentos da equipe.')
            ->assertDontSee('equipe.txt');

        $this->get(route('teams.documents.download', [$team, $document]))->assertForbidden();
        $this->get(route('teams.documents.download', [$team, $document->id + 1]))->assertForbidden();
        $this->get(route('teams.documents.download-all', [$team]))->assertForbidden();
    }

    public function test_team_with_library_contents_cannot_be_deleted(): void
    {
        $team = Team::factory()->create();
        $folder = DocumentFolder::query()->create(['team_id' => $team->id, 'name' => 'Contratos']);

        $this->expectException(TeamHasActiveDependencies::class);
        try {
            app(DeleteTeam::class)->handle($team->id);
        } finally {
            $this->assertModelExists($folder);
            $this->assertNull($team->refresh()->deleted_at);
        }
    }

    public function test_zip_download_rejects_a_folder_above_the_byte_limit(): void
    {
        $disk = Storage::fake('local');
        $team = Team::factory()->create();
        $user = User::factory()->forTeam($team)->create();
        $path = 'team-documents/arquivo.txt';
        $disk->put($path, 'conteúdo');
        TeamDocument::query()->create([
            'team_id' => $team->id,
            'name' => 'arquivo.txt',
            'path' => $path,
            'size' => (100 * 1024 * 1024) + 1,
        ]);

        $this->actingAs($user)->get(route('teams.documents.download-all', $team))
            ->assertUnprocessable()
            ->assertSee('O ZIP aceita até 100 arquivos e 100 MB por download.');
        $disk->assertExists($path);
    }

    private function officeFile(string $name, string $mainPart): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'test-office-');
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::OVERWRITE));
        $zip->addFromString('[Content_Types].xml', '<Types/>');
        $zip->addFromString('_rels/.rels', '<Relationships/>');
        $zip->addFromString($mainPart, '<document/>');
        $this->assertTrue($zip->close());

        try {
            return UploadedFile::fake()->createWithContent($name, file_get_contents($path));
        } finally {
            unlink($path);
        }
    }
}
