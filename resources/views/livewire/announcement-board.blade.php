<div class="mx-auto w-full max-w-6xl"
    x-data="{ opener: null }"
    x-init="$watch('$wire.composing', open => { if (!open) $nextTick(() => opener?.focus()) })"
    x-on:task-status-updated.window="$wire.$refresh()"
    x-on:task-saved.window="$wire.$refresh()"
    x-on:task-deleted.window="$wire.$refresh()">
    @if ($feedback)
        <p role="status" class="mb-4 rounded-md border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-sm text-emerald-700 dark:text-emerald-300">{{ $feedback }}</p>
    @endif

    @if (! $composing)
        @error('announcement')
            <p role="alert" class="mb-4 rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
        @enderror
    @endif

    @can('manage', \App\Models\Announcement::class)
        @if ($composing)
            <dialog wire:key="announcement-editor-{{ $editingId ?? 'new' }}" wire:ignore.self x-data
                x-init="$el.showModal()" x-on:cancel.prevent="$refs.close.click()" x-on:keydown.escape.stop
                aria-labelledby="announcement-form-title" aria-describedby="announcement-form-description"
                class="fixed inset-0 m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-lg overflow-y-auto rounded-shadcn border border-border bg-background p-0 text-foreground shadow-md backdrop:bg-black/70 backdrop:backdrop-blur-sm">
                <div class="flex items-center gap-3 border-b border-border px-4 py-3 sm:px-5 sm:py-4">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-md border border-border bg-muted text-muted-foreground" aria-hidden="true">
                        <i class="ph ph-megaphone text-lg"></i>
                    </span>
                    <div class="min-w-0 flex-1">
                        <h2 id="announcement-form-title" class="text-base font-semibold tracking-tight">{{ $editingId === null ? 'Novo aviso' : 'Editar aviso' }}</h2>
                        <p id="announcement-form-description" class="mt-0.5 text-xs text-muted-foreground">Visível para todas as equipes.</p>
                    </div>
                    <button type="button" wire:click="cancel" x-ref="close" wire:loading.attr="disabled" wire:target="save, cancel" aria-label="Fechar formulário"
                        class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50">
                        <i class="ph ph-x text-lg" aria-hidden="true"></i>
                    </button>
                </div>

                <form wire:submit="save">
                    <div class="space-y-4 p-4 sm:p-5">
                        @error('announcement')
                            <p role="alert" class="text-sm text-destructive">{{ $message }}</p>
                        @enderror
                        <div class="space-y-1.5">
                            <x-input-label for="announcement-title" value="Título" />
                            <x-text-input id="announcement-title" wire:model="title" type="text" maxlength="160" required autofocus class="w-full"
                                :aria-invalid="$errors->has('title') ? 'true' : 'false'"
                                :aria-describedby="$errors->has('title') ? 'announcement-title-error' : null" />
                            <x-input-error id="announcement-title-error" :messages="$errors->get('title')" role="alert" />
                        </div>
                        <div class="space-y-1.5">
                            <x-input-label for="announcement-body" value="Mensagem" />
                            <textarea id="announcement-body" wire:model="body" rows="5" maxlength="5000" required
                                class="block w-full resize-y rounded-md border border-input bg-muted/50 px-3 py-2 text-sm shadow-sm outline-none"
                                @error('body') aria-invalid="true" aria-describedby="announcement-body-error" @enderror></textarea>
                            <x-input-error id="announcement-body-error" :messages="$errors->get('body')" role="alert" />
                        </div>
                    </div>

                    <div class="grid grid-cols-[1fr_1.4fr] gap-2 border-t border-border bg-muted/30 px-4 py-3 sm:flex sm:justify-end sm:px-5">
                        <button type="button" wire:click="cancel" wire:loading.attr="disabled" wire:target="save, cancel"
                            class="inline-flex h-9 items-center justify-center rounded-md border border-input bg-background px-4 text-sm font-medium shadow-sm transition-colors hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50">
                            Cancelar
                        </button>
                        <x-primary-button wire:loading.attr="disabled" wire:target="save, cancel" class="gap-2">
                            <i class="ph {{ $editingId === null ? 'ph-paper-plane-tilt' : 'ph-floppy-disk' }} hidden text-base sm:inline-block" aria-hidden="true"></i>
                            {{ $editingId === null ? 'Publicar aviso' : 'Salvar alterações' }}
                        </x-primary-button>
                    </div>
                </form>
            </dialog>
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
                <div class="mt-3">{{ $overdueTasks->links('vendor.pagination.tasks') }}</div>
            @endif
        </section>

        <section aria-labelledby="published-announcements-title" class="min-w-0">
            <div class="mb-2 flex min-h-9 flex-wrap items-center justify-between gap-2">
                <h2 id="published-announcements-title" class="font-semibold tracking-tight">Avisos publicados</h2>
                @can('manage', \App\Models\Announcement::class)
                    <button type="button" wire:click="create" x-on:click="opener = $el" aria-haspopup="dialog" wire:loading.attr="disabled" wire:target="create, edit, save" @disabled($composing)
                        class="inline-flex h-9 items-center justify-center gap-1.5 rounded-md bg-primary px-3 text-xs font-medium text-primary-foreground shadow-sm transition-colors hover:bg-primary/90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50">
                        <i class="ph ph-plus text-sm" aria-hidden="true"></i>
                        Novo aviso
                    </button>
                @endcan
            </div>

            <div class="space-y-3">
                @forelse ($announcements as $announcement)
                    <article wire:key="announcement-{{ $announcement->id }}" class="card-enter min-w-0 rounded-shadcn border border-border bg-card p-3 text-card-foreground shadow-sm sm:p-4">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <h3 class="break-words text-sm font-semibold">{{ $announcement->title }}</h3>
                                <time datetime="{{ $announcement->created_at->toDateString() }}" class="mt-1 block text-xs text-muted-foreground">{{ $announcement->created_at->format('d/m/Y') }}</time>
                            </div>
                            @can('manage', \App\Models\Announcement::class)
                                <div class="flex shrink-0 gap-1">
                                    <button type="button" wire:click="edit({{ $announcement->id }})" x-on:click="opener = $el" wire:loading.attr="disabled" wire:target="edit, save, delete" @disabled($composing)
                                        aria-haspopup="dialog" aria-label="Editar aviso {{ $announcement->title }}" title="Editar aviso"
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
                <div class="mt-3">{{ $announcements->links('vendor.pagination.tasks') }}</div>
            @endif
        </section>
    </div>
</div>
