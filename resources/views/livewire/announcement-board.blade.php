<div class="mx-auto w-full max-w-6xl"
    x-on:task-status-updated.window="$wire.$refresh()"
    x-on:task-saved.window="$wire.$refresh()"
    x-on:task-deleted.window="$wire.$refresh()">
    @if ($feedback)
        <p role="status" class="mb-4 rounded-md border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-sm text-emerald-700 dark:text-emerald-300">{{ $feedback }}</p>
    @endif

    @error('announcement')
        <p role="alert" class="mb-4 rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
    @enderror

    @can('manage', \App\Models\Announcement::class)
        @if ($composing)
            <form wire:submit="save" aria-labelledby="announcement-form-title" class="mb-5 space-y-4 rounded-shadcn border border-border bg-card p-4 text-card-foreground shadow-sm sm:p-5">
                <h2 id="announcement-form-title" class="font-semibold tracking-tight">{{ $editingId === null ? 'Novo aviso' : 'Editar aviso' }}</h2>
                <div>
                    <label for="announcement-title" class="mb-1.5 block text-sm font-medium">Título</label>
                    <input id="announcement-title" wire:model="title" type="text" maxlength="160" required x-init="$el.focus()"
                        class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm outline-none focus:ring-2 focus:ring-ring" @error('title') aria-invalid="true" aria-describedby="announcement-title-error" @enderror>
                    @error('title') <p id="announcement-title-error" class="mt-1 text-xs text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="announcement-body" class="mb-1.5 block text-sm font-medium">Mensagem</label>
                    <textarea id="announcement-body" wire:model="body" rows="5" maxlength="5000" required
                        class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm outline-none focus:ring-2 focus:ring-ring" @error('body') aria-invalid="true" aria-describedby="announcement-body-error" @enderror></textarea>
                    @error('body') <p id="announcement-body-error" class="mt-1 text-xs text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                </div>
                <div class="flex flex-wrap justify-end gap-2">
                    <button type="button" wire:click="cancel" wire:loading.attr="disabled" wire:target="save"
                        class="inline-flex min-h-9 items-center justify-center rounded-md border border-input bg-background px-3 text-sm font-medium transition-colors hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50">Cancelar</button>
                    <button type="submit" wire:loading.attr="disabled" wire:target="save"
                        class="inline-flex min-h-9 items-center justify-center rounded-md bg-primary px-3 text-sm font-medium text-primary-foreground shadow-sm transition-colors hover:bg-primary/90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50">
                        {{ $editingId === null ? 'Publicar aviso' : 'Salvar alterações' }}
                    </button>
                </div>
            </form>
        @endif
    @endcan

    <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        <section aria-labelledby="overdue-announcements-title" @unless($composing) wire:poll.60s.visible @endunless class="min-w-0">
            <div class="mb-2 flex min-h-9 flex-wrap items-center justify-between gap-2">
                <h2 id="overdue-announcements-title" class="font-semibold tracking-tight">Tarefas em atraso</h2>
                <span class="text-xs text-muted-foreground">{{ $overdueTasks->total() }} {{ $overdueTasks->total() === 1 ? 'tarefa' : 'tarefas' }}</span>
            </div>
            <ul class="overflow-hidden rounded-shadcn border border-border bg-card text-card-foreground shadow-sm">
                @forelse ($overdueTasks as $task)
                    <li wire:key="overdue-task-{{ $task->id }}" class="border-b border-border last:border-b-0">
                        <a href="{{ route('teams.tasks', ['team' => $task->team_id, 'view' => 'announcements', 'task' => $task->id]) }}"
                            class="group flex items-start gap-3 px-3 py-3 transition-colors hover:bg-accent/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring sm:px-4">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md border border-amber-500/35 bg-amber-500/10 text-amber-800 dark:text-amber-300" aria-hidden="true">
                                <i class="ph ph-clock-countdown text-lg"></i>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block break-words text-sm font-medium group-hover:underline">{{ $task->title }}</span>
                                <span class="mt-1 block break-words text-xs text-muted-foreground">{{ $task->code }} · {{ $task->team?->name }}</span>
                                <span class="mt-1.5 block text-xs font-medium text-amber-800 dark:text-amber-300">
                                    Prazo vencido em <time datetime="{{ $task->due_date?->toDateString() }}">{{ $task->due_date?->format('d/m/Y') }}</time>
                                </span>
                            </span>
                            <i class="ph ph-caret-right mt-2 shrink-0 text-sm text-muted-foreground" aria-hidden="true"></i>
                        </a>
                    </li>
                @empty
                    <li class="px-4 py-7 text-center text-sm text-muted-foreground">Nenhuma tarefa em atraso.</li>
                @endforelse
            </ul>
            @if ($overdueTasks->hasPages())
                <div class="mt-3">{{ $overdueTasks->links() }}</div>
            @endif
        </section>

        <section aria-labelledby="published-announcements-title" class="min-w-0">
            <div class="mb-2 flex min-h-9 flex-wrap items-center justify-between gap-2">
                <h2 id="published-announcements-title" class="font-semibold tracking-tight">Avisos publicados</h2>
                @can('manage', \App\Models\Announcement::class)
                    <button type="button" wire:click="create" wire:loading.attr="disabled" wire:target="create, edit, save" @disabled($composing)
                        class="inline-flex h-9 items-center justify-center gap-1.5 rounded-md bg-primary px-3 text-xs font-medium text-primary-foreground shadow-sm transition-colors hover:bg-primary/90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50">
                        <i class="ph ph-plus text-sm" aria-hidden="true"></i>
                        Novo aviso
                    </button>
                @endcan
            </div>

            <div class="space-y-3">
                @forelse ($announcements as $announcement)
                    <article wire:key="announcement-{{ $announcement->id }}" class="min-w-0 rounded-shadcn border border-border bg-card p-3 text-card-foreground shadow-sm sm:p-4">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <h3 class="break-words text-sm font-semibold">{{ $announcement->title }}</h3>
                                <time datetime="{{ $announcement->created_at->toDateString() }}" class="mt-1 block text-xs text-muted-foreground">{{ $announcement->created_at->format('d/m/Y') }}</time>
                            </div>
                            @can('manage', \App\Models\Announcement::class)
                                <div class="flex shrink-0 gap-1">
                                    <button type="button" wire:click="edit({{ $announcement->id }})" wire:loading.attr="disabled" wire:target="edit, save, delete" @disabled($composing)
                                        aria-label="Editar aviso {{ $announcement->title }}" title="Editar aviso"
                                        class="flex h-9 w-9 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50">
                                        <i class="ph ph-pencil-simple text-base" aria-hidden="true"></i>
                                    </button>
                                    <button type="button" aria-haspopup="dialog" aria-label="Excluir aviso {{ $announcement->title }}" title="Excluir aviso"
                                        x-on:click="$dispatch('confirm-action', {
                                            title: 'Excluir aviso?',
                                            message: @js('O aviso “'.$announcement->title.'” será removido do mural.'),
                                            label: 'Excluir aviso',
                                            action: () => $wire.delete({{ $announcement->id }})
                                        })" wire:loading.attr="disabled" wire:target="edit, save, delete" @disabled($composing)
                                        class="flex h-9 w-9 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-destructive/10 hover:text-destructive focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50">
                                        <i class="ph ph-trash text-base" aria-hidden="true"></i>
                                    </button>
                                </div>
                            @endcan
                        </div>
                        <p class="mt-3 whitespace-pre-wrap break-words text-sm leading-relaxed">{{ $announcement->body }}</p>
                    </article>
                @empty
                    <p class="rounded-shadcn border border-border bg-card px-4 py-7 text-center text-sm text-muted-foreground shadow-sm">Nenhum aviso publicado.</p>
                @endforelse
            </div>
            @if ($announcements->hasPages())
                <div class="mt-3">{{ $announcements->links() }}</div>
            @endif
        </section>
    </div>
</div>
