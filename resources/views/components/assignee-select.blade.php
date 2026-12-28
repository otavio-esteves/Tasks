@props(['picker', 'members', 'options', 'selected', 'id'])

@php
    $multiple = $picker === 'editor';
    $selectedIds = array_map('intval', (array) $selected);
    $current = $members->whereIn('id', $selectedIds);
    $placeholder = match ($picker) {
        'editor' => 'Responsáveis',
        'report' => 'Todos os usuários',
        default => 'Todos',
    };
@endphp

<div class="min-w-0 {{ $multiple ? 'sm:relative' : 'relative' }}" x-data="{ open: false }"
    x-on:click.outside="if (open) { open = false; $wire.closeAssigneePicker() }"
    x-on:keydown.escape="if (open) { $event.preventDefault(); $event.stopPropagation(); open = false; $wire.closeAssigneePicker(); $refs.trigger.focus() }">
    <button id="{{ $id }}" type="button" data-field x-ref="trigger" :aria-expanded="open"
        @if ($multiple) aria-label="Selecionar responsáveis" title="{{ $current->pluck('name')->join(', ') ?: $placeholder }}" @endif
        x-on:click="open = !open; open ? $wire.openAssigneePicker(@js($picker)) : $wire.closeAssigneePicker()"
        class="flex h-10 w-full min-w-0 items-center gap-2 rounded-md border border-input bg-muted/50 text-left text-sm shadow-sm hover:bg-accent/50 sm:h-9 {{ $multiple ? 'justify-center px-1 min-[480px]:px-2' : 'px-3' }}">
        <i class="ph ph-user text-muted-foreground" aria-hidden="true"></i>
        <span class="min-w-0 flex-1 truncate {{ $multiple ? 'hidden min-[480px]:block' : '' }}">{{ $current->first()?->name ?? $placeholder }}@if ($current->count() > 1) +{{ $current->count() - 1 }}@endif</span>
        <i class="ph ph-caret-down text-xs text-muted-foreground {{ $multiple ? 'hidden min-[480px]:inline-block' : '' }}" aria-hidden="true"></i>
    </button>
    <div x-show="open" x-cloak data-select-options
        class="absolute z-50 mt-1 rounded-lg border border-border bg-popover p-2 text-popover-foreground shadow-md {{ $multiple ? 'inset-x-2 top-full sm:left-auto sm:right-0 sm:w-[min(17rem,calc(100vw-4rem))]' : 'w-full' }}">
        @if ($options)
            <input type="search" aria-label="Buscar responsável" placeholder="Buscar por nome"
                wire:model.live.debounce.300ms="assigneeSearch" x-init="$nextTick(() => $el.focus())"
                x-on:keydown.enter.prevent class="h-9 w-full rounded-md border border-input bg-muted/50 px-2 text-sm">
            <div class="mt-1 max-h-[min(32dvh,14rem)] overflow-y-auto custom-scrollbar">
                @unless ($multiple)
                    <button type="button" wire:click="selectAssignee(null)" x-on:click="open = false; $refs.trigger.focus()"
                        class="w-full rounded-sm px-2 py-2 text-left text-sm hover:bg-accent">{{ $placeholder }}</button>
                @endunless
                @foreach ($current->merge($options->getCollection()) as $user)
                    <button type="button" wire:key="{{ $id }}-{{ $user->id }}"
                        @if ($multiple)
                            wire:click="toggleAssignee({{ $user->id }})" aria-pressed="{{ $current->contains('id', $user->id) ? 'true' : 'false' }}"
                        @else
                            wire:click="selectAssignee({{ $user->id }})" x-on:click="open = false; $refs.trigger.focus()"
                        @endif
                        class="flex w-full items-center gap-2 rounded-sm px-2 py-2 text-left text-sm hover:bg-accent">
                        <span class="min-w-0 flex-1 truncate">{{ $user->name }}</span>
                        @if ($current->contains('id', $user->id))<i class="ph ph-check" aria-hidden="true"></i>@endif
                    </button>
                @endforeach
                @if ($options->isEmpty())
                    <p role="status" class="p-2 text-xs text-muted-foreground">Nenhum resultado para esta busca.</p>
                @endif
            </div>
            @if ($options->hasPages())
                <div class="mt-1 flex items-center justify-between border-t border-border pt-1 text-xs">
                    <button type="button" wire:click="previousPage('assigneesPage')" @disabled($options->onFirstPage()) class="p-2 disabled:opacity-50">Anterior</button>
                    <span>{{ $options->currentPage() }} / {{ $options->lastPage() }}</span>
                    <button type="button" wire:click="nextPage('assigneesPage')" @disabled(! $options->hasMorePages()) class="p-2 disabled:opacity-50">Próxima</button>
                </div>
            @endif
        @else
            <p role="status" class="loading-status p-2 text-xs">Carregando responsáveis…</p>
        @endif
    </div>
</div>
