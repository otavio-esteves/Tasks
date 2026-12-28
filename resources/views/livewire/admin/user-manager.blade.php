<div class="p-3 sm:p-5">
    @if (session()->has('user-message'))
        <div class="mb-4 rounded-md border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-sm text-emerald-700 dark:text-emerald-300" role="status">{{ session('user-message') }}</div>
    @endif
    @if (session()->has('user-error'))
        <div class="mb-4 rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2 text-sm text-destructive" role="alert">{{ session('user-error') }}</div>
    @endif

    <section class="overflow-hidden rounded-shadcn border border-border bg-card shadow-sm">
        <div class="flex flex-col items-stretch gap-3 border-b border-border px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:gap-4">
            <div><h3 class="text-sm font-semibold">Usuários e equipes</h3><p class="mt-1 text-xs text-muted-foreground">Gerencie as equipes e o cargo de cada usuário. Pelo menos um administrador deve permanecer ativo.</p></div>
            <button type="button" wire:click="openCreate" class="inline-flex min-h-9 shrink-0 items-center justify-center gap-2 rounded-md bg-primary px-3 text-sm font-medium text-primary-foreground shadow-sm hover:bg-primary/90"><i class="ph ph-plus" aria-hidden="true"></i>Novo usuário</button>
        </div>
        <div class="border-b border-border px-4 py-3">
            <label class="sr-only" for="user-search">Buscar por nome ou e-mail</label>
            <input id="user-search" type="search" wire:model.live.debounce.300ms="search" placeholder="Buscar por nome ou e-mail"
                class="h-9 w-full rounded-md border border-input bg-muted/50 px-3 text-sm sm:max-w-sm">
        </div>
        <div class="divide-y divide-border">
            @forelse ($users as $user)
                <div wire:key="system-user-{{ $user->id }}" class="flex flex-col gap-3 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-medium">{{ $user->name }}</p>
                        <p class="truncate text-xs text-muted-foreground">{{ $user->email }} · {{ collect([$user->team?->name])->filter()->merge($user->additionalTeams->pluck('name'))->join(', ') ?: 'Sem equipe' }}</p>
                    </div>
                    <div class="flex w-full flex-col gap-2 sm:w-auto sm:max-w-full sm:flex-row sm:flex-wrap sm:items-center">
                        <button type="button" wire:click="openTeamEdit({{ $user->id }})"
                            class="inline-flex min-h-8 items-center justify-center gap-1.5 rounded-md border border-input bg-background px-3 text-xs font-medium text-foreground shadow-sm transition-colors hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                            <i class="ph ph-users-three text-sm" aria-hidden="true"></i>Gerenciar equipes
                        </button>
                        <div class="flex min-h-8 w-full flex-wrap items-center rounded-md border border-input bg-muted p-0.5 sm:w-auto" role="group" aria-label="Cargo de {{ $user->name }}">
                            <button type="button" wire:click="setRole({{ $user->id }}, 'common')" class="min-h-6 min-w-0 flex-1 basis-auto rounded-sm px-1 text-xs font-medium [overflow-wrap:anywhere] sm:flex-none sm:px-2 {{ ! $user->is_admin ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground' }}">Comum</button>
                            <button type="button" wire:click="setRole({{ $user->id }}, 'admin')" class="min-h-6 min-w-0 flex-1 basis-auto rounded-sm px-1 text-xs font-medium [overflow-wrap:anywhere] sm:flex-none sm:px-2 {{ $user->is_admin ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground' }}">Administrador</button>
                        </div>
                    </div>
                </div>
            @empty
                <p class="px-4 py-5 text-center text-sm text-muted-foreground">Nenhum usuário encontrado.</p>
            @endforelse
        </div>
        @if ($users->hasPages())
            <div class="border-t border-border px-4 py-3">{{ $users->links('vendor.pagination.tasks') }}</div>
        @endif
    </section>

    @if ($isTeamEditOpen)
        <div class="fixed inset-0 z-[80] flex items-center justify-center bg-black/75 p-2 sm:p-4" role="dialog" aria-modal="true" aria-labelledby="edit-user-team-title">
            <div class="max-h-[calc(100dvh-1rem)] w-full max-w-md overflow-y-auto rounded-shadcn border border-border bg-background shadow-lg custom-scrollbar sm:max-h-[calc(100dvh-2rem)]">
                <div class="flex items-center justify-between gap-3 border-b border-border px-4 py-3 sm:px-5">
                    <div class="min-w-0">
                        <h3 id="edit-user-team-title" class="text-base font-semibold">Equipes do usuário</h3>
                        <p class="mt-0.5 truncate text-xs text-muted-foreground">{{ $editingUserName }}</p>
                    </div>
                    <button type="button" wire:click="closeTeamEdit" class="flex h-8 w-8 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" aria-label="Fechar"><i class="ph ph-x text-lg" aria-hidden="true"></i></button>
                </div>
                <form wire:submit="saveTeams">
                    <div class="space-y-2 px-4 py-4 sm:px-5">
                        <fieldset>
                            <legend class="mb-1.5 text-xs font-medium">Equipes</legend>
                            <div class="max-h-52 space-y-1 overflow-y-auto rounded-md border border-border bg-muted/20 p-2 custom-scrollbar">
                                @forelse ($teams as $teamOption)
                                    <label class="flex cursor-pointer items-center gap-2 rounded-sm px-2 py-1.5 text-sm hover:bg-accent">
                                        <input type="checkbox" wire:model.live="editTeamIds" value="{{ $teamOption->id }}" class="system-checkbox">
                                        <span>{{ $teamOption->name }}</span>
                                    </label>
                                @empty
                                    <p class="px-2 py-1.5 text-xs text-muted-foreground">Nenhuma equipe disponível.</p>
                                @endforelse
                            </div>
                        </fieldset>
                        <p class="text-xs text-muted-foreground">{{ $editingUserIsAdministrator ? 'Administradores podem ficar sem equipe. ' : 'Selecione pelo menos uma equipe. ' }}Ao remover uma equipe, as atribuições às tarefas dela serão removidas.</p>
                        @if ($isPublicAccount)
                            <p class="text-sm font-medium">Esta conta permite a leitura da equipe principal sem login.</p>
                            @if ($newPublicTeam)
                                <label wire:key="confirm-public-team-{{ $newPublicTeam->id }}" class="flex items-start gap-2 rounded-md border border-border bg-muted/40 p-3 text-sm">
                                    <input type="checkbox" wire:model="confirmPublicTeamChange" class="system-checkbox mt-0.5 shrink-0" required>
                                    <span class="[overflow-wrap:anywhere]">Confirmo que visitantes poderão consultar as tarefas e os indicadores de <strong>{{ $newPublicTeam->name }}</strong> sem login.</span>
                                </label>
                            @endif
                        @endif
                        @error('editTeamIds')<p class="text-xs text-destructive" role="alert">{{ $message }}</p>@enderror
                        @error('editTeamIds.*')<p class="text-xs text-destructive" role="alert">{{ $message }}</p>@enderror
                    </div>
                    <div class="flex flex-wrap justify-end gap-2 border-t border-border bg-muted/30 px-4 py-3 sm:px-5">
                        <button type="button" wire:click="closeTeamEdit" class="min-h-9 rounded-md border border-input bg-background px-4 text-sm font-medium shadow-sm hover:bg-accent">Cancelar</button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="editTeamIds,saveTeams" class="min-h-9 rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground shadow-sm hover:bg-primary/90 disabled:opacity-50">Salvar equipes</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @if ($isCreateOpen)
        <div class="fixed inset-0 z-[80] flex items-center justify-center bg-black/75 p-2 sm:p-4" role="dialog" aria-modal="true" aria-labelledby="create-user-title">
            <div class="max-h-[calc(100dvh-1rem)] w-full max-w-lg overflow-y-auto rounded-shadcn border border-border bg-background shadow-lg custom-scrollbar">
                <div class="flex items-center justify-between gap-3 border-b border-border px-4 py-3 sm:px-5 sm:py-4">
                    <div class="min-w-0"><h3 id="create-user-title" class="text-base font-semibold">Novo usuário</h3><p class="mt-0.5 truncate text-xs text-muted-foreground">Crie uma conta e defina seu acesso inicial.</p></div>
                    <button type="button" wire:click="closeCreate" class="flex h-8 w-8 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-accent-foreground" aria-label="Fechar"><i class="ph ph-x text-lg"></i></button>
                </div>
                <form wire:submit="create">
                    <div class="space-y-4 p-4 sm:p-5">
                        <div><label class="mb-1.5 block text-xs font-medium">Nome</label><input wire:model="name" type="text" class="h-9 w-full rounded-md border border-input bg-muted/50 px-3 text-sm shadow-sm outline-none">@error('name')<p class="mt-1 text-xs text-destructive">{{ $message }}</p>@enderror</div>
                        <div><label class="mb-1.5 block text-xs font-medium">E-mail</label><input wire:model="email" type="email" class="h-9 w-full rounded-md border border-input bg-muted/50 px-3 text-sm shadow-sm outline-none">@error('email')<p class="mt-1 text-xs text-destructive">{{ $message }}</p>@enderror</div>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div><label class="mb-1.5 block text-xs font-medium">Senha inicial</label><input wire:model="password" type="password" class="h-9 w-full rounded-md border border-input bg-muted/50 px-3 text-sm shadow-sm outline-none">@error('password')<p class="mt-1 text-xs text-destructive">{{ $message }}</p>@enderror</div>
                            <div><label class="mb-1.5 block text-xs font-medium">Confirmar senha</label><input wire:model="passwordConfirmation" type="password" class="h-9 w-full rounded-md border border-input bg-muted/50 px-3 text-sm shadow-sm outline-none"></div>
                        </div>
                        <div><label class="mb-1.5 block text-xs font-medium">Equipe inicial</label><x-system-select model="teamId" :value="$teamId" :options="$teams->pluck('name', 'id')->all()" placeholder="Selecione uma equipe..." icon="users-three" /><p class="mt-1 text-xs text-muted-foreground">Outras equipes podem ser adicionadas após criar o usuário.</p>@error('teamId')<p class="mt-1 text-xs text-destructive">{{ $message }}</p>@enderror</div>
                        <label class="flex cursor-pointer flex-wrap items-center justify-between rounded-md border border-border bg-muted/30 p-3 [overflow-wrap:anywhere]"><span><span class="block text-sm font-medium">Administrador</span><span class="block text-xs text-muted-foreground">Acesso às configurações gerais do sistema.</span></span><input wire:model.live="isAdministrator" type="checkbox" class="system-checkbox"></label>
                    </div>
                    <div class="flex flex-wrap justify-end gap-2 border-t border-border bg-muted/30 px-4 py-3 sm:px-5"><button type="button" wire:click="closeCreate" class="min-h-9 rounded-md border border-input bg-background px-4 text-sm font-medium shadow-sm hover:bg-accent">Cancelar</button><button type="submit" class="min-h-9 rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground shadow-sm hover:bg-primary/90">Criar usuário</button></div>
                </form>
            </div>
        </div>
    @endif
</div>
