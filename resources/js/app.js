import './bootstrap';
// Before Livewire starts, so its echo-private: listeners find window.Echo.
import './echo';
import { registerPasskeyComponents } from './passkeys';
import './fresh-csrf';
import { registerRackDragAndDrop } from './rack-dnd';
import { registerChunkedUpload } from './chunked-upload';
import { registerVaultComponents } from './vault';
import { registerMarkdownField } from './markdown-editor';
import { registerCrepeField } from './doc-editor';
import { registerCircuitMap } from './circuit-map';
import { registerDocDraft } from './doc-draft';
import { registerDocTree } from './doc-tree';
import { registerOnThisPage } from './on-this-page';
import { registerSpaceList } from './space-list';
import { registerSidebarTip } from './sidebar-tip';
import { registerImageFocus } from './image-focus';
import { reviewFocus } from './review-focus';
import './scanner';

registerSidebarTip();
window.reviewFocus = reviewFocus;

// Theme: system (the default), light or dark. A saved choice lives in this browser; with none saved the page
// follows the operating system, live.
const systemDark = window.matchMedia('(prefers-color-scheme: dark)');
const MODES = { system: 'light', light: 'dark', dark: 'system' };

function applyTheme(mode) {
    const dark = mode === 'dark' || (mode === 'system' && systemDark.matches);
    document.documentElement.classList.toggle('dark', dark);
    document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
}

systemDark.addEventListener('change', () => {
    if (!localStorage.getItem('theme')) {
        applyTheme('system');
    }
});

document.addEventListener('alpine:init', () => {
    registerPasskeyComponents(window.Alpine);
    registerRackDragAndDrop(window.Alpine);
    registerChunkedUpload(window.Alpine);
    registerVaultComponents(window.Alpine);
    registerMarkdownField(window.Alpine);
    registerCrepeField(window.Alpine);
    registerCircuitMap(window.Alpine);
    registerDocDraft(window.Alpine);
    registerDocTree(window.Alpine);
    registerOnThisPage(window.Alpine);
    registerSpaceList(window.Alpine);
    registerImageFocus(window.Alpine);

    window.Alpine.data('themeToggle', () => ({
        mode: localStorage.getItem('theme') ?? 'system',

        next() {
            this.mode = MODES[this.mode];
            this.mode === 'system' ? localStorage.removeItem('theme') : localStorage.setItem('theme', this.mode);
            applyTheme(this.mode);
            document.documentElement.dataset.themeMode = this.mode;
            window.dispatchEvent(new CustomEvent('theme-changed', { detail: this.mode }));
        },

        get label() {
            return { system: 'Theme: system', light: 'Theme: light', dark: 'Theme: dark' }[this.mode];
        },
    }));
});

// Mermaid is loaded only on pages that have a diagram, and runs with its strict security level so a diagram cannot run
// script or load anything.
async function renderDiagrams() {
    // A hidden diagram would be drawn at no size; it waits to be shown.
    const blocks = [...document.querySelectorAll('pre.mermaid:not([data-processed])')].filter((block) => block.offsetParent !== null);
    if (blocks.length === 0) {
        return;
    }

    const { default: mermaid } = await import('mermaid');
    mermaid.initialize({
        startOnLoad: false,
        securityLevel: 'strict',
        theme: document.documentElement.classList.contains('dark') ? 'dark' : 'default',
    });
    await mermaid.run({ nodes: blocks, suppressErrors: true });
}

document.addEventListener('DOMContentLoaded', renderDiagrams);
document.addEventListener('livewire:navigated', renderDiagrams);
window.addEventListener('render-diagrams', renderDiagrams);

// highlight.js is loaded only on pages that have code to highlight.
async function highlightCode() {
    const blocks = document.querySelectorAll('code[data-highlight]:not([data-highlighted])');
    if (blocks.length === 0) {
        return;
    }

    const [{ default: hljs }, powershell, dos, dockerfile] = await Promise.all([
        import('highlight.js/lib/common'),
        import('highlight.js/lib/languages/powershell'),
        import('highlight.js/lib/languages/dos'),
        import('highlight.js/lib/languages/dockerfile'),
        import('highlight.js/styles/github-dark.css'),
    ]);
    hljs.registerLanguage('powershell', powershell.default);
    hljs.registerLanguage('dos', dos.default);
    hljs.registerLanguage('dockerfile', dockerfile.default);
    // Another pass may have finished first while this one loaded.
    blocks.forEach((block) => block.dataset.highlighted || hljs.highlightElement(block));
}

document.addEventListener('DOMContentLoaded', highlightCode);
document.addEventListener('livewire:navigated', highlightCode);

// A Livewire update can replace highlighted code or a drawn diagram with its plain text again.
document.addEventListener('livewire:init', () => {
    window.Livewire.hook('commit', ({ succeed }) => succeed(() => queueMicrotask(() => {
        highlightCode();
        renderDiagrams();
    })));
});
