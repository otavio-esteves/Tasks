<div x-data class="min-h-0 bg-background text-foreground">
    <main class="mx-auto w-full max-w-7xl px-3 py-4 sm:px-6 sm:py-6 lg:px-8">
        <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="mb-1 text-xs font-medium uppercase tracking-wider text-muted-foreground">Configurações</p>
                <h1 class="text-2xl font-semibold tracking-tight">Equipes</h1>
                <p class="mt-1 text-sm text-muted-foreground">Gerencie as equipes e acompanhe suas categorias vinculadas.</p>
            </div>

            <button type="button" wire:click="create"
                class="inline-flex min-h-9 w-full items-center justify-center gap-2 rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground shadow-sm transition-colors hover:bg-primary/90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background sm:w-auto">
                <i class="ph ph-plus text-base" aria-hidden="true"></i>
                Nova equipe
            </button>
        </div>

        @if (session()->has('message'))
            <div class="mb-4 flex items-center gap-2 rounded-md border border-emerald-500/30 bg-emerald-500/10 px-3 py-2.5 text-sm text-emerald-700 dark:text-emerald-300" role="status">
                <i class="ph ph-check-circle text-base" aria-hidden="true"></i>
                <span>{{ session('message') }}</span>
            </div>
        @endif

        <section class="overflow-hidden rounded-shadcn border border-border bg-card text-card-foreground shadow-sm">
            <div class="flex flex-col gap-3 border-b border-border p-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="relative w-full sm:max-w-sm">
                    <i class="ph ph-magnifying-glass pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm text-muted-foreground" aria-hidden="true"></i>
                    <label for="team-search" class="sr-only">Buscar equipes</label>
                    <input id="team-search" wire:model.live.debounce.300ms="search" type="search" placeholder="Buscar equipes..."
                        class="h-9 w-full rounded-md border border-input bg-muted/50 py-2 pl-9 pr-3 text-sm shadow-sm outline-none placeholder:text-muted-foreground">
                </div>

                <span class="text-xs text-muted-foreground">{{ $teams->total() }} {{ $teams->total() === 1 ? 'equipe cadastrada' : 'equipes cadastradas' }}</span>
            </div>

            <div class="hidden overflow-x-auto md:block">
                <table class="w-full min-w-[38rem] text-left text-sm">
                    <thead class="border-b border-border bg-muted/50 text-xs text-muted-foreground">
                        <tr>
                            <th scope="col" class="h-10 px-4 font-medium">Equipe</th>
                            <th scope="col" class="h-10 px-4 font-medium">Categorias</th>
                            <th scope="col" class="h-10 px-4 text-right font-medium">Ações</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @forelse($teams as $team)
                            <tr wire:key="team-{{ $team->id }}" class="transition-colors hover:bg-muted/40">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-2 font-medium text-foreground">
                                        <span class="flex h-7 w-7 items-center justify-center rounded-md border border-border bg-muted text-muted-foreground">
                                            <i class="ph-duotone ph-{{ $team->icon }}" aria-hidden="true"></i>
                                        </span>
                                        {{ $team->name }}
                                    </div>
                                    <div class="mt-0.5 max-w-2xl text-xs text-muted-foreground">{{ $team->description ?: 'Sem descrição informada.' }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex min-w-7 items-center justify-center rounded-md border border-border bg-secondary px-2 py-0.5 text-xs font-medium text-secondary-foreground">
                                        {{ $team->categories_count }}
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex items-center justify-end gap-1">
                                        <button type="button" wire:click="edit({{ $team->id }})"
                                            class="inline-flex h-8 items-center gap-1.5 rounded-md px-2.5 text-xs font-medium text-muted-foreground transition-colors hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                            aria-label="Editar equipe {{ $team->name }}">
                                            <i class="ph ph-pencil-simple" aria-hidden="true"></i>
                                            Editar
                                        </button>
                                        <button type="button" aria-haspopup="dialog"
                                            x-on:click="$dispatch('confirm-action', {
                                                title: 'Excluir equipe?',
                                                message: @js('A equipe “'.$team->name.'” será movida para a lixeira.'),
                                                label: 'Excluir equipe',
                                                action: () => $wire.delete({{ $team->id }})
                                            })"
                                            wire:loading.attr="disabled" wire:target="delete({{ $team->id }})"
                                            class="inline-flex h-8 items-center gap-1.5 rounded-md px-2.5 text-xs font-medium text-destructive transition-colors hover:bg-destructive/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50"
                                            aria-label="Excluir equipe {{ $team->name }}">
                                            <i class="ph ph-trash" aria-hidden="true"></i>
                                            Excluir
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="px-6 py-12 text-center">
                                    <div class="mx-auto flex h-10 w-10 items-center justify-center rounded-md border border-border bg-muted text-muted-foreground">
                                        <i class="ph ph-users-three text-xl" aria-hidden="true"></i>
                                    </div>
                                    <p class="mt-3 text-sm font-medium">Nenhuma equipe encontrada</p>
                                    <p class="mt-1 text-xs text-muted-foreground">Ajuste a busca ou cadastre uma nova equipe.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="divide-y divide-border md:hidden">
                @forelse($teams as $team)
                    <article wire:key="team-card-{{ $team->id }}" class="space-y-3 px-4 py-3">
                        <div class="flex min-w-0 items-start gap-2"><span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md border border-border bg-muted text-muted-foreground"><i class="ph-duotone ph-{{ $team->icon }}" aria-hidden="true"></i></span><div class="min-w-0"><h2 class="truncate text-sm font-medium">{{ $team->name }}</h2><p class="mt-0.5 line-clamp-2 text-xs text-muted-foreground">{{ $team->description ?: 'Sem descrição informada.' }}</p></div></div>
                        <div class="flex items-center justify-between"><span class="text-xs text-muted-foreground">Categorias</span><span class="inline-flex min-w-7 items-center justify-center rounded-md border border-border bg-secondary px-2 py-0.5 text-xs font-medium text-secondary-foreground">{{ $team->categories_count }}</span></div>
                        <div class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,7rem),1fr))] gap-2">
                            <button type="button" wire:click="edit({{ $team->id }})" class="inline-flex h-9 items-center justify-center gap-1.5 rounded-md border border-input bg-background text-xs font-medium text-foreground shadow-sm"><i class="ph ph-pencil-simple" aria-hidden="true"></i>Editar</button>
                            <button type="button" aria-haspopup="dialog" aria-label="Excluir equipe {{ $team->name }}"
                                x-on:click="$dispatch('confirm-action', {
                                    title: 'Excluir equipe?',
                                    message: @js('A equipe “'.$team->name.'” será movida para a lixeira.'),
                                    label: 'Excluir equipe',
                                    action: () => $wire.delete({{ $team->id }})
                                })"
                                wire:loading.attr="disabled" wire:target="delete({{ $team->id }})"
                                class="inline-flex h-9 items-center justify-center gap-1.5 rounded-md border border-destructive/30 text-xs font-medium text-destructive focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50">
                                <i class="ph ph-trash" aria-hidden="true"></i>
                                Excluir
                            </button>
                        </div>
                    </article>
                @empty
                    <p class="px-4 py-10 text-center text-sm text-muted-foreground">Nenhuma equipe encontrada.</p>
                @endforelse
            </div>

            @if($teams->hasPages())
                <div class="border-t border-border px-4 py-3">
                    {{ $teams->links('vendor.pagination.tasks') }}
                </div>
            @endif
        </section>
    </main>

    @if($isModalOpen)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-2 backdrop-blur-sm sm:p-4" role="dialog" aria-modal="true" aria-labelledby="team-modal-title">
            <div class="max-h-[calc(100dvh-1rem)] w-full max-w-lg overflow-y-auto rounded-shadcn border border-border bg-background text-foreground shadow-lg custom-scrollbar">
                <div class="flex items-center justify-between gap-3 border-b border-border px-4 py-3 sm:px-5 sm:py-4">
                    <div class="min-w-0">
                        <h2 id="team-modal-title" class="text-base font-semibold tracking-tight">{{ $form->selected_id ? 'Editar equipe' : 'Nova equipe' }}</h2>
                        <p class="mt-0.5 truncate text-xs text-muted-foreground">{{ $form->selected_id ? 'Atualize os dados da equipe selecionada.' : 'Cadastre uma equipe para organizar categorias e tarefas.' }}</p>
                    </div>
                    <button type="button" wire:click="closeModal" aria-label="Fechar formulário"
                        class="inline-flex h-8 w-8 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                        <i class="ph ph-x text-lg" aria-hidden="true"></i>
                    </button>
                </div>

                <form wire:submit="store">
                    <div class="space-y-4 p-4 sm:px-5 sm:py-5">
                        @error('form.conflict') <p role="alert" class="text-sm text-destructive">{{ $message }}</p> @enderror
                        @php
                            $teamIcons = ['buildings', 'users-three', 'wrench', 'leaf', 'heartbeat', 'graduation-cap', 'shield-check', 'truck', 'lightbulb', 'briefcase'];
                        @endphp
                        <fieldset class="space-y-1.5">
                            <legend class="text-xs font-medium text-foreground">Ícone da equipe</legend>
                            <div class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,2.5rem),1fr))] gap-2 sm:grid-cols-5">
                                @foreach ($teamIcons as $icon)
                                    <label class="cursor-pointer">
                                        <input type="radio" wire:model="form.icon" value="{{ $icon }}" class="peer sr-only">
                                        <span class="flex h-9 items-center justify-center rounded-md border border-input bg-muted/50 text-muted-foreground transition-colors hover:bg-accent peer-checked:border-ring peer-checked:bg-primary peer-checked:text-primary-foreground peer-focus-visible:bg-foreground/20 peer-focus-visible:text-foreground peer-checked:peer-focus-visible:bg-primary peer-checked:peer-focus-visible:text-primary-foreground peer-focus-visible:scale-95">
                                            <i class="ph-duotone ph-{{ $icon }} text-lg" aria-hidden="true"></i>
                                        </span>
                                        <span class="sr-only">Selecionar ícone {{ $icon }}</span>
                                    </label>
                                @endforeach
                            </div>
                            @error('form.icon') <p class="text-xs text-destructive">{{ $message }}</p> @enderror
                        </fieldset>

                        <div class="space-y-1.5">
                            <label for="team-name" class="text-xs font-medium text-foreground">Nome da equipe</label>
                            <input id="team-name" type="text" wire:model="form.name" autocomplete="off"
                                class="h-9 w-full rounded-md border border-input bg-muted/50 px-3 text-sm shadow-sm outline-none placeholder:text-muted-foreground">
                            @error('form.name') <p class="text-xs text-destructive">{{ $message }}</p> @enderror
                        </div>

                        <div class="space-y-1.5">
                            <label for="team-description" class="text-xs font-medium text-foreground">Descrição <span class="font-normal text-muted-foreground">(opcional)</span></label>
                            <textarea id="team-description" wire:model="form.description" rows="4"
                                class="w-full resize-none rounded-md border border-input bg-muted/50 px-3 py-2 text-sm shadow-sm outline-none placeholder:text-muted-foreground"></textarea>
                            @error('form.description') <p class="text-xs text-destructive">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="flex flex-wrap justify-end gap-2 border-t border-border bg-muted/30 px-4 py-3 sm:px-5">
                        <button type="button" wire:click="closeModal"
                            class="inline-flex min-h-9 grow items-center justify-center rounded-md border border-input bg-background px-4 text-sm sm:grow-0 font-medium shadow-sm transition-colors hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                            Cancelar
                        </button>
                        <button type="submit"
                            class="inline-flex min-h-9 grow items-center justify-center gap-2 rounded-md bg-primary px-4 text-sm sm:grow-0 font-medium text-primary-foreground shadow-sm transition-colors hover:bg-primary/90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                            <i class="ph ph-floppy-disk text-base" aria-hidden="true"></i>
                            Salvar
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
