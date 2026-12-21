import { uploadAttachment } from '../attachments.js';

const DIAGRAM_LABELS = ['Network', 'Process', 'Sequence'];

export function registerMarkdownField(Alpine) {
    Alpine.data('markdownField', (config) => {
        // Kept out of Alpine's reactive proxy: CodeMirror owns its own state.
        let editor = null;
        let uploads = Promise.resolve();
        let uploadCount = 0;

        return {
            state: config.state,
            ready: false,
            status: '',
            statusError: false,
            diagramOpen: false,
            helpOpen: false,
            diagrams: DIAGRAM_LABELS.map((label) => ({ label })),
            context: { open: false, x: 0, y: 0, diagrams: false, flip: false },
            dialog: { open: false, x: 0, y: 0, term: '', results: [], active: 0, message: '' },

            async init() {
                const first = this.$root.querySelector('[data-tool]');
                if (first) first.tabIndex = 0;
                const { createEditor } = await import('./editor.js');
                this.$refs.host.replaceChildren();
                editor = createEditor({
                    parent: this.$refs.host,
                    doc: this.state ?? '',
                    labelledBy: config.labelledBy,
                    placeholder: config.placeholder,
                    onChange: (text) => {
                        this.state = text;
                    },
                    searchRecords: (term) => this.searchRecords(term),
                    onRecordDialog: () => this.openDialog(),
                    onContextMenu: (x, y) => this.openContextMenu(x, y),
                    onFiles: (files, pos) => this.dropFiles(files, pos),
                });
                this.ready = true;
                this.$watch('state', (value) => editor?.setText(value));
            },

            destroy() {
                editor?.destroy();
                editor = null;
            },

            measure() {
                editor?.measure();
            },

            run(name) {
                if (!editor) return;
                this.closeMenus();
                if (name === 'record') return this.openDialog();
                if (name === 'attach') return this.$refs.files?.click();
                if (name === 'help') return this.toggleHelp();
                editor.run(name);
            },

            toolbarKeys(event) {
                const keys = ['ArrowLeft', 'ArrowRight', 'Home', 'End'];
                if (!keys.includes(event.key) || event.target.closest('[role=menu]')) return;
                const buttons = [...this.$root.querySelectorAll('[data-tool]')];
                const index = buttons.indexOf(event.target.closest('[data-tool]'));
                const next = { ArrowLeft: index - 1, ArrowRight: index + 1, Home: 0, End: buttons.length - 1 }[event.key];
                event.preventDefault();
                this.focusTool(buttons[(next + buttons.length) % buttons.length]);
            },

            focusTool(button) {
                this.$root.querySelectorAll('[data-tool]').forEach((b) => (b.tabIndex = b === button ? 0 : -1));
                button?.focus();
            },

            menuKeys(event, menu) {
                const items = [...menu.querySelectorAll('[role=menuitem]')].filter((item) => item.closest('[role=menu]') === menu);
                const index = items.indexOf(document.activeElement);
                const next = { ArrowDown: index + 1, ArrowUp: index - 1, Home: 0, End: items.length - 1 }[event.key];
                if (next === undefined || !items.length) return;
                event.preventDefault();
                event.stopPropagation();
                items[(next + items.length) % items.length].focus();
            },

            firstItem(menu) {
                this.$nextTick(() => menu.querySelector('[role=menuitem]')?.focus());
            },

            closeMenus(refocus = false) {
                const wasOpen = this.diagramOpen || this.helpOpen || this.context.open;
                this.diagramOpen = false;
                this.helpOpen = false;
                this.context.open = false;
                this.context.diagrams = false;
                if (refocus && wasOpen) editor?.focus();
            },

            toggleDiagram() {
                this.diagramOpen = !this.diagramOpen;
                if (this.diagramOpen) this.firstItem(this.$refs.diagramMenu);
            },

            toggleHelp() {
                this.helpOpen = !this.helpOpen;
                if (this.helpOpen) this.firstItem(this.$refs.helpMenu);
            },

            insertDiagram(label) {
                this.closeMenus();
                editor?.insertDiagram(label);
            },

            openContextMenu(x, y) {
                this.dialog.open = false;
                this.context = { open: true, x, y, diagrams: false, flip: false };
                this.$nextTick(() => {
                    const menu = this.$refs.contextMenu;
                    const box = menu.getBoundingClientRect();
                    this.context.x = Math.max(8, Math.min(x, window.innerWidth - box.width - 8));
                    this.context.y = Math.max(8, Math.min(y, window.innerHeight - box.height - 8));
                    this.context.flip = this.context.x + box.width * 2 + 16 > window.innerWidth;
                    menu.querySelector('[role=menuitem]')?.focus();
                });
            },

            openContextDiagrams() {
                this.context.diagrams = true;
                this.firstItem(this.$refs.contextDiagrams);
            },

            closeContextDiagrams() {
                this.context.diagrams = false;
                this.$refs.contextMenu.querySelector('[aria-haspopup=menu]')?.focus();
            },

            async menu(action) {
                this.closeMenus();
                if (!editor) return;
                try {
                    if (action === 'cut' || action === 'copy') {
                        const text = editor.selectedText();
                        if (text) await navigator.clipboard.writeText(text);
                        action === 'cut' ? editor.deleteSelection() : editor.focus();
                    } else if (action === 'paste') {
                        await this.pasteFromClipboard();
                    } else if (action === 'help') {
                        // After this click has finished, or the help menu's own click outside would close it again.
                        setTimeout(() => this.toggleHelp());
                    } else if (action === 'pastePlain') {
                        editor.insertText(await navigator.clipboard.readText());
                    } else {
                        this.run(action);
                    }
                } catch (e) {
                    this.say('The browser did not allow that from the menu. Use Ctrl X, Ctrl C or Ctrl V instead.', true);
                    editor.focus();
                }
            },

            async pasteFromClipboard() {
                if (config.attachments && navigator.clipboard.read) {
                    const items = await navigator.clipboard.read();
                    for (const item of items) {
                        const type = item.types.find((t) => t.startsWith('image/'));
                        if (type) {
                            const blob = await item.getType(type);
                            const file = new File([blob], `pasted.${type.split('/')[1]}`, { type });
                            this.dropFiles([file], editor.view.state.selection.main.head);

                            return;
                        }
                    }
                }
                editor.pasteText(await navigator.clipboard.readText());
            },

            // Names that link back to the record, never an id.
            async searchRecords(term) {
                try {
                    const results = await this.$wire.callSchemaComponentMethod(config.key, 'searchRecords', { term });

                    return Array.isArray(results) ? results : [];
                } catch (e) {
                    return [];
                }
            },

            openDialog() {
                if (!editor) return;
                this.closeMenus();
                const at = editor.cursorCoords();
                const width = Math.min(416, window.innerWidth - 32);
                this.dialog = {
                    open: true,
                    x: Math.max(16, Math.min(at.left, window.innerWidth - width - 16)),
                    y: Math.max(16, Math.min(at.bottom + 6, window.innerHeight - 380)),
                    term: editor.selectedText().trim().slice(0, 120),
                    results: [],
                    active: 0,
                    message: 'Type a name, tag or title.',
                };
                this.$nextTick(() => {
                    this.$refs.dialogInput.focus();
                    this.$refs.dialogInput.select();
                    if (this.dialog.term) this.searchDialog();
                });
            },

            async searchDialog() {
                const term = this.dialog.term;
                if (term.trim() === '') {
                    this.dialog.results = [];
                    this.dialog.message = 'Type a name, tag or title.';

                    return;
                }
                const results = await this.searchRecords(term);
                // A slower answer to an older term is dropped.
                if (term !== this.dialog.term) return;
                this.dialog.results = results;
                this.dialog.active = 0;
                this.dialog.message = results.length ? '' : 'Nothing found by that name.';
            },

            dialogKeys(event) {
                const count = this.dialog.results.length;
                if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                    event.preventDefault();
                    if (count) this.dialog.active = (this.dialog.active + (event.key === 'ArrowDown' ? 1 : -1) + count) % count;
                    this.$nextTick(() => document.getElementById(this.$refs.dialogInput.getAttribute('aria-activedescendant'))?.scrollIntoView({ block: 'nearest' }));
                } else if (event.key === 'Enter') {
                    event.preventDefault();
                    if (count) this.pick(this.dialog.results[this.dialog.active]);
                } else if (event.key === 'Tab') {
                    // A small dialog: the search box is its only stop.
                    event.preventDefault();
                }
            },

            pick(result) {
                this.dialog.open = false;
                editor?.insertReference(result.insert);
            },

            closeDialog(refocus) {
                this.dialog.open = false;
                if (refocus) editor?.focus();
            },

            say(message, error = false) {
                this.status = message;
                this.statusError = error;
            },

            // Returns false when the field takes none.
            dropFiles(files, pos) {
                if (!config.attachments || !editor) {
                    this.say('Files cannot be attached here.', true);

                    return false;
                }
                for (const file of files) {
                    const id = `upload-${++uploadCount}`;
                    editor.beginUpload(id, pos);
                    uploads = uploads.then(() => this.upload(file, id));
                }

                return true;
            },

            uploadAll(files) {
                if (editor) this.dropFiles(files, editor.view.state.selection.main.head);
            },

            upload(file, id) {
                const field = { $wire: this.$wire, key: config.key, statePath: config.statePath, ...config.attachments };

                return uploadAttachment(field, file, (message, error) => this.say(message, error)).then((saved) => {
                    if (!saved) return editor?.finishUpload(id, null);
                    const name = saved.name.replace(/[[\]]/g, '');
                    editor?.finishUpload(id, saved.image ? `![${name}](${saved.url})` : `[${name}](${saved.url})`);
                });
            },
        };
    });
}
