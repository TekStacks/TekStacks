// Pages left open past the session lifetime keep working: the CSRF token is refreshed when the tab comes back into
// view, and a form posted from an old page waits for a fresh one first. A Livewire request that still meets a 419 shows
// a notice instead of the browser's confirm box.

const tokenUrl = '/session/token';
const loadedAt = Date.now();
let lastAsked = 0;

function lifetimeMinutes() {
    return Number(document.querySelector('meta[name="session-lifetime"]')?.content) || 120;
}

function writeToken(token) {
    document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', token);
    document.querySelectorAll('input[name="_token"]').forEach((input) => { input.value = token; });
    if (window.livewireScriptConfig) {
        window.livewireScriptConfig.csrf = token;
    }
}

async function refresh() {
    lastAsked = Date.now();
    try {
        const response = await fetch(tokenUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' });
        if (response.ok) {
            writeToken((await response.json()).token);
        }
    } catch {
        // Offline or blocked: the form still posts, and the server explains if it has expired.
    }
}

function maybeRefresh() {
    if (document.visibilityState === 'visible' && Date.now() - lastAsked > 60_000) {
        refresh();
    }
}

document.addEventListener('visibilitychange', maybeRefresh);
window.addEventListener('focus', maybeRefresh);

document.addEventListener('submit', async (event) => {
    const form = event.target;
    const old = Date.now() - loadedAt > Math.max(1, lifetimeMinutes() - 5) * 60_000;
    if (!(form instanceof HTMLFormElement) || form.method.toLowerCase() !== 'post' || !old || form.dataset.csrfRefreshed) {
        return;
    }
    event.preventDefault();
    event.stopImmediatePropagation();
    form.dataset.csrfRefreshed = '1';
    await refresh();
    form.requestSubmit(event.submitter ?? undefined);
}, true);

document.addEventListener('livewire:init', () => {
    window.Livewire.hook('request', ({ fail }) => {
        fail(({ status, preventDefault }) => {
            const notice = document.getElementById('page-expired-notice');
            if (status !== 419 || !notice) {
                return;
            }
            preventDefault();
            notice.hidden = false;
            notice.querySelector('[data-reload]').onclick = () => window.location.reload();
            notice.querySelector('[data-dismiss]').onclick = () => { notice.hidden = true; };
        });
    });
});
