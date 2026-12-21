<?php

namespace App\Http\Controllers\Assets;

use App\Audit\Audit;
use App\Branding\CompanyLogo;
use App\Http\Middleware\ResolveTenant;
use App\Models\Asset;
use App\Models\AssetShareCode;
use App\Models\Organization;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\Assets\FoundDeviceReported;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * An equipment's QR label. The printed address is on app.tekstacks.com, which never
 * changes; it sends the phone to the company's current host, where sign in sessions live. There, staff who are signed
 * in open the equipment, and anyone else sees the scan page: I found this device, a staff sign in link, and the
 * details the company chose when its public view is on. Disposed or deleted equipment is a plain 404 on
 * app.tekstacks.com, for everyone.
 */
class QrCodeController
{
    /** Default fields on the public view, and the ones a company may choose. */
    public const FIELDS = ['make' => 'Make', 'model' => 'Model', 'asset_tag' => 'Asset tag', 'serial_number' => 'Serial number'];

    public const DEFAULT_FIELDS = ['make', 'model', 'asset_tag'];

    /** The page's message with details on, filled in to start and editable. {company} and {device} are filled per equipment. */
    public const DEFAULT_MESSAGE = 'Leave your details below and we will send them to {company}. Someone from their team will contact you to arrange getting this {device} back.';

    /**
     * The reward line's starting wording: turning it on says the company will pay one; the amount is theirs.
     * {device} becomes the equipment's type.
     */
    public const DEFAULT_REWARD = 'The owner of this {device} is willing to pay a reward if it is returned to their main office.';

    public function platform(string $code): RedirectResponse
    {
        $asset = AssetShareCode::resolve($code) ?? abort(404);

        return redirect()->away($asset->tenant->url('/q/'.$code));
    }

    public function show(Request $request, string $code): Response
    {
        $asset = $this->asset($code);

        if (($user = $request->user()) instanceof User && $user->can('view', $asset)) {
            if ((int) $asset->organization_id !== (int) app(Tenancy::class)->organization()->getKey() && $asset->tenant->managesClients()) {
                $request->session()->put(ResolveTenant::SESSION_KEY, $asset->organization_id);
            }

            return redirect()->route('assets.show', $asset);
        }

        $asset->loadMissing(['manufacturer', 'statusLabel', 'type']);
        $values = ['make' => $asset->manufacturer?->name, 'model' => $asset->model, 'asset_tag' => $asset->asset_tag, 'serial_number' => $asset->serial_number];
        $sent = (bool) $request->session()->get('qr.sent') || $request->hasCookie(self::reportedCookie($code));

        return self::page($asset->tenant, $asset->organization?->name ?? $asset->tenant->name, self::settings($asset->tenant, $asset->organization), $values, $code, self::isLost($asset), $sent, noun: self::noun($asset));
    }

    /**
     * Settings, Found equipment, Preview: the guest page itself for a made up laptop, with the tab's choices as they
     * stand (saved or not), shown in a frame. Nothing on it submits.
     */
    public function preview(Request $request): Response
    {
        $tenancy = app(Tenancy::class);
        $settings = [
            'found_reports' => $request->boolean('reports', true),
            'recipients' => [],
            'public_view' => $request->boolean('public'),
            'fields' => array_values(array_intersect((array) $request->query('fields', self::DEFAULT_FIELDS), array_keys(self::FIELDS))),
            'message' => filled($request->query('message')) ? mb_substr(trim((string) $request->query('message')), 0, 300) : self::DEFAULT_MESSAGE,
            'contact' => filled($request->query('contact')) ? mb_substr(trim((string) $request->query('contact')), 0, 120) : null,
            'reward' => $request->boolean('reward'),
            'reward_text' => filled($request->query('reward_text')) ? mb_substr(trim((string) $request->query('reward_text')), 0, 200) : self::DEFAULT_REWARD,
        ];
        $owner = $tenancy->viewingAllOrganizations() ? $tenancy->tenant()->name : $tenancy->organization()->name;

        return self::page($tenancy->tenant(), $owner, $settings, self::SAMPLE, null, false, false, preview: true, noun: 'laptop');
    }

    /** A made up laptop for the preview. */
    public const SAMPLE = ['make' => 'Dell', 'model' => 'Latitude 5440', 'asset_tag' => 'IT-0042', 'serial_number' => '7XK2M93'];

    /** What to call it on the page: "laptop", "phone", "network device"; "device" for Other or no type. */
    private static function noun(Asset $asset): string
    {
        return ! $asset->type || $asset->type->key === 'other' ? 'device' : mb_strtolower($asset->type->name);
    }

