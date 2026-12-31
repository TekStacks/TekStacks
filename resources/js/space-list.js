// The list of documentation spaces. Archiving or restoring one removes the row holding the focused button, so focus
// goes to the space now in its place, the last one when it was last, or the list itself when it is empty.
export function registerSpaceList(Alpine) {
    Alpine.data('spaceList', () => ({
        at: 0,

        rows() {
            return [...this.$root.querySelectorAll('li')];
        },

        remember(event) {
            this.at = Math.max(0, this.rows().indexOf(event.target.closest('li')));
        },

        changed() {
            // After the confirmation has closed and let go of focus.
            setTimeout(() => {
                const rows = this.rows();
                (rows[Math.min(this.at, rows.length - 1)]?.querySelector('a') ?? this.$root).focus();
            }, 100);
        },
    }));
}
