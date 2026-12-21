<?php

namespace App\Http\Controllers\Install;

use App\Install\ConfirmAddress;
use App\Install\InstallStepFailed;
use App\Install\TlsMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;

class InstallAddressController
{
    public const FIELDS = ['url', 'tls'];

    public function store(Request $request, ConfirmAddress $confirm): RedirectResponse|Response
    {
        $input = $request->only(self::FIELDS);

        try {
            $confirm($input);
        } catch (ValidationException $e) {
            // Shared, not passed to the view: each field's error renders beside its field.
            View::share('errors', (new ViewErrorBag)->put('default', $e->validator->errors()));

            return response()->view('install.address', $this->shown($input), 422);
        } catch (InstallStepFailed $e) {
            return response()->view('install.address', [...$this->shown($input), 'error' => $e->getMessage()], 422);
        }

        if ($confirm->restarting) {
            return response()->view('install.moving', ['url' => config('app.url'), 'tls' => TlsMode::from((string) config('install.tls'))]);
        }

        return redirect('/install');
    }

    /**
     * The browser's own port is never proposed: the port the installer is served on is seldom the one HTTPS is.
     *
     * The proxy url is the address to offer once None (behind a proxy) is chosen, which never carries the published
     * HTTPS port.
     *
     * @return array{url: string, proxyUrl: string, tls: TlsMode, proposed: TlsMode}
     */
    public static function proposal(Request $request): array
    {
        $host = strtolower($request->getHost());
        $mode = TlsMode::forHost($host);
        $port = ConfirmAddress::publishedPort();

        return [
            'url' => 'https://'.$host.($port === null || $port === 443 ? '' : ':'.$port),
            'proxyUrl' => 'https://'.$host,
            'tls' => $mode,
            'proposed' => $mode,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{url: string, tls: TlsMode|null, proposed: TlsMode}
     */
    private function shown(array $input): array
    {
        $url = is_string($input['url'] ?? null) ? $input['url'] : '';
        $host = (string) parse_url(str_contains($url, '://') ? $url : 'https://'.$url, PHP_URL_HOST);

        return [
            'url' => $url,
            'tls' => is_string($input['tls'] ?? null) ? TlsMode::tryFrom($input['tls']) : null,
            'proposed' => TlsMode::forHost($host),
        ];
    }
}
