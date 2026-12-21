// The outline turns red where the drop would overlap other equipment or run past the usable space; the server checks
// again when it saves. Two half depth things on opposite faces share a U, nothing else does.
export function registerRackDragAndDrop(Alpine) {
    Alpine.data('rackDrop', (config) => ({
        height: config.height,
        usable: config.usable,
        occupied: config.occupied, // [{ id, u, units, face, depth }]
        twoPost: config.twoPost,   // a 2-post rack has no depth to share
        dragging: null,            // { id, units, depth }
        outline: null,             // { face, top, height, ok }
        removing: false,           // over the "Not in a rack yet" panel with something from the rack
        targetU: null,

        start(event, id, units, depth = null) {
            this.dragging = { id, units: Math.max(1, units), depth };
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', id);
        },

        end() {
            this.dragging = null;
            this.outline = null;
            this.removing = false;
        },

        // Equipment already in the rack, so dropping it on the panel takes it out.
        fromRack() {
            return !!this.dragging && (this.occupied ?? []).some((o) => o.id === this.dragging.id);
        },

        overRemove() {
            this.removing = this.fromRack();
        },

        dropRemove() {
            if (this.removing) {
                this.$wire.unrack(this.dragging.id);
            }
            this.end();
        },

        over(event, face = 'front') {
            if (!this.dragging) {
                return;
            }
            const rect = this.$refs['rows-' + face].getBoundingClientRect();
            const rowHeight = rect.height / this.height;
            const fromTop = Math.min(Math.max(event.clientY - rect.top, 0), rect.height - 1);
            // The U under the pointer is the device's top; it fills downward from there.
            const topU = this.height - Math.floor(fromTop / rowHeight);
            const u = Math.max(1, topU - this.dragging.units + 1);
            const top = u + this.dragging.units - 1;
            const shares = (o) => !this.twoPost && o.face !== face && o.depth === 'half' && this.dragging.depth === 'half';
            const clash = (this.occupied ?? []).some((o) => o.id !== this.dragging.id && o.u <= top && o.u + o.units - 1 >= u && !shares(o));
            this.targetU = u;
            this.outline = {
                face,
                top: (this.height - top) * rowHeight,
                height: this.dragging.units * rowHeight,
                ok: !clash && top <= this.usable,
            };
        },

        // Focuses a rack item's control once the redrawn rack has it, so a keyboard user keeps their place.
        focusItem(id, tries = 0) {
            const el = this.$root.querySelector(`[data-rack-item="${id}"]`);
            if (el) {
                el.focus();
            } else if (tries < 20) {
                setTimeout(() => this.focusItem(id, tries + 1), 50);
            }
        },

        drop(face = 'front') {
            if (this.dragging && this.outline?.ok && this.outline.face === face) {
                this.$wire.drop(this.dragging.id, this.targetU, face);
            }
            this.end();
        },
    }));
}
