<?php

namespace App\Livewire;

use App\Application\Announcements\Data\AnnouncementData;
use App\Application\Announcements\DeleteAnnouncement;
use App\Application\Announcements\Queries\GetAnnouncement;
use App\Application\Announcements\Queries\ListAnnouncements;
use App\Application\Announcements\SaveAnnouncement;
use App\Application\Tasks\Queries\ListOverdueTasks;
use App\Domain\Announcements\Exceptions\AnnouncementEditConflict;
use App\Models\Announcement;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

class AnnouncementBoard extends Component
{
    use AuthorizesRequests, WithPagination;

    #[Locked]
    public ?int $editingId = null;

    /** @var array{title:string,body:string}|null */
    #[Locked]
    public ?array $original = null;

    #[Locked]
    public bool $composing = false;

    #[Locked]
    public string $feedback = '';

    public string $title = '';

    public string $body = '';

    public function placeholder(): string
    {
        return '<p class="loading-status mx-auto max-w-6xl text-sm text-muted-foreground" role="status">Carregando avisos…</p>';
    }

    public function create(): void
    {
        $this->authorize('manage', Announcement::class);
        $this->resetEditor();
        $this->feedback = '';
        $this->composing = true;
    }

    public function edit(int $id, GetAnnouncement $getAnnouncement): void
    {
        $this->authorize('manage', Announcement::class);

        try {
            $announcement = $getAnnouncement->handle($id);
        } catch (ModelNotFoundException) {
            $this->addError('announcement', 'Este aviso já foi excluído.');

            return;
        }

        $this->resetValidation();
        $this->feedback = '';
        $this->editingId = $announcement->id;
        $this->title = $announcement->title;
        $this->body = $announcement->body;
        $this->original = ['title' => $this->title, 'body' => $this->body];
        $this->composing = true;
    }

    public function cancel(): void
    {
        $this->authorize('manage', Announcement::class);
        $this->resetEditor();
    }

    public function save(SaveAnnouncement $saveAnnouncement): void
    {
        $this->authorize('manage', Announcement::class);
        $this->title = trim($this->title);
        $this->body = trim($this->body);
        $this->validate(
            ['title' => 'required|string|max:160', 'body' => 'required|string|max:5000'],
            [
                'title.required' => 'Informe o título do aviso.',
                'title.max' => 'O título deve ter até 160 caracteres.',
                'body.required' => 'Escreva a mensagem do aviso.',
                'body.max' => 'A mensagem deve ter até 5.000 caracteres.',
            ],
        );

        try {
            $saved = $saveAnnouncement->handle(
                $this->editingId,
                new AnnouncementData($this->title, $this->body),
                $this->original === null ? null : new AnnouncementData(...$this->original),
            );
        } catch (AnnouncementEditConflict $e) {
            $this->addError('announcement', $e->getMessage());

            return;
        }

        if (! $saved) {
            $this->addError('announcement', 'Este aviso já foi excluído.');

            return;
        }

        if ($this->editingId === null) {
            $this->resetPage('announcementsPage');
            $this->feedback = 'Aviso publicado.';
            $this->dispatch('notification-count-changed');
        } else {
            $this->feedback = 'Aviso atualizado.';
        }

        $this->resetEditor();
    }

    public function delete(int $id, DeleteAnnouncement $deleteAnnouncement): void
    {
        $this->authorize('manage', Announcement::class);

        if (! $deleteAnnouncement->handle($id)) {
            $this->addError('announcement', 'Este aviso já foi excluído.');

            return;
        }

        if ($this->editingId === $id) {
            $this->resetEditor();
        }

        $this->resetPage('announcementsPage');
        $this->feedback = 'Aviso excluído.';
        $this->dispatch('notification-count-changed');
    }

    #[On('task-saved')]
    #[On('task-status-updated')]
    #[On('task-inline-updated')]
    #[On('task-deleted')]
    public function refreshOverdueTasks(): void
    {
        // Rendering refreshes the current page of overdue tasks.
    }

    public function render(ListAnnouncements $listAnnouncements, ListOverdueTasks $listOverdueTasks): View
    {
        $this->authorize('viewAny', Announcement::class);

        /** @var User $user */
        $user = auth()->user();

        $primaryTeamOnly = (bool) session()->get('public_access_authenticated');
        $overdueTasks = $listOverdueTasks->handle($user, primaryTeamOnly: $primaryTeamOnly);
        if ($overdueTasks->currentPage() > $overdueTasks->lastPage()) {
            $this->setPage($overdueTasks->lastPage(), 'overduePage');
            $overdueTasks = $listOverdueTasks->handle($user, primaryTeamOnly: $primaryTeamOnly);
        }

        return view('livewire.announcement-board', [
            'announcements' => $listAnnouncements->handle(10, 'announcementsPage'),
            'overdueTasks' => $overdueTasks,
        ]);
    }

    private function resetEditor(): void
    {
        $this->reset('editingId', 'original', 'composing', 'title', 'body');
        $this->resetValidation();
    }
}
