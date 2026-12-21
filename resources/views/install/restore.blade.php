<x-layouts::install title="Restore a backup">
    <x-install.connected />

    <h2 class="mt-6 font-semibold text-gray-800 dark:text-gray-100">Upload your backup</h2>
    <p class="mt-1 text-sm">Choose an archive made by <code>php artisan tekstacks:backup</code>. TekStacks checks it, then replaces this install's database, files and keys with the ones in the archive, and closes the installer. Keep this page open until it finishes.</p>

    <div id="restore-error" role="alert" @class(['mt-4 rounded-lg bg-red-500/10 px-3 py-2 text-sm text-red-700 dark:text-red-400', 'hidden' => ! isset($error)])>{{ $error ?? '' }}</div>

    <form id="restore-form" method="POST" action="/install/restore" class="mt-4 space-y-4" data-piece-bytes="{{ \App\Install\RestoreUpload::PIECE_BYTES }}" @include('install.partials.upload-failures', ['pieceBytes' => \App\Install\RestoreUpload::PIECE_BYTES]) data-max-bytes="{{ \App\Install\RestoreUpload::MAX_BYTES }}">
        @csrf
        <div>
            <label for="archive" class="block text-sm font-medium mb-1">Backup archive</label>
            <input id="archive" type="file" accept=".gz,.tar.gz,application/gzip" class="block w-full min-w-0 rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm leading-5 text-gray-800 shadow-xs hover:border-gray-300 dark:border-gray-700/60 dark:bg-gray-900 dark:text-gray-100 dark:hover:border-gray-600 file:mr-3 file:cursor-pointer file:rounded-lg file:border file:border-gray-200 file:bg-white file:px-3 file:py-1 file:text-sm file:font-medium file:text-gray-800 hover:file:border-gray-300 dark:file:border-gray-700/60 dark:file:bg-gray-800 dark:file:text-gray-300 dark:hover:file:border-gray-600" required autofocus>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Up to 2 GB. For a larger archive, copy it to the server and run <code>php artisan tekstacks:restore</code> there.</p>
        </div>
        <div id="restore-progress" class="hidden">
            <div class="h-2 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700">
                <div id="restore-bar" class="h-2 bg-blue-500" style="width: 0%"></div>
            </div>
            <p id="restore-status" class="mt-1 text-xs text-gray-500 dark:text-gray-400" aria-live="polite"></p>
        </div>
        <x-button id="restore-submit">Upload and restore</x-button>
    </form>

    @include('install.partials.change-type')

    <script>
        // Sends the archive in pieces, each below the server's request size limit, then asks for the restore.
        (() => {
            const form = document.getElementById('restore-form');
            const input = document.getElementById('archive');
            const error = document.getElementById('restore-error');
            const progress = document.getElementById('restore-progress');
            const bar = document.getElementById('restore-bar');
            const status = document.getElementById('restore-status');
            const submit = document.getElementById('restore-submit');
            const csrf = form.querySelector('input[name="_token"]').value;
            const pieceBytes = Number(form.dataset.pieceBytes);
            const maxBytes = Number(form.dataset.maxBytes);
            let uploaded = false;

            const fail = (message) => {
                error.textContent = message;
                error.classList.remove('hidden');
                progress.classList.add('hidden');
                status.textContent = '';
                bar.style.width = '0%';
                submit.disabled = false;
                input.disabled = false;
            };

            form.addEventListener('submit', async (event) => {
                if (uploaded) {
                    return;
                }
                event.preventDefault();
                const file = input.files[0];
                if (!file) {
                    return fail('Choose the archive to restore.');
                }
                if (file.size > maxBytes) {
                    return fail('The archive is larger than 2 GB. Copy it to the server and run php artisan tekstacks:restore there instead.');
                }

                error.classList.add('hidden');
                submit.disabled = true;
                input.disabled = true;
                progress.classList.remove('hidden');

                for (let offset = 0; offset < file.size || offset === 0; offset += pieceBytes) {
                    let response;
                    try {
                        response = await fetch('/install/restore/piece?offset=' + offset, {
                            method: 'POST',
                            headers: { 'X-CSRF-TOKEN': csrf, 'Content-Type': 'application/octet-stream', 'Accept': 'application/json' },
                            body: file.slice(offset, offset + pieceBytes),
                            credentials: 'same-origin',
                        });
                    } catch {
                        return fail('The upload stopped: the server could not be reached. Check the connection and try again.');
                    }
                    if (response.status === 413) {
                        return fail(form.dataset.tooLargePiece);
                    }
                    if (response.status === 419 || response.redirected) {
                        return fail(form.dataset.expired);
                    }
                    if (response.status >= 500) {
                        return fail(form.dataset.serverError);
                    }
                    const body = await response.json().catch(() => null);
                    if (!response.ok || body === null) {
                        return fail(body?.message ?? 'The upload stopped. Reload the page and try again.');
                    }
                    const percent = file.size === 0 ? 100 : Math.round((body.received / file.size) * 100);
                    bar.style.width = percent + '%';
                    status.textContent = 'Uploaded ' + percent + '%';
                    if (file.size === 0) {
                        break;
                    }
                }

                status.textContent = 'Restoring. This can take a few minutes; keep this page open.';
                uploaded = true;
                form.submit();
            });
        })();
    </script>
</x-layouts::install>