    /** @param  array<string, ?string>  $values  the equipment's make, model, asset tag and serial */
    private static function page(Tenant $tenant, string $owner, array $settings, array $values, ?string $code, bool $lost, bool $sent, bool $preview = false, string $noun = 'device'): Response
    {
        return response()->view('qr.show', [
            'code' => $code,
            'owner' => $owner,
            'logo' => $settings['public_view'] ? CompanyLogo::url($tenant) : null,
            'logoDark' => $settings['public_view'] ? CompanyLogo::url($tenant, 'wide_dark') : null,
            'public' => $settings['public_view'],
            'settings' => $settings,
            'shown' => collect($settings['fields'])->mapWithKeys(fn ($f) => [self::FIELDS[$f] => $values[$f] ?? null])->filter(),
            'lost' => $lost,
            'sent' => $sent,
            'preview' => $preview,
            'noun' => $noun,
            'reward' => $settings['reward'] ? str_replace('{device}', $noun, $settings['reward_text']) : null,
            'message' => str_replace(['{company}', '{device}'], [$owner, $noun], (string) $settings['message']),
        ])->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    /** Staff sign in from the scan page, coming back to the equipment. */
    public function signIn(Request $request, string $code): RedirectResponse
    {
        $this->asset($code);
        $request->session()->put('url.intended', url('/q/'.$code));

        return redirect()->route('login');
    }

    /** I found this device: sent through TekStacks to the company's chosen contacts, who never show the finder an address. */
    public function found(Request $request, string $code): RedirectResponse
    {
        $asset = $this->asset($code);
        $settings = self::settings($asset->tenant, $asset->organization);
        abort_unless($settings['found_reports'], 404);

        // This phone already reported this equipment: the page stays the confirmation.
        if ($request->hasCookie(self::reportedCookie($code))) {
            return back();
        }

        // A form filler that fills every field, or posts faster than a person reads, is dropped quietly.
        if (filled($request->input('website')) || (int) $request->input('shown_at') > now()->subSeconds(3)->getTimestamp()) {
            return back()->with('qr.sent', true);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'required_without:phone', 'email:filter', 'max:254'],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:40', 'regex:/^[0-9 +().\-]{7,40}$/'],
            'where' => ['nullable', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:2000'],
        ], [
            'email.required_without' => 'Leave an email address or a phone number so they can reach you.',
            'phone.required_without' => 'Leave an email address or a phone number so they can reach you.',
        ]);

        foreach (['qr-found:'.$request->ip() => 5, 'qr-found-code:'.$code => 3] as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return back()->withErrors(['name' => 'Thanks, a report was already sent. Please try again later.']);
            }
            RateLimiter::hit($key, 3600);
        }

        $recipients = self::recipients($asset->tenant, $settings);
        $reward = $settings['reward'] ? str_replace('{device}', self::noun($asset->loadMissing('type')), $settings['reward_text']) : null;
        Notification::send($recipients, new FoundDeviceReported($asset, $data, self::isLost($asset), $reward));
        app(Tenancy::class)->run($asset->tenant, fn () => Audit::record('assets', 'found_reported', $asset, ['finder' => $data['name'], 'notified' => $recipients->count()]));

        return back()->with('qr.sent', true)->withCookie(cookie(self::reportedCookie($code), '1', 60 * 24 * 365, '/q/'.$code));
    }

    /** Set once a device reports the equipment, so the same phone does not report it again. */
    private static function reportedCookie(string $code): string
    {
        return 'qr_reported_'.$code;
    }

    /** The company's QR settings, with their defaults. @return array{found_reports: bool, recipients: list<string>, public_view: bool, fields: list<string>, message: string, contact: ?string, reward: bool, reward_text: string} */
    public static function settings(Tenant $tenant, ?Organization $client = null): array
    {
        $s = $tenant->settings ?? [];

        $company = [
            'found_reports' => (bool) ($s['qr_found_reports'] ?? true),
            'recipients' => array_values($s['qr_found_recipients'] ?? []),
            'public_view' => (bool) ($s['qr_public_view'] ?? false),
            'fields' => array_values(array_intersect($s['qr_public_fields'] ?? self::DEFAULT_FIELDS, array_keys(self::FIELDS))),
            'message' => filled($s['qr_public_message'] ?? null) ? $s['qr_public_message'] : self::DEFAULT_MESSAGE,
            'contact' => $s['qr_public_contact'] ?? null,
            'reward' => (bool) ($s['qr_reward'] ?? false),
            'reward_text' => filled($s['qr_reward_text'] ?? null) ? $s['qr_reward_text'] : self::DEFAULT_REWARD,
        ];

        // A client with its own page (an MSP's choice) replaces what the page shows; who hears about reports stays the company's.
        $own = $client && $tenant->managesClients() ? $client->qr_settings : null;

        return $own ? [...$company, ...array_intersect_key($own, array_flip(self::CLIENT_KEYS))] : $company;
    }

    /** What a client's own page may set; reports always go to the company's chosen people. */
    public const CLIENT_KEYS = ['public_view', 'fields', 'message', 'contact', 'reward', 'reward_text'];

    /** Who hears about a found device: the users chosen in Settings who are still active, otherwise every Admin. */
    private static function recipients(Tenant $tenant, array $settings)
    {
        $chosen = $settings['recipients']
            ? User::withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenant->getKey())->whereIn('public_id', $settings['recipients'])->whereNull('deactivated_at')->get()
            : collect();

        return $chosen->isNotEmpty() ? $chosen : $tenant->admins()->get();
    }

    private static function isLost(Asset $asset): bool
    {
        return strcasecmp((string) $asset->statusLabel?->name, 'Lost') === 0;
    }

    /** The equipment behind a code, on its own company's host only. */
    private function asset(string $code): Asset
    {
        $asset = AssetShareCode::resolve($code);
        abort_unless($asset && (int) $asset->tenant_id === (int) app(Tenancy::class)->tenant()->getKey(), 404);

        return $asset;
    }
}
