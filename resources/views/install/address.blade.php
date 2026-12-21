@php
    use App\Install\InstallSteps;
    use App\Install\TlsMode;

    $chosen = $tls ?? $proposed;
    $hints = [
        TlsMode::LetsEncrypt->value => 'A free certificate every browser trusts, renewed on its own. Needs a public name that points at this server, with ports 80 and 443 open to the internet.',
        TlsMode::Internal->value => 'For an IP address or a name on your own network, such as .lan, .local or .test. Browsers warn until each computer that opens TekStacks trusts its root certificate.',
        TlsMode::Certificate->value => 'Use a certificate from your company\'s own certificate authority. On Docker, put the certificate (with its chain) at '.TlsMode::CERTIFICATE_FILE.' and its key at '.TlsMode::KEY_FILE.' in the data folder. On your own web server, point its configuration at them.',
        TlsMode::Proxy->value => 'The proxy in front must handle HTTPS: TekStacks serves plain HTTP on the port it was installed on and builds https:// links from the proxy\'s forwarded headers. On Docker, when the proxy holds ports 80 and 443 on this server, remove compose.https.yaml from COMPOSE_FILE in the .env beside compose.yaml, then run docker compose up -d.',
    ];
@endphp
<x-layouts::install title="Install TekStacks">
    <x-install.connected :redis="app(InstallSteps::class)->redisDone()" />

    <h2 class="mt-6 font-semibold text-gray-800 dark:text-gray-100">Your address and HTTPS</h2>
    <p class="mt-1 text-sm">Confirm the address people open TekStacks on and how it gets its HTTPS certificate. TekStacks answers only on this address once it is installed.</p>

    @isset($error)
        <div role="alert" class="mt-4 rounded-lg bg-red-500/10 px-3 py-2 text-sm text-red-700 dark:text-red-400">{{ $error }}</div>
    @endisset

    <form id="address" method="POST" action="/install/address" class="mt-4 space-y-4" data-url="{{ $url }}" @isset($proxyUrl) data-proxy-url="{{ $proxyUrl }}" @endisset>
        @csrf
        <x-field label="Address" name="url" type="url" :value="$url" autocomplete="off" required autofocus hint="https:// and the name or IP address, with a port only when HTTPS is not on 443." />

        <fieldset>
            <legend class="block text-sm font-medium mb-1">HTTPS certificate</legend>
            <div class="space-y-3">
                @foreach (TlsMode::cases() as $mode)
                    <label class="flex items-start gap-2">
                        <input type="radio" name="tls" value="{{ $mode->value }}" @checked($chosen === $mode) class="form-radio mt-0.5 dark:border-gray-500">
                        <span class="text-sm">
                            <span class="font-medium text-gray-800 dark:text-gray-100">{{ $mode->label() }}</span>
                            <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $hints[$mode->value] }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
            @error('tls')
                <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
            @enderror
        </fieldset>

        <x-button>Save the address</x-button>
    </form>

    <script>
        // Behind a proxy the suggested address loses the published HTTPS port, and gets it back for the other modes.
        (() => {
            const form = document.getElementById('address');
            const suggested = form.dataset.url;
            const proxy = form.dataset.proxyUrl;
            const proxyMode = @js(TlsMode::Proxy->value);
            if (proxy === undefined || proxy === suggested) {
                return;
            }
            form.addEventListener('change', (event) => {
                if (event.target.name !== 'tls') {
                    return;
                }
                const address = form.elements.url;
                if (event.target.value === proxyMode && address.value === suggested) {
                    address.value = proxy;
                } else if (event.target.value !== proxyMode && address.value === proxy) {
                    address.value = suggested;
                }
            });
        })();
    </script>
</x-layouts::install>
