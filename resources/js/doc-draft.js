// A draft of a page saved since editing began is never put back over the newer text: it can only be compared side by
// side or discarded. Drafts outlive signing out and a week of not being touched. Storage can be missing or full: then
// nothing is kept.
import { diffLines } from 'diff';

const WEEK = 7 * 86400000;

const fields = (data) => ({
    title: data?.title ?? '',
    body: data?.body ?? '',
    parent_id: data?.parent_id ?? null,
    sort: Number(data?.sort ?? 0) || 0,
});

const json = (data) => JSON.stringify(fields(data));

export function registerDocDraft(Alpine) {
    // config: { key, base: when the page was saved as editing began (null for a new page), timezone: the company's }
    Alpine.data('docDraft', (config) => ({
        draft: null,
        stale: false,
        comparing: null,
        last: null,
        initial: null,
        timer: null,

        init() {
            this.initial = json(this.$wire.data);
            try {
                const kept = JSON.parse(localStorage.getItem(config.key) ?? 'null');
                if (kept && Date.now() - kept.at < WEEK && (kept.title || kept.body) && !(config.base !== null && json(kept) === this.initial)) {
                    this.draft = kept;
                    this.stale = config.base !== null && kept.base !== config.base;
                } else {
                    localStorage.removeItem(config.key);
                }
            } catch (e) {}
            this.timer = setInterval(() => this.keep(), 2000);
        },

        destroy() {
            clearInterval(this.timer);
        },

        keep() {
            // Until the offered draft is restored or discarded, the form must not replace it.
            if (this.draft) {
                return;
            }
            const page = json(this.$wire.data);
            if (page === this.last) {
                return;
            }
            this.last = page;
            const value = fields(this.$wire.data);
            try {
                (!value.title && !value.body) || (config.base !== null && page === this.initial)
                    ? localStorage.removeItem(config.key)
                    : localStorage.setItem(config.key, JSON.stringify({ ...value, base: config.base, at: Date.now() }));
            } catch (e) {}
        },

        restore() {
            this.$wire.restoreDraft(this.draft);
            this.draft = null;
            this.comparing = null;
        },

        discard() {
            this.draft = null;
            this.comparing = null;
            this.last = null;
            try {
                localStorage.removeItem(config.key);
            } catch (e) {}
        },

        forget() {
            clearInterval(this.timer);
            this.discard();
        },

        get when() {
            if (!this.draft) {
                return '';
            }
            const options = { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' };
            try {
                return new Date(this.draft.at).toLocaleString('en-US', { ...options, timeZone: config.timezone });
            } catch (e) {
                return new Date(this.draft.at).toLocaleString('en-US', options);
            }
        },

        async compare() {
            const saved = await this.$wire.savedPage();
            const parts = diffLines(saved.body ?? '', this.draft.body ?? '');
            this.comparing = {
                titles: { draft: this.draft.title, saved: saved.title, differ: this.draft.title !== saved.title },
                draft: parts.filter((p) => !p.removed).map((p) => ({ text: p.value, changed: !!p.added })),
                saved: parts.filter((p) => !p.added).map((p) => ({ text: p.value, changed: !!p.removed })),
                same: parts.every((p) => !p.added && !p.removed),
            };
        },

        async copyDraft() {
            try {
                await navigator.clipboard.writeText(this.draft.body ?? '');
                this.copied = true;
                setTimeout(() => (this.copied = false), 2000);
            } catch (e) {}
        },

        copied: false,
    }));
}
