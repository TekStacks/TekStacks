// Uploads go in 5 MB pieces so big installers never meet the server's upload limit. The server checks the size and
// quota before the first piece.

export function registerChunkedUpload(Alpine) {
    Alpine.data('chunkedUpload', (config) => ({
        open: false,
        file: null,
        name: '',
        description: '',
        progress: 0,
        busy: false,
        finishingText: null,
        error: null,

        choose(event) {
            this.file = event.target.files[0] ?? event.dataTransfer?.files[0] ?? null;
            this.error = null;
            if (this.file && !config.fileId && !this.name) {
                this.name = this.file.name;
            }
        },

        async post(url, body, json = true) {
            const response = await fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    Accept: 'application/json',
                    ...(json ? { 'Content-Type': 'application/json' } : { 'Content-Type': 'application/octet-stream' }),
                },
                body: json ? JSON.stringify(body) : body,
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) {
                throw new Error(data.errors ? Object.values(data.errors).flat()[0] : (data.message || 'The upload failed. Try again.'));
            }
            return data;
        },

        async upload() {
            if (!this.file || this.busy) {
                return;
            }
            this.busy = true;
            this.error = null;
            this.progress = 0;
            this.finishingText = null;
            try {
                const { token, chunk } = await this.post(config.startUrl, { name: this.file.name, size: this.file.size });
                const base = config.startUrl.replace(/\/$/, '') + '/' + token;
                for (let index = 0, offset = 0; offset < this.file.size; index++, offset += chunk) {
                    await this.post(`${base}/chunks/${index}`, this.file.slice(offset, offset + chunk), false);
                    this.progress = Math.min(100, Math.round(((offset + chunk) / this.file.size) * 100));
                }
                this.finishingText = config.finishing;
                const done = await this.post(`${base}/finish`, { name: this.name || null, description: this.description || null, file: config.fileId, circuit: config.circuit, note: config.fileId ? 'New upload' : null });
                if (done.url) {
                    window.location.href = done.url;
                } else {
                    window.location.reload();
                }
            } catch (e) {
                this.error = e.message;
                this.busy = false;
                this.finishingText = null;
            }
        },
    }));
}
