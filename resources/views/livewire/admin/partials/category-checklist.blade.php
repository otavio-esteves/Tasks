<aside class="min-w-0 border-t border-border bg-muted/40 p-4 sm:p-5 md:border-l md:border-t-0" aria-labelledby="category-checklist-title">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3 [overflow-wrap:anywhere]">
        <div>
            <h3 id="category-checklist-title" class="text-sm font-semibold tracking-tight">Checklist padrão</h3>
            <p id="category-checklist-help" class="mt-0.5 text-xs text-muted-foreground">As etapas serão copiadas para novas tarefas.</p>
        </div>
        <span class="shrink-0 text-xs font-medium text-muted-foreground" aria-live="polite"
            x-text="items.length + (items.length === 1 ? ' item' : ' itens')"></span>
    </div>

    <div wire:ignore x-cloak>
        <ul x-ref="list" x-checklist-sort="move(from, to)" class="max-h-[min(40dvh,20rem)] space-y-2 overflow-y-auto custom-scrollbar" aria-label="Etapas do checklist">
            <template x-for="(item, index) in items" :key="index">
                <li class="checklist-item flex flex-wrap items-center rounded-md border border-border bg-card text-card-foreground shadow-sm"
                    :data-editing="editing === index ? 'true' : null">
                    <x-checklist-handle x-show="editing !== index" x-bind:disabled="editing !== null || items.length < 2"
                        x-bind:aria-label="'Reordenar ' + item" />
                    <button type="button" x-show="editing !== index" x-on:click="edit(index)" :disabled="editing !== null"
                        :aria-label="'Editar ' + item" title="Editar etapa"
                        class="flex min-w-0 flex-1 basis-16 items-center gap-2 rounded-md p-2.5 text-left hover:bg-accent/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring">
                        <span class="min-w-0 flex-1 text-sm [overflow-wrap:anywhere]" x-text="item"></span>
                        <i class="ph ph-pencil-simple text-base text-muted-foreground" aria-hidden="true"></i>
                    </button>
                    <div x-show="editing === null" class="ml-auto flex shrink-0 items-center pr-1.5">
                        <button type="button" x-on:click="move(index, index - 1)" :disabled="index === 0"
                            :aria-label="'Mover ' + item + ' para cima'" title="Mover para cima"
                            class="grid h-8 w-8 place-items-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-30">
                            <i class="ph ph-arrow-up" aria-hidden="true"></i>
                        </button>
                        <button type="button" x-on:click="move(index, index + 1)" :disabled="index === items.length - 1"
                            :aria-label="'Mover ' + item + ' para baixo'" title="Mover para baixo"
                            class="grid h-8 w-8 place-items-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-30">
                            <i class="ph ph-arrow-down" aria-hidden="true"></i>
                        </button>
                        <button type="button" x-on:click="remove(index)" :aria-label="'Remover ' + item" title="Remover etapa"
                            class="grid h-8 w-8 place-items-center rounded-md text-muted-foreground hover:bg-destructive/10 hover:text-destructive focus-visible:ring-2 focus-visible:ring-ring">
                            <i class="ph ph-trash text-lg" aria-hidden="true"></i>
                        </button>
                    </div>
                    <div x-show="editing === index" class="flex min-w-0 flex-1 items-center gap-1 p-1.5">
                        <input type="text" x-model="editLabel" aria-label="Nome da etapa"
                            x-on:keydown.enter.prevent="if (!$event.isComposing) finishEdit()" x-on:keydown.escape.stop.prevent="cancelEdit()"
                            class="h-8 min-w-0 flex-1 rounded-md border border-input bg-background px-2 text-sm outline-none">
                        <button type="button" x-on:click="finishEdit()" aria-label="Confirmar edição" title="Confirmar edição"
                            class="grid h-8 w-8 shrink-0 place-items-center rounded-md bg-primary text-primary-foreground hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring">
                            <i class="ph ph-check" aria-hidden="true"></i>
                        </button>
                        <button type="button" x-on:click="cancelEdit()" aria-label="Cancelar edição" title="Cancelar edição"
                            class="grid h-8 w-8 shrink-0 place-items-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring">
                            <i class="ph ph-x" aria-hidden="true"></i>
                        </button>
                    </div>
                </li>
            </template>
        </ul>

        <div x-show="!items.length" class="flex flex-col items-center justify-center rounded-md border border-dashed border-border bg-background/50 px-4 py-8 text-center">
            <i class="ph ph-list-plus mb-2 text-3xl text-muted-foreground" aria-hidden="true"></i>
            <p class="text-xs font-medium">Nenhuma etapa adicionada.</p>
            <p class="mt-0.5 text-xs text-muted-foreground">Digite a primeira etapa e pressione Enter.</p>
        </div>

        <div class="mt-4 flex gap-2">
            <input id="category-checklist" x-ref="draft" x-model="draft" type="text" placeholder="Adicionar etapa..."
                aria-label="Adicionar etapa" aria-describedby="category-checklist-help" :disabled="editing !== null"
                x-on:keydown.enter.prevent="if (!$event.isComposing) add()"
                class="h-9 min-w-0 flex-1 rounded-md border border-input bg-muted/60 px-3 text-sm shadow-sm outline-none placeholder:text-muted-foreground disabled:opacity-50">
            <button type="button" x-on:click="add()" :disabled="editing !== null" aria-label="Adicionar item ao checklist"
                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-md bg-primary text-primary-foreground shadow transition-colors hover:bg-primary/90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50">
                <i class="ph ph-plus font-bold" aria-hidden="true"></i>
            </button>
        </div>
        <p x-show="error" x-text="error" role="alert" class="mt-2 text-xs text-destructive"></p>
    </div>
    @error('form.defaultChecklist') <p role="alert" class="mt-2 text-xs text-destructive">{{ $message }}</p> @enderror
</aside>
