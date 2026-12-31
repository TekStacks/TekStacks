// A heading this many pixels from the top of the screen or less has been reached.
const REACHED = 112;

// Where a link to the heading lands it, with a little room, when that is lower.
const reachedAt = (heading) => Math.max(REACHED, (parseFloat(getComputedStyle(heading).scrollMarginTop) || 0) + 16);

// The page scrolls inside the layout, not in the window.
function scrollerOf(el) {
    for (let parent = el.parentElement; parent; parent = parent.parentElement) {
        if (['auto', 'scroll'].includes(getComputedStyle(parent).overflowY)) {
            return parent;
        }
    }

    return document.documentElement;
}

export function registerOnThisPage(Alpine) {
    Alpine.data('onThisPage', () => ({
        open: false,
        current: null,

        init() {
            this.follow = () => this.update();
            // A scroll event does not bubble; capturing hears the layout's scroller from here.
            document.addEventListener('scroll', this.follow, { capture: true, passive: true });
            window.addEventListener('resize', this.follow);
            window.addEventListener('hashchange', this.follow);
            // The text and the list move without a scroll when the sidebar opens or closes.
            this.reflow = new ResizeObserver(() => {
                this.update();
                this.keepInView();
            });
            this.reflow.observe(this.$root.parentElement);
            this.update();
        },

        destroy() {
            document.removeEventListener('scroll', this.follow, { capture: true });
            window.removeEventListener('resize', this.follow);
            window.removeEventListener('hashchange', this.follow);
            this.reflow.disconnect();
        },

        // The last heading reached is current, or the first before any is. At the end of the page the headings below
        // it can come no higher: then it is the one the address names when that is on screen, or the last.
        update() {
            const links = [...this.$root.querySelectorAll('[data-heading]')];
            const headingOf = (link) => document.getElementById(link.dataset.heading);
            const top = (link) => headingOf(link)?.getBoundingClientRect().top ?? Infinity;
            const reached = (link) => headingOf(link) && top(link) <= reachedAt(headingOf(link));
            const { scrollTop, clientHeight, scrollHeight } = scrollerOf(this.$root);

            let link = links.findLast(reached) ?? links[0];
            if (scrollTop + clientHeight >= scrollHeight - 2) {
                const opened = links.find((each) => each.hash === window.location.hash);
                if (opened && top(opened) >= 0 && top(opened) < window.innerHeight) {
                    link = opened;
                } else if (scrollTop > 0) {
                    link = links.at(-1);
                }
            }

            if (link && link.dataset.heading !== this.current) {
                this.current = link.dataset.heading;
                this.keepInView();
            }
        },

        // Scrolls a list taller than the screen to its current entry, never the page.
        keepInView() {
            const list = this.$refs.list;
            const link = [...list.querySelectorAll('[data-heading]')].find((each) => each.dataset.heading === this.current);
            if (!link) {
                return;
            }
            const above = link.offsetTop - list.scrollTop;
            if (above < 0 || above + link.offsetHeight > list.clientHeight) {
                list.scrollTop = link.offsetTop - list.clientHeight / 2;
            }
        },
    }));
}
