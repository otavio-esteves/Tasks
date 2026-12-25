<button type="button" x-on:click="setPanelView('documents')" :aria-pressed="panelView === 'documents'"
    aria-label="Documentos" title="Documentos"
    :class="panelView === 'documents' ? 'bg-accent text-accent-foreground' : 'bg-background text-muted-foreground hover:bg-accent hover:text-accent-foreground'"
    class="inline-flex h-10 w-10 sm:h-8 sm:w-8 shrink-0 items-center justify-center rounded-md border border-input shadow-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
    <i class="ph ph-folder-open text-base" aria-hidden="true"></i>
</button>
