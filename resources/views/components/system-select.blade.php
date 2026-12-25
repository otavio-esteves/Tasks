@props([
    'model',
    'options' => [],
    'value' => '',
    'placeholder' => 'Selecione...',
    'icon' => null,
    'disabled' => false,
    'clearable' => true,
    'toggleAction' => null,
    'deferred' => false,
])

@php
    $multiple = $toggleAction !== null;
    $selectedValues = $multiple ? $value : [(string) $value];
    $selectedLabel = $multiple
        ? (implode(', ', array_intersect_key($options, array_fill_keys($selectedValues, true))) ?: $placeholder)
        : ($options[(string) $value] ?? $options[$value] ?? $placeholder);
    $cleared = $selectedValues === [] || $selectedValues === [''];
@endphp

<div class="relative" x-data="{ open: false }" x-on:click.outside="open = false"
    @if ($multiple)
        x-on:keydown.escape="if (open) { $event.stopPropagation(); open = false; $refs.trigger.focus() }"
    @endif>
    <button type="button" data-field x-ref="trigger" x-on:click="open = !open" x-bind:aria-expanded="open" @disabled($disabled)
        {{ $attributes->class(['flex h-9 w-full items-center gap-2 rounded-md border border-input bg-muted/50 px-3 text-left text-sm shadow-sm outline-none transition-colors hover:bg-accent/50 disabled:cursor-not-allowed disabled:opacity-50']) }}>
        @if ($icon)
            <i class="ph ph-{{ $icon }} text-sm text-muted-foreground" aria-hidden="true"></i>
        @endif
        <span class="min-w-0 flex-1 truncate"
            @if ($deferred) x-text="@js($options)[$wire.$get(@js($model))] ?? @js($placeholder)" @endif>{{ $selectedLabel }}</span>
        <i class="ph ph-caret-down text-xs text-muted-foreground transition-transform" :class="open ? 'rotate-180' : ''" aria-hidden="true"></i>
    </button>

    <div x-show="open" x-cloak x-transition.opacity.scale.98.origin.top.duration.180ms data-select-options
        class="absolute z-50 mt-1 max-h-56 w-full overflow-y-auto rounded-md border border-border bg-popover p-1 text-popover-foreground shadow-md custom-scrollbar">
        @if ($clearable)
            <button type="button"
                @if ($deferred)
                    x-on:click="$wire.$set(@js($model), '', false); open = false"
                @else
                    wire:click="$set('{{ $model }}', '')" x-on:click="open = false"
                @endif
                class="flex w-full items-center justify-between rounded-sm px-2.5 py-2 text-left text-sm transition-colors hover:bg-accent hover:text-accent-foreground">
                <span class="truncate text-muted-foreground">{{ $placeholder }}</span>
                @if ($deferred)
                    <i x-show="!$wire.$get(@js($model))" class="ph ph-check text-sm" aria-hidden="true"></i>
                @elseif ($cleared)
                    <i class="ph ph-check text-sm" aria-hidden="true"></i>
                @endif
            </button>
        @endif
        @foreach ($options as $optionValue => $optionLabel)
            @php
                $selected = in_array((string) $optionValue, $selectedValues, true);
            @endphp
            <button type="button"
                @if ($multiple)
                    wire:click="{{ $toggleAction }}('{{ $optionValue }}')" aria-pressed="{{ $selected ? 'true' : 'false' }}"
                @elseif ($deferred)
                    x-on:click="$wire.$set(@js($model), @js((string) $optionValue), false); open = false"
                @else
                    wire:click="$set('{{ $model }}', '{{ $optionValue }}')" x-on:click="open = false"
                @endif
                class="flex w-full items-center justify-between rounded-sm px-2.5 py-2 text-left text-sm transition-colors hover:bg-accent hover:text-accent-foreground">
                <span class="truncate">{{ $optionLabel }}</span>
                @if ($deferred)
                    <i x-show="String($wire.$get(@js($model))) === @js((string) $optionValue)" class="ph ph-check text-sm" aria-hidden="true"></i>
                @elseif ($selected)
                    <i class="ph ph-check text-sm" aria-hidden="true"></i>
                @endif
            </button>
        @endforeach
    </div>
</div>
