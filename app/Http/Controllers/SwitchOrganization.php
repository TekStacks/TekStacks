<?php

namespace App\Http\Controllers;

use App\Http\Middleware\ResolveTenant;
use App\Models\Organization;
use App\Tenancy\Tenancy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The client switcher, only for a company that manages clients. Any user of the tenant can move between its clients.
 */
class SwitchOrganization
{
    public function __invoke(Request $request): RedirectResponse
    {
        abort_unless(app(Tenancy::class)->tenant()->managesClients(), 404);
        $choice = (string) $request->input('organization');

        if ($choice === 'all') {
            $request->session()->put(ResolveTenant::SESSION_KEY, 'all');
        } else {
            // Scoped to the tenant, so another tenant's client is a 404.
            $organization = Organization::where('public_id', $choice)->firstOrFail();
            $request->session()->put(ResolveTenant::SESSION_KEY, $organization->getKey());
            $request->user()->rememberOrganization($organization);
        }

        // Back to a list, not to a record of the client just left.
        return redirect()->to($this->safeReturn($request));
    }

    private function safeReturn(Request $request): string
    {
        $previous = url()->previous();
        $path = parse_url($previous, PHP_URL_PATH) ?? '/';

        return match (true) {
            str_starts_with($path, '/assets') => route('assets.index'),
            str_starts_with($path, '/employees') => route('employees.index'),
            default => route('tenant.home'),
        };
    }
}
