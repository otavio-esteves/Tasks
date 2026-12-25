document.addEventListener('alpine:init', () => {
    window.Alpine.data('categoryChecklist', (wire, maxItems, maxLength) => ({
        items: wire.form.defaultChecklist ? wire.form.defaultChecklist.split('\n') : [],
        draft: '',
        editing: null,
        editLabel: '',
        error: '',

        validLabel(label) {
            this.error = '';
            if (!label) {
                this.error = 'Informe o nome da etapa.';
            } else if (Array.from(label).length > maxLength) {
                this.error = `A etapa deve ter até ${maxLength} caracteres.`;
            }

            return !this.error;
        },

        add() {
            const label = this.draft.trim();
            if (!this.validLabel(label)) {
                this.$refs.draft.focus();
                return false;
            }
            if (this.items.length >= maxItems) {
                this.error = `O checklist pode ter até ${maxItems} etapas.`;
                return false;
            }

            this.items.push(label);
            this.draft = '';
            this.$nextTick(() => {
                this.$refs.list.scrollTop = this.$refs.list.scrollHeight;
                this.$refs.draft.focus({ preventScroll: true });
            });
            return true;
        },

        edit(index) {
            this.editing = index;
            this.editLabel = this.items[index];
            this.error = '';
            this.$nextTick(() => this.$refs.list.querySelector('[data-editing] input').select());
        },

        finishEdit() {
            const label = this.editLabel.trim();
            if (!this.validLabel(label)) return false;

            this.items[this.editing] = label;
            this.cancelEdit();
            return true;
        },

        cancelEdit() {
            this.focusItem(this.editing);
            this.editing = null;
            this.editLabel = '';
            this.error = '';
        },

        move(index, direction) {
            const target = index + direction;
            if (target < 0 || target >= this.items.length) return;

            const [item] = this.items.splice(index, 1);
            this.items.splice(target, 0, item);
            this.focusItem(target);
        },

        remove(index) {
            this.items.splice(index, 1);
            this.error = '';
            this.focusItem(Math.min(index, this.items.length - 1));
        },

        focusItem(index) {
            const { list, draft } = this.$refs;
            this.$nextTick(() => {
                const item = list.querySelectorAll('li')[index];
                (item?.querySelector('button') ?? draft).focus();
            });
        },

        prepareSubmit(event) {
            if ((this.editing !== null && !this.finishEdit()) || (this.draft.trim() && !this.add())) {
                event.preventDefault();
                event.stopImmediatePropagation();
                return;
            }

            wire.$set('form.defaultChecklist', this.items.join('\n'), false);
        },
    }));
});
