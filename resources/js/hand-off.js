// Nothing here touches a session: posts carry the link's own cookie and the X-Hand-Off header, which a form on another
// site cannot send.
import { scan } from './scanner';

const root = document.getElementById('hand-off');

if (root) {
    const status = root.querySelector('[data-status]');
    const error = root.querySelector('[data-error]');
    const thumbs = root.querySelector('[data-thumbs]');
    let busy = false;

    const say = (text) => (status.textContent = text);
    const fail = (text) => {
        error.textContent = text;
        error.classList.toggle('hidden', !text);
    };

    const post = async (url, body) => {
        const response = await fetch(url, { method: 'POST', body, headers: { 'X-Hand-Off': '1', Accept: 'application/json' }, credentials: 'same-origin' });
        const data = await response.json().catch(() => ({}));
        if (response.status === 410 || response.status === 409) {
            finish(data.message || 'This link has ended.');
        }
        if (!response.ok) {
            const first = data.errors ? Object.values(data.errors)[0]?.[0] : null;
            throw new Error(first || data.message || 'That did not go through. Try again.');
        }

        return data;
    };

    const finish = (message) => {
        root.classList.add('hidden');
        const finished = document.querySelector('[data-finished]');
        if (message) {
            finished.querySelector('h1').textContent = message;
            finished.querySelector('p').textContent = 'Start again from your computer if you need more.';
        }
        finished.classList.remove('hidden');
    };

    // Shrunk on the phone so photos send quickly over a mobile connection.
    const shrink = async (file) => {
        try {
            const bitmap = await createImageBitmap(file);
            const scale = Math.min(1, 2400 / Math.max(bitmap.width, bitmap.height));
            const canvas = document.createElement('canvas');
            canvas.width = Math.round(bitmap.width * scale);
            canvas.height = Math.round(bitmap.height * scale);
            canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
            const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.9));

            return blob ? new File([blob], 'photo.jpg', { type: 'image/jpeg' }) : file;
        } catch {
            return file;
        }
    };

    let sent = 0;
    const sendPhotos = async (files) => {
        if (busy || !files.length) {
            return;
        }
        busy = true;
        fail('');
        for (const [i, original] of [...files].entries()) {
            say(files.length > 1 ? `Sending photo ${i + 1} of ${files.length}…` : 'Sending the photo…');
            const thumb = document.createElement('img');
            thumb.src = URL.createObjectURL(original);
            thumb.alt = '';
            thumb.className = 'aspect-square w-full rounded-lg object-cover opacity-40 transition-opacity';
            thumbs.prepend(thumb);
            try {
                const body = new FormData();
                body.append('photo', await shrink(original));
                const data = await post(root.dataset.photos, body);
                sent = data.photos ?? sent + 1;
                thumb.classList.remove('opacity-40');
                navigator.vibrate?.(40);
            } catch (e) {
                thumb.remove();
                fail(e.message);
            }
        }
        if (root.dataset.kind === 'image') {
            say(sent === 0 ? 'No image sent yet.' : 'Image sent. Take another to replace it, or tap Done.');
        } else {
            say(sent === 0 ? 'No photos sent yet.' : `${sent} ${sent === 1 ? 'photo' : 'photos'} sent. Take another, or tap Done.`);
        }
        busy = false;
    };

    root.querySelectorAll('[data-photo-input]').forEach((input) => input.addEventListener('change', async () => {
        await sendPhotos(input.files ?? []);
        input.value = '';
    }));

    const scanButton = root.querySelector('[data-scan]');
    scanButton?.addEventListener('click', async () => {
        if (busy) {
            return;
        }
        fail('');
        const value = await scan({ title: document.title }).catch((e) => {
            fail('Scanner error: ' + (e?.message ?? e));

            return null;
        });
        if (!value) {
            return;
        }
        busy = true;
        say('Sending…');
        try {
            const body = new FormData();
            body.append('value', value);
            await post(root.dataset.scans, body);
            navigator.vibrate?.(40);
            say(`Sent ${value} to ${root.dataset.field} on your computer.`);
            root.querySelector('[data-scan-label]').textContent = 'Scan again';
        } catch (e) {
            say('Nothing sent.');
            fail(e.message);
        }
        busy = false;
    });

    root.querySelector('[data-done]').addEventListener('click', async () => {
        await post(root.dataset.done, new FormData()).catch(() => null);
        finish();
    });
}
