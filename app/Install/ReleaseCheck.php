<?php

namespace App\Install;

use App\Audit\Audit;
use App\Modules\CoreVersion;
use App\Tenancy\SingleTenantResolver;
use App\Tenancy\TenantResolver;
use Illuminate\Support\Facades\Http;
use Throwable;

/** The reply comes from a remote server, so only a plain X.Y.Z is kept. */
class ReleaseCheck
{
    private const TIMEOUT_SECONDS = 10;

    public function __construct(private readonly CoreVersion $core) {}

    /** When the state cannot be read it counts as off. */
    public function on(): bool
    {
        try {
            return (bool) InstallRecord::query()->value('release_check');
        } catch (Throwable) {
            return false;
        }
    }

    public function offered(): bool
    {
        return app(TenantResolver::class) instanceof SingleTenantResolver;
    }

    public function newer(): ?string
    {
        if (! $this->offered() || ! $this->on()) {
            return null;
        }

        $record = InstallRecord::query()->first(['latest_version', 'dismissed_version']);
        $latest = $record?->latest_version;

        return is_string($latest) && version_compare($latest, $this->core->version, '>') && $latest !== $record->dismissed_version ? $latest : null;
    }

    /** Checks no permission: call it only from the installer, behind the install token gate. */
    public function choose(bool $on): void
    {
        $was = $this->on();
        if ($was === $on) {
            return;
        }

        $record = InstallRecord::query()->firstOrNew();
        $record->release_check = $on;
        $record->save();

        Audit::record('install', 'release_check', $record, ['on' => $on]);
    }

    public function check(): void
    {
        if (! $this->on()) {
            return;
        }

        try {
            $latest = Http::withHeaders(['User-Agent' => 'TekStacks'])
                ->timeout(self::TIMEOUT_SECONDS)
                ->connectTimeout(self::TIMEOUT_SECONDS)
                ->withoutRedirecting()
                ->asJson()
                ->post((string) config('install.release_check_url'), ['version' => $this->core->version])
                ->json('version');
        } catch (Throwable) {
            return;
        }

        if (! is_string($latest) || ! preg_match('/\A\d{1,6}\.\d{1,6}\.\d{1,6}\z/', $latest)) {
            return;
        }

        $record = InstallRecord::query()->firstOrNew();
        if ($record->latest_version === $latest) {
            return;
        }
        $record->latest_version = $latest;
        $record->save();

        Audit::record('install', 'latest_release', $record, ['version' => $latest]);
    }
}
