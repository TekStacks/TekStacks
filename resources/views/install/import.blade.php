<x-layouts::install title="Start from a TekStacks export">
    <x-install.connected />

    <h2 class="mt-6 font-semibold text-gray-800 dark:text-gray-100">Upload your export</h2>
    <p class="mt-1 text-sm">Choose the zip from <strong>Administration</strong>, <strong>Data export</strong> in the TekStacks it came from, then name your company and the admin who signs in first. TekStacks checks the export and builds the company from it, then shows what came in before the installer closes. Keep this page open until it finishes.</p>

    <div id="import-error" role="alert" @class(['mt-4 rounded-lg bg-red-500/10 px-3 py-2 text-sm text-red-700 dark:text-red-400', 'hidden' => ! isset($error)])>{{ $error ?? '' }}</div>

    @isset($report)
        @include('install.partials.import-report', ['report' => $report])
    @endisset

    <form id="import-form" method="POST" action="/install/import" class="mt-4 space-y-4" data-piece-bytes="{{ \App\Install\ExportUpload::PIECE_BYTES }}" @include('install.partials.upload-failures', ['pieceBytes' => \App\Install\ExportUpload::PIECE_BYTES]) data-max-bytes="{{ app(\App\Install\ExportUpload::class)->maxBytes() }}" data-too-large="The export is larger than the {{ \Illuminate\Support\Number::fileSize(app(\App\Install\ExportUpload::class)->maxBytes(), maxPrecision: 1) }} an import accepts.">
        @csrf
        <div>
            <label for="archive" class="block text-sm font-medium mb-1">Export zip</label>
            <input id="archive" type="file" accept=".zip,application/zip" class="block w-full min-w-0 rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm leading-5 text-gray-800 shadow-xs hover:border-gray-300 dark:border-gray-700/60 dark:bg-gray-900 dark:text-gray-100 dark:hover:border-gray-600 file:mr-3 file:cursor-pointer file:rounded-lg file:border file:border-gray-200 file:bg-white file:px-3 file:py-1 file:text-sm file:font-medium file:text-gray-800 hover:file:border-gray-300 dark:file:border-gray-700/60 dark:file:bg-gray-800 dark:file:text-gray-300 dark:hover:file:border-gray-600" required autofocus>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Up to {{ \Illuminate\Support\Number::fileSize(app(\App\Install\ExportUpload::class)->maxBytes(), maxPrecision: 1) }}.</p>
        </div>
        <x-field label="Company name" name="company" :value="$values['company'] ?? ''" autocomplete="organization" required />
        <x-field label="Your name" name="name" :value="$values['name'] ?? ''" autocomplete="name" required />
        <x-field label="Email" name="email" type="email" :value="$values['email'] ?? ''" autocomplete="email" required />
        <x-field label="Password" name="password" type="password" autocomplete="new-password" required />
        <x-field label="Confirm password" name="password_confirmation" type="password" autocomplete="new-password" required />
        <div>
            <label for="timezone" class="block text-sm font-medium mb-1">Time zone</label>
            <select id="timezone" name="timezone" class="form-select w-full" data-chosen="{{ isset($values['timezone']) ? 'true' : 'false' }}">
                @foreach (timezone_identifiers_list() as $zone)
                    <option value="{{ $zone }}" @selected(($values['timezone'] ?? 'UTC') === $zone)>{{ $zone }}</option>
                @endforeach
            </select>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Times are shown in this zone. You can change it later in Settings.</p>
            @error('timezone')
                <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
            @enderror
        </div>
        <div id="import-progress" class="hidden">
            <div class="h-2 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700">
                <div id="import-bar" class="h-2 bg-blue-500" style="width: 0%"></div>
            </div>
            <p id="import-status" class="mt-1 text-xs text-gray-500 dark:text-gray-400" aria-live="polite"></p>
        </div>
        <x-button id="import-submit">Upload and import</x-button>
    </form>

    @include('install.partials.change-type')

    <script>
        // Start on this browser's time zone, unless the form came back with one chosen.
        (() => {
            const select = document.getElementById('timezone');
            const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
            if (select.dataset.chosen !== 'true' && [...select.options].some((option) => option.value === zone)) {
                select.value = zone;
            }
        })();

        // Each piece stays below the server's request size limit.
        (() => {
            const form = document.getElementById('import-form');
            const input = document.getElementById('archive');
            const error = document.getElementById('import-error');
            const progress = document.getElementById('import-progress');
            const bar = document.getElementById('import-bar');
            const status = document.getElementById('import-status');
            const submit = document.getElementById('import-submit');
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
                    return fail('Choose the export to import.');
                }
                if (file.size > maxBytes) {
                    return fail(form.dataset.tooLarge);
                }

                error.classList.add('hidden');
                submit.disabled = true;
                input.disabled = true;
                progress.classList.remove('hidden');

                for (let offset = 0; offset < file.size || offset === 0; offset += pieceBytes) {
                    let response;
                    try {
                        response = await fetch('/install/import/piece?offset=' + offset, {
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

                status.textContent = 'Importing. This can take a few minutes; keep this page open.';
                uploaded = true;
                form.submit();
            });
        })();
    </script>
</x-layouts::install>
