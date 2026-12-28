document.addEventListener('alpine:init', () => {
    window.Alpine.data('taskChecklist', (wire) => {
        let resolveChanges;

        return {
            draft: '',
            error: '',
            pending: [],
            settled: null,

            get items() {
                const items = wire.form.checklistItems.map(item => ({ ...item }));

                for (const change of this.pending) {
                    if (change.method === 'addChecklistItem') {
                        items.push({ label: change.label, is_completed: false });
                    } else if (change.method === 'moveChecklistItem') {
                        const [item] = items.splice(change.index, 1);
                        if (item) items.splice(change.target, 0, item);
                    } else {
                        const index = change.id == null ? change.index : items.findIndex(item => item.id === change.id);
                        if (index < 0 || !items[index]) continue;

                        if (change.method === 'toggleChecklistItem') {
                            items[index].is_completed = change.completed;
                        } else {
                            items.splice(index, 1);
                        }
                    }
                }

                return items;
            },

            get percentage() {
                const items = this.items;
                const completed = items.filter(item => item.is_completed).length;

                return items.length ? Math.round(completed / items.length * 100) : 0;
            },

            get adding() {
                return this.pending.some(change => change.method === 'addChecklistItem');
            },

            add() {
                const label = this.draft.trim();
                if (!label || this.adding) return;
                if (Array.from(label).length > 255) {
                    this.error = 'A etapa deve ter até 255 caracteres.';
                    return;
                }

                this.draft = '';
                this.enqueue({ method: 'addChecklistItem', label });
            },

            move(index, target) {
                if (this.settled || index === target) return;

                const items = this.items;
                if (!items[index] || !items[target]) return;

                this.enqueue({
                    method: 'moveChecklistItem',
                    index,
                    target,
                    id: items[index].id,
                    targetId: items[target].id,
                });
            },

            enqueue(change) {
                this.pending.push(change);
                if (this.settled) return;

                this.error = '';
                this.settled = new Promise(resolve => { resolveChanges = resolve; });
                this.send();
            },

            send() {
                const change = this.pending[0];

                if (change.method === 'addChecklistItem') {
                    wire.form.newChecklistItem = change.label;
                    wire.addChecklistItem();
                } else if (change.method === 'moveChecklistItem') {
                    wire.moveChecklistItem(change.index, change.target, change.id ?? null, change.targetId ?? null);
                } else if (change.method === 'toggleChecklistItem') {
                    wire.toggleChecklistItem(change.index, change.id ?? null, change.completed);
                } else {
                    wire.removeChecklistItem(change.index, change.id ?? null);
                }
            },

            observe({ commit, succeed, fail }) {
                const change = this.pending[0];
                if (!change) return;

                const index = commit.calls.findIndex(call => call.method === change.method);
                if (index === -1) return;

                succeed(({ effects }) => this.finish(effects.returns?.[index] === true));
                fail(() => this.finish(false));
            },

            finish(saved) {
                if (saved) {
                    this.pending.shift();
                } else {
                    const addition = this.pending.find(change => change.method === 'addChecklistItem');
                    this.error = wire.$el.querySelector('[data-checklist-conflict]')
                        ? ''
                        : 'Não foi possível salvar as alterações pendentes do checklist. Tente novamente.';

                    if (addition && this.draft) {
                        this.error += ` Etapa não adicionada: ${addition.label}`;
                    } else if (addition) {
                        this.draft = addition.label;
                    }

                    this.pending = [];
                }

                if (this.pending.length) {
                    this.send();
                } else {
                    this.settled = null;
                    resolveChanges(saved);
                }
            },

            resetDraft() {
                this.draft = '';
                this.error = '';
            },
        };
    });
});
