document.addEventListener('alpine:init', () => {
    window.Alpine.magic('uploadBatchError', () => (files, limits) => {
        if (files.length > limits.maxFiles) {
            return 'Selecione até cinco arquivos por envio.';
        }

        if (files.some(file => file.size > limits.maxFileBytes)) {
            return 'Cada arquivo pode ter até 10 MiB.';
        }

        return files.reduce((sum, file) => sum + file.size, 0) > limits.maxBytes ? limits.message : '';
    });
});
