import { uploadAttachment } from '../attachments.js';

export function registerCrepeField(Alpine) {
    Alpine.data('crepeField', (config) => {
        // Kept out of Alpine's reactive proxy: Crepe owns its own state.
        let editor = null;
        let createDocEditor = null;
        let generation = 0;
        let written = null;
        let range = null;
        let uploads = Promise.resolve();

        return {
            state: config.state,
            ready: false,
            source: false,
            records: { open: false, dialog: false, x: 0, y: 0, term: '', results: [], active: 0, message: '' },
            status: '',
            statusError: false,
            failed: false,
            failure: '',

            async init() {
                try {
                    [{ createDocEditor }] = await Promise.all([
                        import('./crepe.js'),
                        import('@milkdown/crepe/theme/common/style.css'),
                        import('@milkdown/crepe/theme/classic.css'),
                    ]);
                } catch (e) {
                    this.fail();

                    return;
                }
                await this.open();
                this.$watch('state', (value) => {
                    if (!this.source && (value ?? '') !== written) this.open();
                });
            },

            destroy() {
                generation++;
                editor?.destroy();
                editor = null;
            },

            // What it was opened with is what an untouched page saves.
            async open() {
                const run = ++generation;
                const previous = editor;
                editor = null;
                await previous?.destroy();
                if (run !== generation) return;
                this.$refs.host.querySelector('.milkdown')?.remove();
                written = this.state ?? '';
                let created;
                try {
                    created = await createDocEditor({
                        root: this.$refs.host,
                        markdown: written,
                        onChange: (text) => {
                            written = text;
                            this.state = text;
                        },
                        onRecordQuery: (query) => this.recordQuery(query),
                        onRecordKey: (key) => this.recordKey(key),
                        onRecordDialog: () => this.openRecordDialog(),
                        onUpload: (file) => this.upload(file),
                    });
                } catch (e) {
                    if (run === generation) this.fail();

                    return;
                }
                if (run !== generation) {
                    await created.destroy();

                    return;
                }
                created.view().dom.setAttribute('aria-labelledby', config.labelledBy);
                editor = created;
                this.ready = true;
            },

            fail() {
                this.failed = true;
                this.failure = 'The editor could not load. Edit the Markdown source and save as usual, or reload the page to try again.';
                this.source = true;
                this.$nextTick(() => window.dispatchEvent(new CustomEvent('markdown-field-measure')));
            },

            say(message, error = false) {
                this.status = message;
                this.statusError = error;
            },

            // Dropped and pasted files come through Crepe itself.
            async attach(files) {
                await editor?.attach(files);
            },

            // After the ones before it. Null when it was refused.
            upload(file) {
                if (!config.attachments) {
                    this.say('Files cannot be attached here.', true);

                    return Promise.resolve(null);
                }
                const field = { $wire: this.$wire, key: config.key, statePath: config.statePath, ...config.attachments };
                uploads = uploads.then(() => uploadAttachment(field, file, (message, error) => this.say(message, error)));

                return uploads;
            },

            // Coming back, Crepe opens from whatever the source now says.
            toggleSource() {
                if (this.failed) return;
                this.source = !this.source;
                if (this.source) {
                    this.$nextTick(() => window.dispatchEvent(new CustomEvent('markdown-field-measure')));
                } else if ((this.state ?? '') !== written) {
                    this.open();
                }
            },

            placeRecords() {
                const at = editor?.cursorCoords() ?? { left: 16, bottom: 16 };
                const width = Math.min(416, window.innerWidth - 32);
                this.records.x = Math.max(16, Math.min(at.left, window.innerWidth - width - 16));
                this.records.y = Math.max(16, Math.min(at.bottom + 6, window.innerHeight - 380));
            },

            recordQuery(query) {
                if (!query) {
                    if (!this.records.dialog) this.records.open = false;

                    return;
                }
                range = { from: query.from, to: query.to };
                if (!this.records.open || this.records.dialog) {
                    this.records = { open: true, dialog: false, x: 0, y: 0, term: '', results: [], active: 0, message: '' };
                    this.placeRecords();
                }
                this.records.term = query.term;
                this.searchRecordList();
            },

            // Enter with nothing to choose stays the editor's.
            recordKey(key) {
                if (!this.records.open || this.records.dialog) return false;
                const count = this.records.results.length;
                if (key === 'Enter') {
                    if (!count) return false;
                    this.pickRecord(this.records.results[this.records.active]);

                    return true;
                }
                if (count) this.records.active = (this.records.active + (key === 'ArrowDown' ? 1 : -1) + count) % count;

                return true;
            },

            openRecordDialog() {
                if (!editor) return;
                range = null;
                this.records = { open: true, dialog: true, x: 0, y: 0, term: '', results: [], active: 0, message: 'Type a name, tag or title.' };
                this.placeRecords();
                this.$nextTick(() => this.$refs.recordInput?.focus());
            },

            async searchRecordList() {
                const term = this.records.term;
                if (term.trim() === '') {
                    this.records.results = [];
                    this.records.message = 'Type a name, tag or title.';

                    return;
                }
                let results = [];
                try {
                    results = await this.$wire.callSchemaComponentMethod(config.key, 'searchRecords', { term });
                } catch (e) {
                    results = [];
                }
                // A slower answer to an older term is dropped.
                if (term !== this.records.term) return;
                this.records.results = Array.isArray(results) ? results : [];
                this.records.active = 0;
                this.records.message = this.records.results.length ? '' : 'Nothing found by that name.';
            },

            // Tab stays in the search box: it is the dialog's only stop.
            recordKeys(event) {
                const count = this.records.results.length;
                if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                    event.preventDefault();
                    if (count) this.records.active = (this.records.active + (event.key === 'ArrowDown' ? 1 : -1) + count) % count;
                } else if (event.key === 'Enter') {
                    event.preventDefault();
                    if (count) this.pickRecord(this.records.results[this.records.active]);
                } else if (event.key === 'Tab') {
                    event.preventDefault();
                }
            },

            pickRecord(result) {
                this.records.open = false;
                editor?.insertReference(result.insert, range ?? undefined);
                range = null;
            },

            closeRecords(refocus) {
                this.records.open = false;
                range = null;
                if (refocus) editor?.view().focus();
            },
        };
    });
}
