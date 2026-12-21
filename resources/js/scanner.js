// Every frame stays on the phone. The reader is the browser's own BarcodeDetector where it reads these formats,
// otherwise the zxing-cpp ponyfill, loaded only when the scanner first opens and served from this site, never a CDN.
import wasmUrl from 'zxing-wasm/reader/zxing_reader.wasm?url';
import { usesDeviceCamera } from './device-camera';

const FORMATS = ['code_128', 'code_39', 'code_93', 'codabar', 'itf', 'ean_13', 'ean_8', 'upc_a', 'upc_e', 'qr_code', 'data_matrix', 'pdf417', 'aztec'];

let detectorPromise = null;

async function detector() {
    detectorPromise ??= (async () => {
        if ('BarcodeDetector' in window) {
            const native = await window.BarcodeDetector.getSupportedFormats().catch(() => []);
            if (['code_128', 'qr_code', 'data_matrix'].every((f) => native.includes(f))) {
                return new window.BarcodeDetector({ formats: FORMATS.filter((f) => native.includes(f)) });
            }
        }
        const { BarcodeDetector, prepareZXingModule } = await import('barcode-detector/ponyfill');
        prepareZXingModule({ overrides: { locateFile: (path, prefix) => (path.endsWith('.wasm') ? wasmUrl : prefix + path) } });

        return new BarcodeDetector({ formats: FORMATS });
    })();

    return detectorPromise;
}

function el(tag, attributes = {}, children = []) {
    const node = document.createElement(tag);
    Object.entries(attributes).forEach(([k, v]) => (k === 'text' ? (node.textContent = v) : node.setAttribute(k, v)));
    children.forEach((c) => node.append(c));

    return node;
}

