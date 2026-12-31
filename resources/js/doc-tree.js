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

const pageOf = (li) => li?.dataset.treePage ?? null;
const parentOf = (li) => li.parentElement.closest('[data-tree-page]');

export function registerDocTree(Alpine) {
    Alpine.data('docTree', () => ({
        open: [],
        dragged: null, // the page's <li>
        target: null, // { row, parent, before }, where a drop would put it

        init() {
            const path = [...this.$el.querySelectorAll('[data-open]')].map((el) => el.dataset.page);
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

        lift(event) {
            this.dragged = event.target.closest('[data-tree-page]');
            this.dragged.dataset.dragging = '';
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', pageOf(this.dragged));
            event.dataTransfer.setDragImage(event.target.closest('[data-tree-row]'), 0, 0);
        },

        // The gaps between rows keep the last row's mark, so it does not flicker.
        over(event) {
            const row = event.target.closest('[data-tree-row], a');
            if (this.dragged && row) {
                this.aim(row.closest('[data-tree-page]'), event.clientY);
            }
            if (this.target) {
                event.preventDefault();
            }
        },

        leave(event) {
            if (!event.currentTarget.contains(event.relatedTarget)) {
                this.unmark();
            }
        },

        drop(event) {
            if (this.target) {
                event.preventDefault();
                const [parent, before] = [pageOf(this.target.parent), pageOf(this.target.before)];
                if (parent && !this.isOpen(parent)) {
                    this.toggle(parent);
                }
                this.$wire.dropPage(pageOf(this.dragged), parent, before);
            }
            this.settle();
        },

        settle() {
            this.unmark();
            delete this.dragged?.dataset.dragging;
            this.dragged = null;
        },

        // Marks the row of `li` when the dragged page can be dropped there: its top quarter is before it, its bottom
        // quarter after it, the rest under it.
        aim(li, y) {
            this.unmark();
            if (!li || this.dragged.contains(li)) {
                return;
            }
            const row = li.querySelector('[data-tree-row]');
            const { top, height } = row.getBoundingClientRect();
            const part = (y - top) / height;
            const spot = part < 0.25 ? 'before' : part > 0.75 ? 'after' : 'inside';
            const { parent, before } = this.place(li, spot);
            if (parent === parentOf(this.dragged) && before === this.dragged.nextElementSibling) {
                return;
            }
            // The home page stays first in its space.
            if (before && 'home' in before.dataset) {
                return;
            }
            // An archived page takes no active page.
            if (parent && 'archived' in parent.dataset && !('archived' in this.dragged.dataset)) {
                return;
            }
            this.target = { row, parent, before };
            row.dataset.drop = spot;
        },

        // The bottom of an open branch is the top of its child pages.
        place(li, spot) {
            const next = (sibling) => (sibling === this.dragged ? sibling.nextElementSibling : sibling);
            const first = this.isOpen(pageOf(li)) ? li.querySelector('[data-tree-page]') : null;
            if (spot === 'inside') {
                return { parent: li, before: null };
            }
            if (spot === 'after' && first) {
                return { parent: li, before: next(first) };
            }

            return { parent: parentOf(li), before: spot === 'before' ? li : next(li.nextElementSibling) };
        },

        unmark() {
            delete this.target?.row.dataset.drop;
            this.target = null;
        },
    }));
}
