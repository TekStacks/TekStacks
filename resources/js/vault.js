// The server returns a secret part only when asked, never in the page.
import { diffLines } from 'diff';
import { credentialJson, dismissed, passkeysSupported, requestOptions } from './passkeys';

const SHOWN_FOR = 30000;

// A secret part hides again after 30 seconds. When the server first wants the person to confirm it is them,
// vaultConfirm asks for the password or a passkey, then the request runs again. A vault mode that seals in the browser
// registers the Alpine store vaultKey, whose sealed(value) and open(value, recordId) turn what the server hands back
// into the value.

export function registerVaultComponents(Alpine) {
    // owner: the Livewire component whose request needs the check, so only its dialog opens.
    Alpine.store('vaultConfirm', { open: false, retry: null, owner: null });

    const ask = (retry, owner) => {
        const store = Alpine.store('vaultConfirm');
        [store.retry, store.owner, store.open] = [retry, owner, true];
    };

    Alpine.data('vaultSecret', ($wire, secret, part, version = null) => ({
        value: null,
        busy: false,
        copied: false,
        timer: null,
        error: null,

        async fetch(purpose) {
            this.error = null;
            const result = await $wire.reveal(secret, part, purpose, version);
            if (result?.confirm) {
                ask(() => (purpose === 'copied' ? this.copy() : this.show()), $wire.$id);
                return null;
            }
            if (result?.error) {
                this.error = result.error;
                return null;
            }
            const value = result?.value ?? null;
            const sealed = Alpine.store('vaultKey');
            if (value !== null && sealed?.sealed?.(value)) {
                try {
                    return JSON.parse(await sealed.open(value, secret))[part] ?? '';
                } catch (error) {
                    this.error = error.message ?? 'This browser cannot open it.';
                    return null;
                }
            }
            return value;
        },

        async show() {
            if (this.value !== null) {
                this.hide();
                return;
            }
            this.busy = true;
            try {
                const value = await this.fetch('shown');
                if (value !== null) {
                    this.value = value;
                    clearTimeout(this.timer);
                    this.timer = setTimeout(() => this.hide(), SHOWN_FOR);
                }
            } finally {
                this.busy = false;
            }
        },

        async copy() {
            this.busy = true;
            try {
                const value = this.value ?? (await this.fetch('copied'));
                if (value !== null) {
                    await navigator.clipboard.writeText(value);
                    this.copied = true;
                    setTimeout(() => (this.copied = false), 1500);
                }
            } finally {
                this.busy = false;
            }
        },

        hide() {
            this.value = null;
            clearTimeout(this.timer);
        },
    }));

    Alpine.data('vaultConfirm', ($wire, { passkeys }) => ({
        password: '',
        busy: false,
        error: null,
        passkeys: passkeys && passkeysSupported(),

        get open() {
            const store = Alpine.store('vaultConfirm');
            return store.open && store.owner === $wire.$id;
        },

        close() {
            const store = Alpine.store('vaultConfirm');
            store.open = false;
            store.retry = null;
            this.password = '';
            this.error = null;
        },

        done() {
            const retry = Alpine.store('vaultConfirm').retry;
            this.close();
            retry?.();
        },

        async withPassword() {
            this.busy = true;
            this.error = null;
            try {
                const result = await $wire.confirmVaultPassword(this.password);
                result?.ok ? this.done() : (this.error = result?.error ?? 'That did not work. Try again.');
            } finally {
                this.busy = false;
            }
        },

        async withPasskey() {
            this.busy = true;
            this.error = null;
            try {
                const options = await $wire.passkeyStepUpOptions();
                const credential = await navigator.credentials.get({ publicKey: requestOptions(options) });
                const result = await $wire.confirmVaultPasskey(credentialJson(credential));
                result?.ok ? this.done() : (this.error = result?.error ?? 'That passkey could not be used.');
            } catch (error) {
                if (!dismissed(error)) {
                    this.error = 'That passkey could not be used. Try again.';
                }
            } finally {
                this.busy = false;
            }
        },
    }));

    // order: the copies' ids, newest first, so a comparison always reads older to newer.
    Alpine.data('vaultConfigs', ($wire, order = []) => ({
        picked: [],
        title: null,
        text: null,
        lines: null,
        error: null,

        async read(copy, retry) {
            this.error = null;
            const result = await $wire.readCopy(copy);
            if (result?.confirm) {
                ask(retry, $wire.$id);
                return null;
            }
            if (result?.error) {
                this.error = result.error;
                return null;
            }
            const value = result?.value ?? null;
            const sealed = Alpine.store('vaultKey');
            if (value !== null && sealed?.sealed?.(value)) {
                try {
                    return await sealed.open(value, copy);
                } catch (error) {
                    this.error = error.message ?? 'This browser cannot open it.';
                    return null;
                }
            }
            return value;
        },

        async view(copy, when) {
            const text = await this.read(copy, () => this.view(copy, when));
            if (text !== null) {
                [this.title, this.text, this.lines] = [`Copy from ${when}`, text, null];
            }
        },

        async download(copy, name) {
            const text = await this.read(copy, () => this.download(copy, name));
            if (text === null) {
                return;
            }
            const link = document.createElement('a');
            link.href = URL.createObjectURL(new Blob([text], { type: 'text/plain' }));
            link.download = name;
            link.click();
            URL.revokeObjectURL(link.href);
        },

        async compare() {
            const [newer, older] = [...this.picked].sort((x, y) => order.indexOf(x) - order.indexOf(y));
            const a = await this.read(older, () => this.compare());
            const b = a === null ? null : await this.read(newer, () => this.compare());
            if (a === null || b === null) {
                return;
            }
            const lines = [];
            for (const part of diffLines(a, b)) {
                for (const text of part.value.replace(/\n$/, '').split('\n')) {
                    lines.push({ text, added: part.added, removed: part.removed });
                }
            }
            [this.title, this.text, this.lines] = ['What changed between the two copies', null, lines];
        },

        close() {
            [this.title, this.text, this.lines] = [null, null, null];
        },
    }));
}
