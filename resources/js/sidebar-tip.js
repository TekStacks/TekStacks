// One element on the body, fixed to the viewport, so the rail's scrolling box cannot clip it and a sidebar redraw does
// not drop it.
const DESKTOP = '(min-width: 1024px)';
const GAP = 8;
const EDGE = 16;

export function registerSidebarTip(doc = document, win = window) {
    let tip = null;
    let name = null;

    const label = () => {
        if (!tip || !tip.isConnected) {
            tip = doc.createElement('div');
            tip.dataset.sidebarTipLabel = '';
            tip.setAttribute('aria-hidden', 'true');
            tip.className =
                'pointer-events-none fixed z-50 -translate-y-1/2 whitespace-nowrap rounded-md bg-gray-800 px-2 py-1 text-xs font-medium text-white shadow-md dark:bg-gray-700 dark:text-gray-100';
            const arrow = doc.createElement('span');
            arrow.dataset.sidebarTipArrow = '';
            arrow.className = 'absolute -left-1 top-1/2 size-2 -translate-y-1/2 rotate-45 bg-gray-800 dark:bg-gray-700';
            name = doc.createElement('span');
            name.className = 'relative';
            tip.append(arrow, name);
            tip.hidden = true;
            doc.body.append(tip);
        }

        return tip;
    };

    const collapsed = () => !doc.body.classList.contains('sidebar-expanded') && win.matchMedia(DESKTOP).matches;

    const hide = () => {
        if (tip) {
            tip.hidden = true;
        }
    };

    const show = (item) => {
        const rail = item.closest('#sidebar');
        if (!rail || !collapsed()) {
            return hide();
        }

        const box = item.getBoundingClientRect();
        const middle = Math.min(Math.max(box.top + box.height / 2, EDGE), win.innerHeight - EDGE);
        const el = label();
        name.textContent = item.dataset.sidebarTip;
        el.style.left = `${box.right + GAP}px`;
        el.style.top = `${middle}px`;
        el.hidden = false;
    };

    const itemOf = (node) => (node instanceof Element ? node.closest('#sidebar [data-sidebar-tip]') : null);

    doc.addEventListener('mouseover', (event) => {
        const item = itemOf(event.target);
        if (item) {
            show(item);
        }
    });
    doc.addEventListener('mouseout', (event) => {
        const item = itemOf(event.target);
        if (item && !item.contains(event.relatedTarget)) {
            hide();
        }
    });
    doc.addEventListener('focusin', (event) => {
        const item = itemOf(event.target);
        item ? show(item) : hide();
    });
    doc.addEventListener('focusout', (event) => {
        const item = itemOf(event.target);
        if (item && !item.contains(event.relatedTarget)) {
            hide();
        }
    });
    doc.addEventListener('click', hide);
    doc.addEventListener('scroll', hide, true);
}
