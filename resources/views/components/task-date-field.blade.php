@props(['id', 'model', 'label', 'live' => false, 'save' => null, 'compact' => false])

<div x-data="taskDateField($wire, @js($model), @js($live), @js($save))"
    x-on:click.stop x-on:dblclick.stop
    x-on:resize.window="if (calendarOpen) positionCalendar()"
    x-on:scroll.window.capture="if (calendarOpen) positionCalendar()"
    class="relative">
    @unless ($compact)
        <i class="ph ph-calendar-blank pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm text-muted-foreground" aria-hidden="true"></i>
    @endunless

    <input id="{{ $id }}" x-ref="field" type="text" inputmode="numeric" autocomplete="off" placeholder="dd/mm/aaaa"
        @if ($compact)
            aria-label="{{ $label }}"
            x-init="$nextTick(() => $el.focus())"
            x-on:keydown.escape.stop="$wire.cancelInlineEdit()"
        @endif
        :value="display"
        x-on:input="if (!@js($live) && !@js($save)) update($el.value)"
        x-on:change="if (!calendarOpen) commit($el.value)"
        x-on:keydown.alt.arrow-down.prevent="openCalendar()"
        x-on:keydown.enter.stop="enter($event)"
        @error($model) aria-invalid="true" @enderror
        @class([
            'w-full rounded-md border border-input bg-muted/50 shadow-sm outline-none',
            'h-8 pl-2 pr-7 text-xs' => $compact,
            'h-9 pl-9 pr-9 text-sm' => ! $compact,
        ])>

    <button type="button" x-ref="trigger" x-on:mousedown.prevent x-on:click="openCalendar()"
        aria-label="Abrir calendário da {{ $label }}" aria-haspopup="dialog" aria-controls="{{ $id }}-calendar"
        :aria-expanded="calendarOpen"
        class="absolute right-1 top-1/2 flex {{ $compact ? 'h-6 w-6' : 'h-8 w-8' }} -translate-y-1/2 items-center justify-center rounded-sm text-muted-foreground hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
        <i class="ph {{ $compact ? 'ph-calendar-blank' : 'ph-caret-down' }} text-xs" aria-hidden="true"></i>
    </button>

    <dialog id="{{ $id }}-calendar" x-ref="calendar" wire:ignore.self lang="pt-BR"
        aria-label="Calendário da {{ $label }}"
        x-on:click.self="closeCalendar()"
        x-on:keydown.escape.stop.prevent="closeCalendar()"
        x-on:keydown.enter.stop
        class="fixed inset-auto m-0 max-h-[calc(100dvh-1rem)] w-[17rem] max-w-[calc(100vw-1rem)] overflow-y-auto rounded-lg border border-border bg-popover text-popover-foreground shadow-md backdrop:bg-transparent">
        <div class="p-2">
            <div class="mb-1 flex items-center justify-between gap-2 border-b border-border pb-1.5">
                <button type="button" x-on:click="moveMonth(-1)" aria-label="Mês anterior"
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded text-muted-foreground hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                    <i class="ph ph-caret-left text-sm" aria-hidden="true"></i>
                </button>
                <h2 id="{{ $id }}-month" aria-live="polite" class="min-w-0 text-center text-sm font-semibold [overflow-wrap:anywhere] first-letter:uppercase" x-text="monthTitle"></h2>
                <button type="button" x-on:click="moveMonth(1)" aria-label="Próximo mês"
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded text-muted-foreground hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                    <i class="ph ph-caret-right text-sm" aria-hidden="true"></i>
                </button>
            </div>

            <table role="grid" aria-labelledby="{{ $id }}-month" class="w-full table-fixed border-collapse text-center"
                x-on:keydown.arrow-left.prevent="moveDay(-1)"
                x-on:keydown.arrow-right.prevent="moveDay(1)"
                x-on:keydown.arrow-up.prevent="moveDay(-7)"
                x-on:keydown.arrow-down.prevent="moveDay(7)"
                x-on:keydown.home.prevent="moveDay(-focusedDay.getUTCDay())"
                x-on:keydown.end.prevent="moveDay(6 - focusedDay.getUTCDay())"
                x-on:keydown.page-up.prevent="moveMonth($event.shiftKey ? -12 : -1, true)"
                x-on:keydown.page-down.prevent="moveMonth($event.shiftKey ? 12 : 1, true)">
                <thead class="text-[10px] font-medium text-muted-foreground">
                    <tr>
                        @foreach (['domingo' => 'Dom', 'segunda-feira' => 'Seg', 'terça-feira' => 'Ter', 'quarta-feira' => 'Qua', 'quinta-feira' => 'Qui', 'sexta-feira' => 'Sex', 'sábado' => 'Sáb'] as $weekday => $short)
                            <th scope="col" abbr="{{ $weekday }}" class="h-6 font-medium">{{ $short }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    <template x-for="week in calendarOpen ? weeks : []" :key="week[0].iso">
                        <tr>
                            <template x-for="day in week" :key="day.iso">
                                <td :aria-selected="day.iso === value" class="p-px">
                                    <button type="button" :data-day="day.iso" :aria-label="day.label"
                                        :aria-current="day.iso === todayIso ? 'date' : null"
                                        :tabindex="day.iso === focusedIso ? 0 : -1" :disabled="!day.selectable"
                                        x-on:click="selectDate(day.iso)"
                                        class="h-8 w-full rounded text-xs tabular-nums transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset disabled:opacity-30"
                                        :class="day.iso === value
                                            ? 'bg-primary font-semibold text-primary-foreground focus-visible:ring-primary-foreground'
                                            : ['hover:bg-accent hover:text-accent-foreground focus-visible:ring-ring', day.inMonth ? 'text-popover-foreground' : 'text-muted-foreground', day.iso === todayIso ? 'bg-muted font-semibold' : '']"
                                        x-text="day.day"></button>
                                </td>
                            </template>
                        </tr>
                    </template>
                </tbody>
            </table>

            <div class="mt-1.5 flex flex-wrap items-center justify-between gap-1 border-t border-border pt-1.5">
                <button type="button" x-on:click="selectDate(todayIso)"
                    class="min-h-8 rounded px-2 text-xs font-medium hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">Hoje</button>
                <div class="flex flex-wrap items-center gap-1">
                    <button type="button" x-on:click="selectDate('')" :disabled="value === ''"
                        class="min-h-8 rounded px-2 text-xs text-muted-foreground hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50">Limpar</button>
                    <button type="button" x-on:click="closeCalendar()"
                        class="min-h-8 rounded px-2 text-xs text-muted-foreground hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">Fechar</button>
                </div>
            </div>
        </div>
    </dialog>
</div>
