// A dismissed prompt (AbortError, NotAllowedError) is not an error.

const b64urlToBuffer = (value) => {
    const base64 = value.replace(/-/g, '+').replace(/_/g, '/').padEnd(Math.ceil(value.length / 4) * 4, '=');
    return Uint8Array.from(atob(base64), (c) => c.charCodeAt(0)).buffer;
};

const bufferToB64url = (buffer) => btoa(String.fromCharCode(...new Uint8Array(buffer)))
    .replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');

export const passkeysSupported = () => typeof window.PublicKeyCredential === 'function'
    && typeof navigator.credentials?.get === 'function'
    && window.isSecureContext !== false;

function creationOptions(json) {
    if (typeof PublicKeyCredential.parseCreationOptionsFromJSON === 'function') {
        return PublicKeyCredential.parseCreationOptionsFromJSON(json);
    }
    return {
        ...json,
        challenge: b64urlToBuffer(json.challenge),
        user: { ...json.user, id: b64urlToBuffer(json.user.id) },
        excludeCredentials: (json.excludeCredentials ?? []).map((c) => ({ ...c, id: b64urlToBuffer(c.id) })),
    };
}

export function requestOptions(json) {
    if (typeof PublicKeyCredential.parseRequestOptionsFromJSON === 'function') {
        return PublicKeyCredential.parseRequestOptionsFromJSON(json);
    }
    return {
        ...json,
        challenge: b64urlToBuffer(json.challenge),
        allowCredentials: (json.allowCredentials ?? []).map((c) => ({ ...c, id: b64urlToBuffer(c.id) })),
    };
}

export function credentialJson(credential) {
    try {
        if (typeof credential.toJSON === 'function') {
            return credential.toJSON();
        }
    } catch {
        // Some password managers return objects whose toJSON throws; build it by hand.
    }
    const r = credential.response;
    const response = { clientDataJSON: bufferToB64url(r.clientDataJSON) };
    if (r.attestationObject) {
        response.attestationObject = bufferToB64url(r.attestationObject);
        response.transports = typeof r.getTransports === 'function' ? r.getTransports() : [];
    }
    if (r.authenticatorData) {
        response.authenticatorData = bufferToB64url(r.authenticatorData);
        response.signature = bufferToB64url(r.signature);
        response.userHandle = r.userHandle ? bufferToB64url(r.userHandle) : null;
    }
    return {
        id: credential.id,
        rawId: bufferToB64url(credential.rawId),
        type: credential.type,
        authenticatorAttachment: credential.authenticatorAttachment ?? null,
        clientExtensionResults: credential.getClientExtensionResults?.() ?? {},
        response,
    };
}

export const dismissed = (error) => ['AbortError', 'NotAllowedError'].includes(error?.name);
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

export function registerPasskeyComponents(Alpine) {
    Alpine.data('passkeySignIn', ({ optionsUrl, signInUrl, messages, handoff = false, bind = null }) => ({
        supported: passkeysSupported(),
        busy: false,
        error: null,
        controller: null,

        async init() {
            if (!this.supported || typeof PublicKeyCredential.isConditionalMediationAvailable !== 'function') {
                return;
            }
            if (await PublicKeyCredential.isConditionalMediationAvailable()) {
                this.run('conditional');
            }
        },

        signIn() {
            this.run('modal');
        },

        async run(mediation) {
            this.controller?.abort();
            this.controller = new AbortController();
            if (mediation === 'modal') {
                this.busy = true;
                this.error = null;
            }
            try {
                const { options } = await (await fetch(optionsUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' } })).json();
                const credential = await navigator.credentials.get({
                    publicKey: requestOptions(options),
                    signal: this.controller.signal,
                    ...(mediation === 'conditional' ? { mediation: 'conditional' } : {}),
                });
                const response = await fetch(signInUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
                    body: JSON.stringify({ credential: credentialJson(credential), handoff, bind }),
                });
                const body = await response.json();
                if (response.ok && body.redirect) {
                    window.location.assign(body.redirect);
                    return;
                }
                this.error = body.errors?.credential?.[0] ?? body.message ?? messages.failed;
            } catch (error) {
                if (!dismissed(error)) {
                    this.error = messages.failed;
                }
            } finally {
                this.busy = false;
            }
        },
    }));

    Alpine.data('passkeyRegister', ($wire, { messages }) => ({
        supported: passkeysSupported(),
        options: null,
        busy: false,
        error: null,

        async prepare() {
            this.error = null;
            this.options = await $wire.passkeyRegistrationOptions();
        },

        async create(name) {
            if (!this.options) {
                await this.prepare();
            }
            this.busy = true;
            try {
                const credential = await navigator.credentials.create({ publicKey: creationOptions(this.options) });
                await $wire.registerPasskey(name, credentialJson(credential));
            } catch (error) {
                this.error = dismissed(error) ? messages.cancelled : messages.failed;
            } finally {
                this.options = null;
                this.busy = false;
            }
        },
    }));

    Alpine.data('passkeyStepUp', ($wire, { messages }) => ({
        supported: passkeysSupported(),
        busy: false,
        error: null,

        async confirm() {
            this.busy = true;
            this.error = null;
            try {
                const options = await $wire.passkeyStepUpOptions();
                const credential = await navigator.credentials.get({ publicKey: requestOptions(options) });
                await $wire.confirmWithPasskey(credentialJson(credential));
            } catch (error) {
                if (!dismissed(error)) {
                    this.error = messages.failed;
                }
            } finally {
                this.busy = false;
            }
        },
    }));
}
