// Storage can be missing, full or refused: then the tree still opens and closes, and nothing is kept.
const KEY = 'docs-tree-open';

function kept() {
    try {
        const ids = JSON.parse(localStorage.getItem(KEY) ?? '[]');

        return Array.isArray(ids) ? ids.filter((id) => typeof id === 'string') : [];
    } catch (e) {
        return [];
    }
}

export function registerDocTree(Alpine) {
    Alpine.data('docTree', () => ({
        open: [],

        init() {
            const path = [...this.$el.querySelectorAll('[data-open]')].map((el) => el.dataset.folder);
            this.open = [...new Set([...kept(), ...path])];
        },

        isOpen(id) {
            return this.open.includes(id);
        },

        toggle(id) {
            const opening = !this.isOpen(id);
            this.open = opening ? [...this.open, id] : this.open.filter((open) => open !== id);
            try {
                const ids = kept().filter((open) => open !== id);
                localStorage.setItem(KEY, JSON.stringify(opening ? [...ids, id] : ids));
            } catch (e) {}
        },
    }));
}
