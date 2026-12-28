<div class="mx-auto w-full max-w-6xl">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <nav aria-label="Localização dos documentos" class="flex min-w-0 flex-wrap items-center gap-2 text-sm">
            @if ($contents->folder)
                <button type="button" wire:click="openFolder(null)" wire:loading.attr="disabled" wire:target="pendingFiles, uploadDocuments"
                    class="rounded-sm text-muted-foreground hover:text-foreground hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50">Documentos</button>
                <i class="ph ph-caret-right text-xs text-muted-foreground" aria-hidden="true"></i>
                <span aria-current="location" class="min-w-0 break-words font-semibold">{{ $contents->folder->name }}</span>
            @else
                <span aria-current="location" class="font-semibold">Biblioteca da equipe</span>
            @endif
        </nav>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" wire:click="showFolderForm" aria-haspopup="dialog" wire:loading.attr="disabled" wire:target="pendingFiles, uploadDocuments, createFolder"
                class="inline-flex min-h-9 items-center justify-center gap-1.5 rounded-md border border-input bg-background px-3 text-xs font-medium shadow-sm transition-colors hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50">
                <i class="ph ph-folder-plus text-base" aria-hidden="true"></i>
                Nova pasta
            </button>
            <button type="button" wire:click="showUploadForm" aria-haspopup="dialog" wire:loading.attr="disabled" wire:target="pendingFiles, uploadDocuments, createFolder"
                class="inline-flex min-h-9 items-center justify-center gap-1.5 rounded-md bg-primary px-3 text-xs font-medium text-primary-foreground shadow-sm transition-colors hover:bg-primary/90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50">
                <i class="ph ph-upload-simple text-base" aria-hidden="true"></i>
                Enviar arquivos
            </button>
        </div>
    </div>

    @if ($feedback)
        <p role="status" class="mb-4 rounded-md border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-sm text-emerald-700 dark:text-emerald-300">{{ $feedback }}</p>
    @endif
    @error('deletion')
        <p role="alert" class="mb-4 rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
    @enderror

    @if ($editor)
        @php($creatingFolder = $editor === 'folder')
        <dialog wire:key="document-editor-{{ $editor }}" wire:ignore.self x-data="{ uploading: false, progress: 0, selectionError: '' }"
            x-init="$el.showModal()" x-on:cancel.prevent="$refs.close.click()" x-on:keydown.escape.stop
            aria-labelledby="document-editor-title"
            class="fixed inset-0 m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-lg overflow-y-auto rounded-shadcn border border-border bg-background p-0 text-foreground shadow-md backdrop:bg-black/70 backdrop:backdrop-blur-sm">
            <div class="flex items-center gap-3 border-b border-border px-4 py-3 sm:px-5 sm:py-4">
                <span class="hidden h-9 w-9 shrink-0 items-center justify-center rounded-md border border-border bg-muted text-muted-foreground sm:flex" aria-hidden="true">
                    <i class="ph {{ $creatingFolder ? 'ph-folder-plus' : 'ph-upload-simple' }} text-lg"></i>
                </span>
                <div class="min-w-0 flex-1 [overflow-wrap:anywhere]">
                    <h2 id="document-editor-title" class="text-base font-semibold tracking-tight">{{ $creatingFolder ? 'Nova pasta' : 'Enviar arquivos' }}</h2>
                    <p class="mt-0.5 break-words text-xs text-muted-foreground">{{ $contents->folder->name ?? 'Biblioteca da equipe' }}</p>
                </div>
                <button type="button" wire:click="cancel" x-ref="close" :disabled="uploading"
                    wire:loading.attr="disabled" wire:target="createFolder,uploadDocuments" aria-label="Fechar formulário"
                    class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50">
                    <i class="ph ph-x text-lg" aria-hidden="true"></i>
                </button>
            </div>

            <form wire:submit="{{ $creatingFolder ? 'createFolder' : 'uploadDocuments' }}"
                x-on:submit.capture="if (uploading) { $event.preventDefault(); $event.stopImmediatePropagation(); }">
                <div class="space-y-3 p-4 sm:p-5">
                    @if ($creatingFolder)
                        <div class="space-y-1.5">
                            <x-input-label for="document-folder-name" value="Nome da pasta" />
                            <x-text-input id="document-folder-name" wire:model="folderName" type="text" required maxlength="120" autofocus class="w-full"
                                placeholder="Ex.: Contratos"
                                :aria-invalid="$errors->has('folderName') ? 'true' : 'false'"
                                :aria-describedby="$errors->has('folderName') ? 'document-folder-error' : null" />
                            <x-input-error id="document-folder-error" :messages="$errors->get('folderName')" role="alert" />
                        </div>
                    @else
                        <div class="flex flex-wrap items-center gap-3 rounded-md border border-input bg-muted/40 p-3">
                            <div class="min-w-0 flex-1 basis-52">
                                <p id="team-document-help" class="text-xs leading-relaxed text-muted-foreground">PDF, Word, Excel, apresentações, textos e imagens. Até cinco arquivos de 10 MiB cada, com limite de 30 MiB por envio.</p>
                            </div>
                            <input id="team-document-files" x-ref="files" type="file" wire:model="pendingFiles" multiple hidden
                                accept="{{ '.'.implode(',.', \App\Rules\DocumentFileType::EXTENSIONS) }}"
                                x-on:change.capture="
                                    const files = Array.from($el.files);
                                    const encoder = new TextEncoder();
                                    const extensions = @js(\App\Rules\DocumentFileType::EXTENSIONS);
                                    selectionError = $uploadBatchError(files, @js(\App\Rules\UploadBatchSize::limits()));

                                    if (!selectionError && files.some(file => {
                                        const dot = file.name.lastIndexOf('.');
                                        return dot <= 0 || !extensions.includes(file.name.slice(dot + 1).toLowerCase());
                                    })) {
                                        selectionError = 'Um dos arquivos tem uma extensão que não é aceita.';
                                    } else if (!selectionError && files.some(file => {
                                        const nameLength = encoder.encode(file.name).length;
                                        const extensionLength = encoder.encode(file.name.slice(file.name.lastIndexOf('.') + 1)).length;
                                        // O hash e os separadores somam 37 bytes no nome temporário do Livewire.
                                        return 37 + Math.ceil(nameLength / 3) * 4 + extensionLength > 255;
                                    })) {
                                        selectionError = 'Um dos arquivos tem um nome muito longo. Encurte o nome e selecione os arquivos novamente.';
                                    }

                                    if (selectionError) {
                                        $event.stopImmediatePropagation();
                                        $el.value = '';
                                    }
                                "
                                x-on:livewire-upload-start="uploading = true; progress = 0"
                                x-on:livewire-upload-progress="progress = $event.detail.progress"
                                x-on:livewire-upload-finish="uploading = false; $el.value = ''"
                                x-on:livewire-upload-cancel="uploading = false"
                                x-on:livewire-upload-error="uploading = false; $el.value = ''; selectionError = 'Não foi possível preparar os arquivos. Selecione-os novamente.'">
                            <button type="button" autofocus x-on:click="$refs.files.click()" :disabled="uploading"
                                wire:loading.attr="disabled" wire:target="uploadDocuments" aria-describedby="team-document-help"
                                class="inline-flex h-9 shrink-0 items-center justify-center gap-1.5 rounded-md border border-input bg-background px-3 text-sm font-medium shadow-sm transition-colors hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50">
                                <i class="ph ph-paperclip text-base" aria-hidden="true"></i>
                                {{ $pendingFiles ? 'Trocar seleção' : 'Selecionar arquivos' }}
                            </button>
                        </div>

                        <div x-show="uploading" x-cloak class="space-y-1.5">
                            <div class="flex items-center justify-between gap-2 text-xs text-muted-foreground">
                                <span>Preparando arquivos…</span>
                                <span x-text="progress + '%'" aria-hidden="true"></span>
                            </div>
                            <progress max="100" :value="progress" aria-label="Progresso da preparação" class="block h-2 w-full accent-primary"></progress>
                        </div>

                        @if ($pendingFiles)
                            <ul aria-label="Arquivos selecionados" class="max-h-48 divide-y divide-border overflow-y-auto rounded-md border border-border bg-card">
                                @foreach ($pendingFiles as $file)
                                    <li wire:key="pending-document-{{ $file->getFilename() }}" class="flex items-start gap-2.5 px-3 py-2">
                                        <i class="ph ph-file-text mt-0.5 shrink-0 text-base text-muted-foreground" aria-hidden="true"></i>
                                        <span class="min-w-0 break-words text-sm">{{ $file->getClientOriginalName() }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                        <p role="alert" x-show="selectionError" x-cloak x-text="selectionError" class="text-xs text-destructive"></p>
                        <div x-show="!selectionError">
                            <x-input-error :messages="$errors->get('pendingFiles')" role="alert" />
                            @foreach ($errors->get('pendingFiles.*') as $fileErrors)
                                <x-input-error :messages="$fileErrors" role="alert" />
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="flex flex-wrap justify-end gap-2 border-t border-border bg-muted/30 px-4 py-3 sm:px-5">
                    <button type="button" wire:click="cancel" :disabled="uploading"
                        wire:loading.attr="disabled" wire:target="createFolder,uploadDocuments"
                        class="inline-flex min-h-9 grow items-center justify-center rounded-md border border-input bg-background px-4 text-sm sm:grow-0 font-medium shadow-sm transition-colors hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50">
                        Cancelar
                    </button>
                    @if ($creatingFolder)
                        <x-primary-button wire:loading.attr="disabled" wire:target="createFolder" class="h-auto min-h-9 grow gap-2 sm:grow-0">
                            <i class="ph ph-folder-plus text-base" aria-hidden="true"></i>
                            Criar pasta
                        </x-primary-button>
                    @else
                        <x-primary-button x-bind:disabled="uploading || selectionError !== '' || $wire.pendingFiles.length === 0" wire:loading.attr="disabled" wire:target="uploadDocuments" class="h-auto min-h-9 grow gap-2 sm:grow-0">
                            <i class="ph ph-upload-simple text-base" aria-hidden="true"></i>
                            <span wire:loading.remove wire:target="uploadDocuments">Enviar arquivos</span>
                            <span wire:loading.flex wire:target="uploadDocuments" class="loading-status" role="status">Enviando…</span>
                        </x-primary-button>
                    @endif
                </div>
            </form>
        </dialog>
    @endif

    @if ($contents->folder)
        <button type="button" wire:click="openFolder({{ $contents->folder->parent_id ?? 'null' }})" wire:loading.attr="disabled" wire:target="pendingFiles, uploadDocuments"
            class="mb-3 inline-flex min-h-8 items-center gap-1.5 rounded-md px-2 text-xs font-medium text-muted-foreground hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50">
            <i class="ph ph-arrow-left text-sm" aria-hidden="true"></i> Pasta anterior
        </button>
    @endif

    @if ($contents->folders->total() || $contents->documents->total())
        <div class="space-y-4">
            @if ($contents->folders->total())
                <section aria-labelledby="document-folders-title" class="card-enter overflow-hidden rounded-shadcn border border-border bg-card text-card-foreground shadow-sm">
                    <h2 id="document-folders-title" class="border-b border-border bg-muted/40 px-4 py-2.5 text-xs font-medium text-muted-foreground">Pastas</h2>
                    <ul class="divide-y divide-border">
                        @foreach ($contents->folders as $folder)
                            <li wire:key="document-folder-{{ $folder->id }}" class="flex items-center {{ $canDelete ? 'pr-4' : '' }}">
                                <button type="button" wire:click="openFolder({{ $folder->id }})" wire:loading.attr="disabled" wire:target="pendingFiles, uploadDocuments, openFolder"
                                    class="flex min-w-0 flex-1 items-center gap-3 px-4 py-3 text-left text-sm font-medium transition-colors hover:bg-accent/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring disabled:opacity-50">
                                    <i class="ph-duotone ph-folder shrink-0 text-lg text-muted-foreground" aria-hidden="true"></i>
                                    <span class="min-w-0 flex-1 break-words">{{ $folder->name }}</span>
                                    <i class="ph ph-caret-right shrink-0 text-xs text-muted-foreground" aria-hidden="true"></i>
                                </button>
                                @if ($canDelete)
                                    <button type="button" aria-haspopup="dialog" aria-label="Excluir pasta {{ $folder->name }}" title="Excluir pasta"
                                        x-on:click="$dispatch('confirm-action', {
                                            title: 'Excluir pasta?',
                                            message: @js('A pasta “'.$folder->name.'” será excluída permanentemente. A pasta precisa estar vazia.'),
                                            label: 'Excluir pasta',
                                            action: () => $wire.deleteFolder({{ $folder->id }})
                                        })"
                                        wire:loading.attr="disabled" wire:target="deleteFolder,deleteDocument,openFolder"
                                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-destructive/10 hover:text-destructive focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50">
                                        <i class="ph ph-trash text-base" aria-hidden="true"></i>
                                    </button>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @if ($contents->folders->hasPages()) <div class="border-t border-border p-3">{{ $contents->folders->links('vendor.pagination.tasks') }}</div> @endif
                </section>
            @endif

            @if ($contents->documents->total())
                <section aria-labelledby="team-document-files-title" class="card-enter overflow-hidden rounded-shadcn border border-border bg-card text-card-foreground shadow-sm">
                    <h2 id="team-document-files-title" class="border-b border-border bg-muted/40 px-4 py-2.5 text-xs font-medium text-muted-foreground">Arquivos</h2>
                    <ul class="divide-y divide-border">
                        @foreach ($contents->documents as $document)
                            <li wire:key="team-document-{{ $document->id }}" class="flex items-center gap-3 px-4 py-3">
                                <i class="ph-duotone ph-file-text shrink-0 text-lg text-muted-foreground" aria-hidden="true"></i>
                                <div class="min-w-0 flex-1">
                                    <p class="break-words text-sm font-medium">{{ $document->name }}</p>
                                    <p class="mt-1 text-xs text-muted-foreground">{{ number_format($document->size / 1024, 1, ',', '.') }} KB · {{ $document->created_at->format('d/m/Y') }}</p>
                                </div>
                                <a href="{{ route('teams.documents.download', ['team' => $team, 'document' => $document->id]) }}"
                                    aria-label="Baixar {{ $document->name }}" title="Baixar arquivo"
                                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-md border border-input bg-background text-muted-foreground transition-colors hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                                    <i class="ph ph-download-simple text-base" aria-hidden="true"></i>
                                </a>
                                @if ($canDelete)
                                    <button type="button" aria-haspopup="dialog" aria-label="Excluir arquivo {{ $document->name }}" title="Excluir arquivo"
                                        x-on:click="$dispatch('confirm-action', {
                                            title: 'Excluir arquivo?',
                                            message: @js('O arquivo “'.$document->name.'” será excluído permanentemente da biblioteca da equipe.'),
                                            label: 'Excluir arquivo',
                                            action: () => $wire.deleteDocument({{ $document->id }})
                                        })"
                                        wire:loading.attr="disabled" wire:target="deleteFolder,deleteDocument,openFolder"
                                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-destructive/10 hover:text-destructive focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50">
                                        <i class="ph ph-trash text-base" aria-hidden="true"></i>
                                    </button>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @if ($contents->documents->hasPages()) <div class="border-t border-border p-3">{{ $contents->documents->links('vendor.pagination.tasks') }}</div> @endif
                    <div class="flex justify-end border-t border-border bg-muted/30 px-4 py-3">
                        <a href="{{ route('teams.documents.download-all', ['team' => $team, 'folder' => $contents->folder?->id]) }}"
                            class="inline-flex h-9 items-center justify-center gap-1.5 rounded-md border border-input bg-background px-3 text-sm font-medium shadow-sm transition-colors hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                            <i class="ph ph-download-simple text-base" aria-hidden="true"></i>
                            Baixar todos
                        </a>
                    </div>
                </section>
            @endif
        </div>
    @else
        <div class="rounded-shadcn border border-border bg-card px-4 py-8 text-center text-card-foreground shadow-sm">
            <i class="ph ph-folder-open text-2xl text-muted-foreground" aria-hidden="true"></i>
            <p class="mt-2 text-sm font-medium">Nenhum arquivo ou pasta neste local.</p>
        </div>
    @endif
</div>
