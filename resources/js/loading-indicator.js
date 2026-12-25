document.addEventListener('livewire:init', () => {
    const pending = new Set();
    const root = document.documentElement;
    let timer;

    function reset() {
        clearTimeout(timer);
        root.removeAttribute('data-loading');
        pending.clear();
    }

    document.addEventListener('livewire:navigated', reset);
    window.addEventListener('pagehide', reset);

    Livewire.hook('commit', ({ commit, respond }) => {
        // Background polls have neither actions nor changed fields.
        if (!commit.calls.length && !Object.keys(commit.updates).length) return;

        if (!pending.size) {
            timer = setTimeout(() => root.setAttribute('data-loading', ''), 160);
        }
        pending.add(commit);

        respond(() => {
            if (pending.delete(commit) && !pending.size) reset();
        });
    });
});
