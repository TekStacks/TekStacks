// After an action on the import review page, moves focus to the control named, or to the rows section when that
// control is gone. Unless the move is forced, it happens only when focus was lost, and a field still on the page takes
// focus back only when it asked for it, so someone who has tabbed on stays where they are.
export function reviewFocus(section, { id, force }, doc = document, win = window, shown = (el) => el.offsetParent !== null) {
    const lost = !doc.activeElement || doc.activeElement === doc.body;
    const target = [...doc.querySelectorAll('[data-focus]')].find((el) => el.dataset.focus === id && shown(el));
    if (!force && (!lost || (target && id.startsWith('field-') && win.reviewRefocus !== id))) {
        return null;
    }
    win.reviewRefocus = null;
    const next = target ?? section;
    next.focus();
    if (force && target) {
        target.scrollIntoView({ block: 'center' });
    }

    return next;
}
