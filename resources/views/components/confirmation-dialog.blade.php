<dialog
    x-data="{ confirmation: null }"
    x-on:confirm-action.window="
        if (!$el.open) {
            confirmation = $event.detail;
            $el.showModal();
        }
    "
    x-on:close="if (!$el.open) confirmation = null"
    x-on:click.stop
    x-on:keydown.escape.stop
    role="alertdialog"
    aria-modal="true"
    aria-labelledby="confirmation-title"
    aria-describedby="confirmation-description"
    class="fixed inset-0 m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-sm overflow-y-auto rounded-shadcn border border-border bg-background p-0 text-foreground shadow-lg backdrop:bg-zinc-950/55 backdrop:backdrop-blur-[2px]"
>
    <div class="flex items-start gap-3 px-5 py-5">
        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-md border border-destructive/30 bg-destructive/10 text-red-700 dark:text-red-300" aria-hidden="true">
            <i class="ph ph-trash text-lg"></i>
        </span>
        <div class="min-w-0">
            <h2 id="confirmation-title" x-text="confirmation?.title ?? ''" class="font-semibold leading-tight tracking-tight"></h2>
            <p id="confirmation-description" x-text="confirmation?.message ?? ''" class="mt-1.5 break-words text-sm leading-relaxed text-muted-foreground"></p>
        </div>
    </div>

    <form method="dialog" class="flex flex-wrap justify-end gap-2 border-t border-border bg-muted/30 px-5 py-3">
        <button type="submit" autofocus
            class="inline-flex min-h-10 items-center justify-center rounded-md border border-input bg-background px-3 text-sm font-medium transition-colors hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background">
            Cancelar
        </button>
        <button type="button" x-text="confirmation?.label ?? ''"
            x-on:click="
                if (confirmation) {
                    const action = confirmation.action;
                    confirmation = null;
                    $root.close();
                    action();
                }
            "
            class="inline-flex min-h-10 items-center justify-center rounded-md bg-red-700 px-3 text-center text-sm font-medium text-destructive-foreground transition-colors hover:bg-red-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background dark:bg-red-800 dark:hover:bg-red-700">
        </button>
    </form>
</dialog>