/** @returns {Promise<string|null>} */
export function scan({ title = 'Scan a barcode' } = {}) {
    if (!usesDeviceCamera()) {
        return Promise.resolve(null);
    }

    return new Promise((resolve) => {
        const video = el('video', { playsinline: '', muted: '', autoplay: '', class: 'absolute inset-0 h-full w-full object-cover' });
        const status = el('p', { class: 'text-sm text-white/80', text: 'Starting the camera…', role: 'status' });
        const close = el('button', { type: 'button', class: 'rounded-full bg-black/50 px-4 py-2 text-sm font-medium text-white', text: 'Close' });
        const torch = el('button', { type: 'button', class: 'hidden rounded-full bg-black/50 px-4 py-2 text-sm font-medium text-white', text: 'Light' });
        const photoInput = el('input', { type: 'file', accept: 'image/*', capture: 'environment', class: 'hidden' });
        const photo = el('button', { type: 'button', class: 'rounded-full bg-black/50 px-4 py-2 text-sm font-medium text-white', text: 'Take a photo' });
        const picks = el('div', { class: 'hidden w-full max-w-sm space-y-2' });
        const box = el('div', { class: 'pointer-events-none absolute inset-x-8 top-1/2 h-40 -translate-y-1/2 rounded-2xl border-2 border-white/80 shadow-[0_0_0_9999px_rgba(0,0,0,0.35)]' });
        const crop = document.createElement('canvas');
        const overlay = el('div', { class: 'fixed inset-0 z-[100] bg-black', role: 'dialog', 'aria-modal': 'true', 'aria-label': title }, [
            video,
            box,
            el('div', { class: 'absolute inset-x-0 top-0 flex items-center justify-between gap-3 p-4' }, [
                el('h2', { class: 'text-base font-semibold text-white', text: title }), close,
            ]),
            el('div', { class: 'absolute inset-x-0 bottom-0 flex flex-col items-center gap-3 p-6' }, [picks, status, el('div', { class: 'flex gap-3' }, [torch, photo, photoInput])]),
        ]);

        let stream = null;
        let stopped = false;
        let torchOn = false;
        let timer = null;
        const seen = new Map();

        const finish = (value) => {
            if (stopped) {
                return;
            }
            stopped = true;
            clearTimeout(timer);
            stream?.getTracks().forEach((t) => t.stop());
            overlay.remove();
            document.removeEventListener('keydown', onKey);
            resolve(value);
        };
        const onKey = (e) => e.key === 'Escape' && finish(null);
        document.addEventListener('keydown', onKey);
        close.addEventListener('click', () => finish(null));

        const again = el('button', { type: 'button', class: 'block w-full rounded-lg border border-white/70 px-4 py-3 text-center text-sm font-medium text-white', text: 'Scan again' });
        again.addEventListener('click', () => {
            seen.clear();
            firstHit = 0;
            picks.classList.add('hidden');
            picks.replaceChildren();
            status.textContent = 'Hold the code inside the box.';
            tick();
        });

        const offer = (values) => {
            if (values.length === 1) {
                navigator.vibrate?.(60);
                finish(values[0]);

                return;
            }
            navigator.vibrate?.(60);
            picks.replaceChildren(el('p', { class: 'text-center text-sm text-white', text: 'Which one?' }), ...values.map((v) => {
                const b = el('button', { type: 'button', class: 'block w-full truncate rounded-lg bg-white px-4 py-3 text-left font-mono text-sm text-gray-900', text: v });
                b.addEventListener('click', () => finish(v));

                return b;
            }), again);
            picks.classList.remove('hidden');
            status.textContent = '';
            clearTimeout(timer);
        };

        const read = async (source) => {
            const reader = await detector();
            const codes = await reader.detect(source).catch(() => []);

            return [...new Set(codes.map((c) => (c.rawValue ?? '').trim()).filter(Boolean))];
        };

        // Only what is inside the box is read: a code elsewhere in the frame is ignored.
        // The part of the camera frame under the box. The video fills the screen cropped (object-cover), so the box's
        // screen position is scaled and offset into the frame's own pixels, read at full resolution for small labels.
        const inBox = () => {
            const v = video.getBoundingClientRect();
            const b = box.getBoundingClientRect();
            const scale = Math.max(v.width / video.videoWidth, v.height / video.videoHeight);
            const sx = Math.max(0, (b.left - v.left + (video.videoWidth * scale - v.width) / 2) / scale);
            const sy = Math.max(0, (b.top - v.top + (video.videoHeight * scale - v.height) / 2) / scale);
            const sw = Math.min(video.videoWidth - sx, b.width / scale);
            const sh = Math.min(video.videoHeight - sy, b.height / scale);
            crop.width = Math.round(sw);
            crop.height = Math.round(sh);
            crop.getContext('2d', { willReadFrequently: true }).drawImage(video, sx, sy, sw, sh, 0, 0, crop.width, crop.height);

            return crop;
        };

        let firstHit = 0;
        const tick = async () => {
            if (stopped || !picks.classList.contains('hidden')) {
                return;
            }
            if (video.readyState >= 2 && video.videoWidth) {
                (await read(inBox())).forEach((v) => seen.set(v, true));
                if (seen.size && !firstHit) {
                    firstHit = Date.now();
                }
                if (firstHit && Date.now() - firstHit > 500) {
                    offer([...seen.keys()]);

                    return;
                }
            }
            timer = setTimeout(tick, 100);
        };

        photo.addEventListener('click', () => photoInput.click());
        photoInput.addEventListener('change', async () => {
            const file = photoInput.files?.[0];
            if (!file) {
                return;
            }
            status.textContent = 'Reading the photo…';
            const values = await read(await createImageBitmap(file));
            values.length ? offer(values) : (status.textContent = 'No barcode found in that photo. Try again closer, with the code flat and in focus.');
        });

        torch.addEventListener('click', async () => {
            const track = stream?.getVideoTracks()[0];
            torchOn = !torchOn;
            await track?.applyConstraints({ advanced: [{ torch: torchOn }] }).catch(() => (torchOn = !torchOn));
            torch.textContent = torchOn ? 'Light off' : 'Light';
        });

        document.body.append(overlay);
        detector().catch(() => (status.textContent = 'The barcode reader could not load.'));

        if (!navigator.mediaDevices?.getUserMedia) {
            status.textContent = 'This browser cannot use the camera here. Take a photo instead.';

            return;
        }
        navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 } }, audio: false })
            .then(async (s) => {
                if (stopped) {
                    s.getTracks().forEach((t) => t.stop());

                    return;
                }
                stream = s;
                video.srcObject = s;
                await video.play().catch(() => {});
                const capabilities = s.getVideoTracks()[0]?.getCapabilities?.() ?? {};
                if (capabilities.torch) {
                    torch.classList.remove('hidden');
                }
                status.textContent = 'Hold the code inside the box.';
                tick();
            })
            .catch(() => (status.textContent = 'The camera is blocked or in use. Allow it for this site, or take a photo instead.'));
    });
}

/**
 * Where a scanned value should go from the search box: our own QR label links open (they lead to the equipment for
 * staff), and so do our own search links; anything else, including other websites, is searched for, never opened.
 */
export function destination(value, appHost) {
    try {
        const url = new URL(value);
        const ours = url.protocol === 'https:' && (url.host === appHost || url.host === window.location.host);
        if (ours && (/^\/q\/[A-Za-z0-9]{10}$/.test(url.pathname) || url.pathname === '/lookup')) {
            return url.href;
        }
    } catch {
    }

    return null;
}

window.tekScan = scan;

window.tekScanStart = (options) => {
    try {
        return scan(options).catch((e) => {
            window.alert('Scanner error: ' + (e?.message ?? e));

            return null;
        });
    } catch (e) {
        window.alert('Scanner error: ' + (e?.message ?? e));

        return Promise.resolve(null);
    }
};
window.tekScanDestination = destination;
