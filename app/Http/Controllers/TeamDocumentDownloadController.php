<?php

namespace App\Http\Controllers;

use App\Application\Documents\Queries\GetTeamDocument;
use App\Models\Team;
use App\Models\TeamDocument;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TeamDocumentDownloadController extends Controller
{
    public function __invoke(Team $team, int $document, GetTeamDocument $getTeamDocument): StreamedResponse
    {
        Gate::authorize('access', [TeamDocument::class, $team]);

        $record = $getTeamDocument->handle($team->id, $document);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($record->path), 404);

        return $disk->download($record->path, $record->name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
