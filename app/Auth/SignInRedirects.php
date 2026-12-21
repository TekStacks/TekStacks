<?php

namespace App\Auth;

use Closure;
use Illuminate\Http\Request;

/**
 * Where a guest who must sign in is sent, and where a signed in person who opens a guest page is sent: the company's
 * sign in and home page, unless a package serves a host of its own. It adds that host from its provider's boot():
 *
 *     $this->app->make(SignInRedirects::class)->forHost(fn () => config('tenancy.admin_domain'), guest: 'admin.login', user: 'admin.dashboard');
 *
 * @api
 */
final class SignInRedirects
{
    /** @var list<array{host: Closure(): ?string, guest: string, user: string}> */
    private array $hosts = [];

    /**
     * @param  Closure(): ?string  $host  The host, read on each request so a changed config is followed.
     * @param  string  $guest  The route a guest on that host signs in at.
     * @param  string  $user  The route a signed in person on that host goes to.
     */
    public function forHost(Closure $host, string $guest, string $user): static
    {
        $this->hosts[] = ['host' => $host, 'guest' => $guest, 'user' => $user];

        return $this;
    }

    public function guest(Request $request): string
    {
        return route($this->match($request)['guest'] ?? 'login');
    }

    public function user(Request $request): string
    {
        return route($this->match($request)['user'] ?? 'tenant.home');
    }

    /** @return array{host: Closure(): ?string, guest: string, user: string}|null */
    private function match(Request $request): ?array
    {
        foreach ($this->hosts as $host) {
            if (($name = ($host['host'])()) !== null && $request->getHost() === $name) {
                return $host;
            }
        }

        return null;
    }
}
