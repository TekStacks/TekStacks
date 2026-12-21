@php
    use App\Install\TlsMode;

    $next = $url.'/install';
@endphp
<x-layouts::install title="Moving to your address">
    <x-slot:head>
        <meta http-equiv="refresh" content="10;url={{ $next }}">
    </x-slot:head>

    <div role="status" class="rounded-lg bg-green-500/10 px-3 py-2 text-sm text-green-700 dark:text-green-400">
        @if ($tls === TlsMode::Proxy)
            The address is saved. TekStacks is restarting behind your proxy on {{ $url }}, which must forward to the port TEKSTACKS_HTTP_PORT sets (8080 unless you changed it).
        @else
            The address is saved. TekStacks is restarting on {{ $url }} with HTTPS, and stops answering on this one.
        @endif
    </div>

    <p class="mt-4 text-sm">This page opens the new address in a few seconds. If it asks for your install token, paste the same one again.</p>
    @if ($tls === TlsMode::Internal)
        <p class="mt-3 text-sm">Your browser warns about the certificate until this computer trusts TekStacks' root certificate. <a class="font-medium text-blue-500 hover:text-blue-600 dark:hover:text-blue-400" href="{{ \App\Support\HelpSite::url('self-hosting/https.html#trust-the-internal-certificate') }}">The self-hosting guide</a> shows how.</p>
    @elseif ($tls === TlsMode::LetsEncrypt)
        <p class="mt-3 text-sm">Getting the certificate can take a minute. If the page does not open, wait and reload it.</p>
    @endif

    <a href="{{ $next }}" class="btn mt-6 w-full bg-gray-900 text-gray-100 hover:bg-gray-800 dark:bg-gray-100 dark:text-gray-800 dark:hover:bg-white">Open {{ $url }}</a>
</x-layouts::install>
