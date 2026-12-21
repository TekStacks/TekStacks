<?php

namespace App\Http\Controllers;

use App\Auth\SignIn\SignInGate;
use App\Auth\SignIn\SignInMethod;
use App\Branding\CompanyLogo;
use App\Demo\Demo;
use App\Models\Tenant;
use App\Tenancy\Tenancy;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Try the demo: the apex lists the demo companies, and each signs its visitors straight in (config/demo.php). */
class DemoController
{
    private const ABOUT = [
        'fscu' => 'A made up credit union with a traditional corporate IT team running its own branches, servers, racks and network, signed in with Microsoft Entra.',
        'summit' => 'A made up managed service provider (MSP) looking after three client companies.',
    ];

    /** The demo's landing page, on its apex: one card per demo company, with its login. */
    public function choose(): Response
    {
        $companies = Tenant::whereIn('slug', array_keys(Demo::companies()))->get()->keyBy('slug');

        return response()->view('demo.choose', ['companies' => collect(Demo::companies())
            ->filter(fn ($company, string $slug) => $companies->has($slug))
            ->map(fn (array $company, string $slug) => [
                'name' => $company[0],
                'about' => self::ABOUT[$slug] ?? '',
                'email' => $company[1],
                'logo' => CompanyLogo::url($companies[$slug]),
                'logo_dark' => CompanyLogo::url($companies[$slug], 'wide_dark'),
                'login' => $companies[$slug]->url('/login'),
                'url' => $companies[$slug]->url('/demo'),
            ])
            ->sortBy('name')
            ->values()]);
    }

    public function start(Request $request, Tenancy $tenancy): Response
    {
        $tenant = $tenancy->tenant();
        abort_unless(Demo::active() && Demo::isDemoCompany($tenant), 404);

        if ($request->user() !== null) {
            return redirect()->route('tenant.home');
        }

        $user = Demo::userFor($tenant);
        if ($user === null || ! $user->isActive()) {
            return response()->view('demo.resetting', [], 503);
        }

        app(SignInGate::class)->start($user, 'web', SignInMethod::demo());

        return redirect()->route('tenant.home');
    }
}
