<?php

use App\Application\Auth\ResolveUserHomeRoute;
use App\Http\Controllers\GeneralTaskReportController;
use App\Http\Controllers\TaskAttachmentDownloadController;
use App\Http\Controllers\TeamDocumentArchiveController;
use App\Http\Controllers\TeamDocumentDownloadController;
use App\Livewire\Admin\CategoryManager;
use App\Livewire\Admin\TeamManager;
use App\Livewire\Team\TaskManager;
use App\Models\Category;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::get('/', function (ResolveUserHomeRoute $resolveUserHomeRoute) {
    /** @var User|null $user */
    $user = auth()->user();

    if ($user === null) {
        return redirect()->route('login');
    }

    $target = $resolveUserHomeRoute->handle($user);

    return redirect()->route($target->routeName, $target->parameters);
});

Route::middleware('auth')->group(function () {
    Route::view('profile', 'profile')
        ->can('manageOwnAccount', User::class)
        ->name('profile');

    Route::view('/aguardando-acesso', 'auth.pending-access')->name('access.pending');

    Route::prefix('admin')->name('admin.')->group(function (): void {
        Route::get('/equipes', TeamManager::class)
            ->can('viewAny', Team::class)
            ->name('teams');

        Route::get('/categorias', CategoryManager::class)
            ->can('viewAny', Category::class)
            ->name('categories');
    });

    Route::get('/equipes/{team}/tarefas', TaskManager::class)
        ->can('view', 'team')
        ->name('teams.tasks');

    Route::get('/equipes/{team}/relatorios/geral', GeneralTaskReportController::class)
        ->can('view', 'team')
        ->name('teams.reports.general');

    Route::get('/equipes/{team}/tarefas/{task}/anexos/{attachment}', TaskAttachmentDownloadController::class)
        ->can('view', 'team')
        ->name('teams.tasks.attachments.download');

    Route::get('/equipes/{team}/documentos/{document}/baixar', TeamDocumentDownloadController::class)
        ->whereNumber('document')
        ->name('teams.documents.download');

    Route::get('/equipes/{team}/documentos/baixar-todos/{folder?}', TeamDocumentArchiveController::class)
        ->whereNumber('folder')
        ->name('teams.documents.download-all');

    // Keep existing bookmarks usable during the transition to Tasks.
    Route::get('/admin/secretarias', fn () => redirect()->route('admin.teams'))
        ->can('viewAny', Team::class);

    Route::get('/secretarias/{team}/ods', fn (Team $team) => redirect()->route('teams.tasks', $team))
        ->can('view', 'team');
});

require __DIR__.'/auth.php';
