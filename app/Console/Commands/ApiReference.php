<?php

namespace App\Console\Commands;

use App\Api\Reference\ExampleIds;
use App\Api\Reference\InstalledEndpoints;
use App\Models\Tenant;
use App\Tenancy\Tenancy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Knuckles\Scribe\Scribe;

/**
 * Builds the API reference served at api.tekstacks.com/docs with Scribe, from the v1 routes, their docblocks and the
 * resources, with every example taken from the demo company (Summit IT, from demo:seed). Local only: Scribe is a dev
 * dependency and production installs without it, so the built reference in resources/api-reference is committed and
 * served from there. Nothing is written to the database and no request is made.
 */
class ApiReference extends Command
{
    protected $signature = 'api:reference';

    protected $description = 'Build the API reference (resources/api-reference) from the routes, with the demo company\'s data as examples';

    public const OUTPUT = 'resources/api-reference';

    /** The host the reference is built with; ApiReferenceController swaps in the host it is served from. */
    public const BASE_URL = 'https://api.tekstacks.com';

    /**
     * What the page loads that Scribe's theme takes from CDNs, copied from node_modules into vendor/ so the reference
     * needs no third party (resources/views/vendor/scribe/themes/default/index.blade.php).
     */
    public const VENDOR = [
        'lodash/lodash.min.js',
        '@highlightjs/cdn-assets/highlight.min.js',
        '@highlightjs/cdn-assets/styles/obsidian.min.css',
        'jets/jets.min.js',
        '@fontsource/open-sans/files/open-sans-latin-400-normal.woff2',
    ];

    public function handle(Tenancy $tenancy): int
    {
        if (app()->isProduction() || ! class_exists(Scribe::class)) {
            $this->error('Build the API reference locally, where Scribe is installed, and commit '.self::OUTPUT.'.');

            return self::FAILURE;
        }
        $demo = Tenant::where('slug', 'summit')->first();
        if ($demo === null) {
            $this->error('The demo company is missing. Run php artisan demo:seed first.');

            return self::FAILURE;
        }

        $tenancy->initialize($demo);
        $tenancy->useAllOrganizations();
        app()->instance(ExampleIds::class, ExampleIds::fromDemo());

        $status = Artisan::call('scribe:generate', ['--force' => true, '--no-interaction' => true], $this->output);
        File::ensureDirectoryExists(base_path(self::OUTPUT.'/vendor'));
        foreach (self::VENDOR as $file) {
            if (! File::exists(base_path('node_modules/'.$file))) {
                $this->error("node_modules/{$file} is missing. Run npm ci first.");

                return self::FAILURE;
            }
            File::copy(base_path('node_modules/'.$file), base_path(self::OUTPUT.'/vendor/'.basename($file)));
        }
        // What it documents, so an install with every one of them serves the files without filtering them.
        File::put(base_path(self::OUTPUT.'/'.InstalledEndpoints::MANIFEST), InstalledEndpoints::fromRoutes()->manifest());

        // The reference is public: it must never carry a token, nor a company's own details beyond the demo's.
        foreach (File::allFiles(base_path(self::OUTPUT)) as $file) {
            if (preg_match('/tks_[A-Za-z0-9]{40}/', $file->getContents())) {
                $this->error("{$file->getRelativePathname()} carries a token.");

                return self::FAILURE;
            }
        }

        return $status;
    }
}
