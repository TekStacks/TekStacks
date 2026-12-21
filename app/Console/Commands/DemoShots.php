<?php

namespace App\Console\Commands;

use App\Auth\LoginTicket;
use App\Demo\DemoRegistry;
use App\Demo\DemoSeeder;
use App\Labels\LabelRenderer;
use App\Models\Asset;
use App\Models\AssetCustody;
use App\Models\Change;
use App\Models\Checklist;
use App\Models\DocPage;
use App\Models\File;
use App\Models\LabelTemplate;
use App\Models\License;
use App\Models\Port;
use App\Models\Rack;
use App\Models\Subnet;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\Tenancy;
use Illuminate\Console\Command;

/**
 * The marketing screenshots' manifest, as JSON for scripts/marketing-shots.mjs: which demo page each shot opens, what
 * to click, and what to crop. Shots come from the credit union, except the client switcher, which only an MSP has.
 * Names match the marketing site's sections.
 */
class DemoShots extends Command
{
    protected $signature = 'demo:shots';

    protected $description = 'Print the marketing screenshot manifest for the demo companies';

    /** Hides every equipment column but these, so the table is legible in a crop. */
    private static function keepColumns(array $keep): string
    {
        return str_replace('KEEP', json_encode($keep), self::KEEP_COLUMNS);
    }

    private const KEEP_COLUMNS = <<<'JS'
        (() => { const keep = KEEP; const table = document.querySelector('.fi-ta table'); table.style.width = 'auto'; table.style.minWidth = '0'; const heads = [...table.querySelectorAll('thead tr:last-child th')]; heads.forEach((th, i) => { const text = th.textContent.trim(); if (text && !keep.includes(text)) table.querySelectorAll('tr').forEach(tr => { if (tr.children[i]) tr.children[i].style.display = 'none'; }); }); })()
        JS;

