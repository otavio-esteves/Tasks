<section class="mt-4 rounded-shadcn border border-border bg-card p-3 text-card-foreground shadow-sm sm:p-5" aria-labelledby="task-completion-title">
    <div class="mb-4">
        <h3 id="task-completion-title" class="text-base font-semibold tracking-tight">Progresso por tarefa</h3>
        <p class="mt-1 text-xs leading-relaxed text-muted-foreground">O percentual acompanha os itens marcados no checklist. Tarefas concluídas aparecem com 100%.</p>
    </div>

    @if ($tasks->count() > 0)
        <div class="hidden grid-cols-[minmax(0,5fr)_minmax(0,4fr)_minmax(0,3fr)] gap-x-5 rounded-md bg-muted/50 px-3 py-2 text-xs font-medium text-muted-foreground md:grid" aria-hidden="true">
            <span>Tarefa</span>
            <span>Conclusão</span>
            <span>Responsáveis</span>
        </div>

        <ul role="list" class="divide-y divide-border">
            @foreach ($tasks as $task)
                @php
                    $percentage = $task->status === \App\Domain\Tasks\TaskStatus::Completed
                        ? 100
                        : (int) round(100 * $task->completed_checklist_items_count / max(1, $task->checklist_items_count));
                @endphp
                <li wire:key="task-completion-{{ $task->id }}"
                    x-data="{ inView: false }" x-intersect.once="inView = true" :class="{ 'chart-waiting': !inView }"
                    class="grid gap-y-2 px-1 py-3 md:grid-cols-[minmax(0,5fr)_minmax(0,4fr)_minmax(0,3fr)] md:items-center md:gap-x-5 md:px-3">
                    <div class="min-w-0">
                        <span class="block text-[11px] font-medium tabular-nums text-muted-foreground">{{ $task->code }}</span>
                        <span id="task-completion-name-{{ $task->id }}" class="block break-words text-sm font-medium">{{ $task->title }}</span>
                    </div>
                    <div class="row-start-3 flex min-w-0 items-center gap-2.5 md:row-start-auto">
                        <div class="h-2.5 min-w-0 flex-1 overflow-hidden rounded-sm bg-muted" role="progressbar"
                            aria-labelledby="task-completion-name-{{ $task->id }}" aria-valuenow="{{ $percentage }}" aria-valuemin="0" aria-valuemax="100">
                            <div class="chart-bar h-full rounded-sm {{ $percentage === 100 ? 'bg-emerald-600 dark:bg-emerald-500' : 'bg-blue-600 dark:bg-blue-400' }}"
                                style="--chart-value: {{ $percentage / 100 }}"></div>
                        </div>
                        <span class="w-11 shrink-0 text-right text-xs font-semibold tabular-nums" aria-hidden="true">{{ $percentage }}%</span>
                    </div>
                    <p class="min-w-0 break-words text-xs leading-relaxed text-muted-foreground">
                        <span class="sr-only">Responsáveis: </span>{{ $task->assignees->pluck('name')->join(', ') ?: 'Sem responsável' }}
                    </p>
                </li>
            @endforeach
        </ul>

        @if ($tasks->hasPages())
            <div class="border-t border-border pt-3">{{ $tasks->links('vendor.pagination.tasks') }}</div>
        @endif
    @else
        <p class="rounded-md bg-muted/50 px-4 py-6 text-center text-sm text-muted-foreground">Nenhuma tarefa encontrada.</p>
    @endif
</section>
