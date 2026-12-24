<?php

namespace App\Http\Controllers;

use App\Application\Documents\Queries\ListDocumentsForDownload;
use App\Domain\Documents\Exceptions\DocumentArchiveTooLarge;
use App\Infrastructure\Filesystem\DocumentZipArchive;
use App\Models\Team;
use App\Models\TeamDocument;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\Exception\FileNotFoundException;

class TeamDocumentArchiveController extends Controller
{
    public function __invoke(
        Team $team,
        ListDocumentsForDownload $listDocuments,
        DocumentZipArchive $archives,
        ?int $folder = null,
    ): BinaryFileResponse {
        Gate::authorize('access', [TeamDocument::class, $team]);

        try {
            $path = $archives->create($listDocuments->handle($team->id, $folder));
        } catch (DocumentArchiveTooLarge $exception) {
            abort(422, $exception->getMessage());
        } catch (FileNotFoundException) {
            abort(404, 'Um dos arquivos da pasta não está disponível.');
        }

        abort_if($path === null, 404, 'Nenhum arquivo disponível para baixar.');

        return response()->download($path, 'documentos.zip', [
            'Content-Type' => 'application/zip',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend();
    }
}
