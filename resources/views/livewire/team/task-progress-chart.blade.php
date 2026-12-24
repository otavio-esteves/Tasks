<section class="mt-4 rounded-shadcn border border-border bg-card p-3 text-card-foreground shadow-sm sm:p-5" aria-labelledby="task-progress-title">
    <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <h3 id="task-progress-title" class="text-base font-semibold tracking-tight">Andamento e conclusão</h3>
            <p id="task-progress-description" class="mt-1 text-xs text-muted-foreground">
                Status atual das tarefas pela data inicial. A taxa é a porcentagem de tarefas concluídas em cada período.
            </p>
        </div>
        <div class="w-full shrink-0 sm:w-44">
            <label for="indicator-grouping" class="mb-1 block text-[11px] font-medium text-muted-foreground">Agrupar por</label>
            <x-system-select id="indicator-grouping" model="indicatorGrouping" :value="$indicatorGrouping" :options="['daily' => 'Diário', 'weekly' => 'Semanal', 'monthly' => 'Mensal', 'yearly' => 'Anual']" icon="calendar" />
        </div>
    </div>

    @if (array_sum(array_column($monthlyTasks, 'value')) > 0)
        <ul class="mb-3 flex flex-wrap gap-x-5 gap-y-2 text-xs text-muted-foreground">
            <li class="flex items-center gap-2"><span class="w-5 border-t-2 border-blue-500" aria-hidden="true"></span>Em andamento</li>
            <li class="flex items-center gap-2"><span class="w-5 border-t-2 border-dashed border-emerald-600" aria-hidden="true"></span>Taxa de conclusão</li>
        </ul>

        <div wire:key="task-progress-{{ hash('sha256', json_encode($monthlyTasks, JSON_THROW_ON_ERROR)) }}"
            x-data="taskProgressChart(@js($monthlyTasks))"
            x-effect="if (panelView === 'indicators') draw()"
            class="relative h-56 min-w-0 sm:h-64">
            <canvas wire:ignore x-ref="chart" role="img" aria-labelledby="task-progress-title" aria-describedby="task-progress-description"></canvas>
        </div>

        <details class="mt-3 border-t border-border pt-3 text-xs">
            <summary class="w-fit cursor-pointer rounded-sm font-medium text-muted-foreground hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">Ver dados do gráfico</summary>
            <div class="mt-2 max-h-56 overflow-auto custom-scrollbar">
                <table class="w-full text-left tabular-nums" aria-label="Dados de andamento e conclusão">
                    <thead class="sticky top-0 border-b border-border bg-card text-muted-foreground">
                        <tr>
                            <th scope="col" class="py-2 pr-2 font-medium">Período</th>
                            <th scope="col" class="px-2 py-2 text-right font-medium">Em andamento</th>
                            <th scope="col" class="py-2 pl-2 text-right font-medium">Taxa de conclusão</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @foreach ($monthlyTasks as $period)
                            <tr>
                                <th scope="row" class="py-2 pr-2 font-medium">
                                    <time datetime="{{ $period['date'] }}">{{ \Carbon\CarbonImmutable::parse($period['date'])->format('d/m/Y') }}</time>
                                </th>
                                <td class="px-2 py-2 text-right">{{ $period['in_progress'] }}</td>
                                <td class="py-2 pl-2 text-right">{{ $period['completion_percentage'] === null ? '—' : number_format($period['completion_percentage'], 1, ',', '.').'%' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @else
        <p class="rounded-md bg-muted/50 px-4 py-6 text-center text-sm text-muted-foreground">Nenhuma tarefa com data inicial no período selecionado.</p>
    @endif
</section>