    public function handle(Tenancy $tenancy): int
    {
        if (app()->isProduction()) {
            $this->error('Not in production.');

            return self::FAILURE;
        }
        $fscu = Tenant::where('slug', 'fscu')->first();
        $summit = Tenant::where('slug', 'summit')->first();
        if (! $fscu || ! $summit) {
            $this->error('Run demo:seed first.');

            return self::FAILURE;
        }

        $shots = [
            ...$tenancy->run($fscu, fn () => $this->creditUnion($fscu)),
            ...$tenancy->run($summit, fn () => $this->msp($summit)),
        ];
        $this->line(json_encode(['themeKey' => 'theme', 'shots' => $shots], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }

    /** @return array{base: string, ticket: string} */
    private function signIn(Tenant $tenant): array
    {
        $admin = $tenant->admins()->first() ?? User::firstOrFail();

        return ['base' => rtrim($tenant->url(), '/'), 'ticket' => app(LoginTicket::class)->issue($admin)];
    }

    /** @return list<array<string, mixed>> */
    private function creditUnion(Tenant $tenant): array
    {
        $as = $this->signIn($tenant);
        // Ports and custody carry no tenant scope of their own, so both are limited through the company's equipment.
        $asset = AssetCustody::query()->whereIn('asset_id', Asset::query()->select('id'))->selectRaw('asset_id, count(*) as moves')->groupBy('asset_id')->orderByDesc('moves')->first()?->asset;
        $offboarding = Checklist::whereNull('completed_at')->whereNull('cancelled_at')->whereHas('template', fn ($q) => $q->where('collect_equipment', true))->first()
            ?? Checklist::whereNull('completed_at')->first();
        $doc = DocPage::where('title', 'Branch network standard')->first() ?? DocPage::where('body', 'like', '%```mermaid%')->first();
        $labelled = Asset::whereHas('type', fn ($q) => $q->where('key', 'laptop'))->first();
        $switch = Port::query()->whereIn('asset_id', Asset::query()->select('id'))->selectRaw('asset_id, count(*) as n')->groupBy('asset_id')->orderByDesc('n')->first()?->asset;
        $rack = Rack::withCount('assets')->orderByDesc('assets_count')->first();
        $subnet = Subnet::withCount('addresses')->orderByDesc('addresses_count')->first();
        $change = Change::withCount('targets')->orderByDesc('targets_count')->first();
        $license = License::withCount('assignments')->orderByDesc('assignments_count')->first();
        $snippet = File::where('kind', File::SNIPPET)->first() ?? File::first();
        $floorPanel = Asset::where('name', 'OPS-FLOOR-PP')->first();

        // The QR code on the site's label opens tekstacks.com, not a demo laptop on a dev host.
        // Labels are a PDF, which a browser screenshot cannot take: written next to the manifest for the labels shot.
        if ($labelled) {
            $template = new LabelTemplate(['name' => 'Laptop', 'width_in' => 2.25, 'height_in' => 1.25, 'dpi' => 300, 'code' => 'both', 'lines' => ['owner', 'make_model', 'serial', 'name']]);
            file_put_contents(storage_path('app/marketing-label.pdf'), app(LabelRenderer::class)->withQrContent('https://tekstacks.com')->pdf(collect([$labelled->load(['type', 'manufacturer'])]), $template));
        }

        $shots = array_values(array_filter([
            // Small screens end before the row actions, so no icon is cut in half.
            ['name' => 'equipment-list', 'path' => '/assets', 'width' => 1200, 'crop' => '.fi-ta table', 'maxHeight' => 560, 'mobileWidth' => 504,
                // Only the columns that answer what it is and who has it; fewer still on small screens.
                'actions' => [['eval' => self::keepColumns(['Tag', 'Type', 'Make', 'Model', 'Status', 'Assigned to'])]],
                'mobileActions' => [['eval' => self::keepColumns(['Tag', 'Type', 'Status', 'Assigned to'])]]],
            $asset ? ['name' => 'equipment-history', 'path' => '/assets/'.$asset->getRouteKey(), 'crop' => 'all:[data-shot=history] > *', 'pad' => 24, 'maxHeight' => 640, 'mobileHeight' => 310] : null,
            $offboarding ? ['name' => 'checklist', 'path' => '/checklists/'.$offboarding->getRouteKey(), 'maxHeight' => 760] : null,
            // The tree (search, Pinned, folders) beside the page's diagram.
            $doc ? ['name' => 'docs-page', 'path' => '/docs/'.$doc->getRouteKey(), 'crop' => ['#docs-tree', 'pre.mermaid'], 'pad' => 12, 'wait' => 4000, 'maxHeight' => 900] : null,
            // The top of both faces: the Top of Rack switch and the firewall in front, the side rail PDUs behind. Small
            // screens get the front face and its labels alone.
            $rack ? ['name' => 'rack', 'path' => '/network/racks/'.$rack->getRouteKey(), 'crop' => 'all:main section .max-w-xl', 'pad' => 4, 'maxHeight' => 300, 'width' => 1700, 'height' => 2600, 'mobileWidth' => 400] : null,
            // A desk's cable traced through both patch panels to the switch.
            $floorPanel ? ['name' => 'cable-trace', 'path' => '/network/equipment/'.$floorPanel->getRouteKey().'/ports', 'height' => 1100, 'mobile' => false,
                'actions' => [['eval' => "[...document.querySelectorAll('main table button, main table a')].find(b => b.textContent.trim() === 'Trace')?.click()", 'wait' => 1200], ['eval' => 'document.activeElement?.blur()', 'wait' => 200]],
                'crop' => '.fi-modal-window', 'pad' => 0, 'maxHeight' => 900] : null,
            // Wide enough for the whole faceplate, its SFP+ ports included.
            $switch ? ['name' => 'switch-ports', 'path' => '/network/equipment/'.$switch->getRouteKey().'/ports', 'width' => 1400, 'maxHeight' => 720,
                // Small screens end in the gap after port 22, not through a port.
                'mobileWidth' => 507] : null,
            // The title block too, for the Public or Private badge and the subnet's locations; its buttons are hidden.
            $subnet ? ['name' => 'subnet', 'path' => '/network/subnets/'.$subnet->getRouteKey(), 'crop' => ['[data-shot=subnet-title]', 'all:main section, main .rounded-xl, main .shadow-xs'], 'maxHeight' => 820] : null,
            $change ? ['name' => 'change', 'path' => '/changes/'.$change->getRouteKey(), 'maxHeight' => 600] : null,
            $license ? ['name' => 'licenses', 'path' => '/software/'.$license->software->getRouteKey(), 'maxHeight' => 720] : null,
            ['name' => 'services', 'path' => '/services', 'crop' => '.fi-ta', 'mobileCrop' => '.fi-ta table', 'maxHeight' => 680],
            ['name' => 'vault', 'path' => '/vault', 'crop' => '.fi-ta', 'mobileCrop' => '.fi-ta table', 'maxHeight' => 680],
            ['name' => 'renewals', 'path' => '/renewals', 'maxHeight' => 780],
            $snippet ? ['name' => 'files', 'path' => '/files/'.$snippet->getRouteKey(), 'maxHeight' => 720] : null,
            // The found page exactly as a stranger sees it, from the live preview in Settings, with details and a
            // reward.
            ['name' => 'found-page', 'path' => '/settings/found-equipment/preview?public=1&reward=1&contact='.rawurlencode('IT Service Desk, (555) 014-2200'),
                'width' => 430, 'height' => 1100, 'crop' => 'main', 'pad' => 0, 'maxHeight' => 1000, 'mobile' => false],
            ['name' => 'api-tokens', 'path' => '/settings/api-tokens', 'crop' => '.fi-ta', 'maxHeight' => 520, 'mobile' => false],
            ['name' => 'directory', 'path' => '/employees', 'crop' => '.fi-ta', 'mobileCrop' => 'all:.fi-ta tbody td', 'width' => 1200, 'maxHeight' => 640],
        ]));

        return $this->withDefaults($as, [...$shots, ...$this->packageShots($tenant)]);
    }

    /**
     * Shots of a company, signed in as its admin. The content, never the page title: every content card on the page,
     * with a little room around, unless a shot says otherwise.
     *
     * @param  array{base: string, ticket: string}  $as
     * @param  list<array<string, mixed>>  $shots
     * @return list<array<string, mixed>>
     */
    private function withDefaults(array $as, array $shots): array
    {
        return array_map(fn ($shot) => [...$as, 'width' => 1180, 'crop' => 'all:main section, main .rounded-xl, main .shadow-xs', 'pad' => 12, ...$shot], $shots);
    }

    /**
     * @return list<array<string, mixed>> each package's shots of this company, after the core's (App\Demo\DemoRegistry)
     */
    private function packageShots(Tenant $tenant): array
    {
        return array_merge(...array_map(fn (DemoSeeder $seeder) => $seeder->shots($tenant), app(DemoRegistry::class)->all()));
    }

    /** @return list<array<string, mixed>> */
    private function msp(Tenant $tenant): array
    {
        $as = $this->signIn($tenant);

        return [[...$as, 'name' => 'client-switcher', 'path' => '/', 'width' => 1180, 'height' => 800,
            'actions' => [['click' => '#organization-switcher', 'wait' => 700]],
            'crop' => ['form:has(#organization-switcher)', 'form:has(#organization-switcher) [role=listbox]'], 'pad' => 28],
            ...$this->withDefaults($as, $this->packageShots($tenant))];
    }
}
