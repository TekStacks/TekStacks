<?php

namespace App\Console\Commands;

use App\Actions\CreateTenant;
use App\Api\ApiTokens;
use App\Assets\AssetCondition;
use App\Assets\Custody;
use App\Assets\CustomFields;
use App\Assets\DisposalMethod;
use App\Assets\DisposeAsset;
use App\Assets\FieldKind;
use App\Assets\MacAddress;
use App\Assets\TagAllocator;
use App\Branding\CompanyLogo;
use App\Catalog\ModelMatch;
use App\Changes\SaveChange;
use App\Checklists\StartOnChange;
use App\Demo\Demo;
use App\Demo\DemoCompany;
use App\Demo\DemoOptions;
use App\Demo\DemoRegistry;
use App\Demo\DemoSignUp;
use App\Demo\DemoVault;
use App\Docs\SavePage;
use App\Docs\Spaces;
use App\Files\RecordFiles;
use App\Files\SaveFile;
use App\Links\Links;
use App\Models\Accessory;
use App\Models\Asset;
use App\Models\AssetField;
use App\Models\AssetMacAddress;
use App\Models\AssetShareCode;
use App\Models\AssetTagSeries;
use App\Models\AssetType;
use App\Models\Change;
use App\Models\Checklist;
use App\Models\ChecklistTemplate;
use App\Models\Circuit;
use App\Models\Cluster;
use App\Models\Connection;
use App\Models\Contact;
use App\Models\Department;
use App\Models\DocPage;
use App\Models\DocSpace;
use App\Models\Employee;
use App\Models\File;
use App\Models\License;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\Organization;
use App\Models\Port;
use App\Models\PowerCircuit;
use App\Models\Rack;
use App\Models\RackItem;
use App\Models\Room;
use App\Models\Service;
use App\Models\Software;
use App\Models\Status;
use App\Models\Subnet;
use App\Models\Task;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VirtualMachine;
use App\Models\Vlan;
use App\Models\WarrantyContract;
use App\Network\Circuits;
use App\Network\PrivateNetworks;
use App\Network\RackPlacement;
use App\Tenancy\CompanyDeleter;
use App\Tenancy\Tenancy;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Builds two fictional demo companies, filled with believable records for taking screenshots of the real
 * app: Summit IT, an MSP with three clients, and Federal State Credit Union, a single company running its
 * own IT. History is written at past dates (the clock is moved while seeding), so custody, the audit log and
 * the change log read like a company that has used it for years. Packages add their own demo data after each
 * company is built (App\Demo\DemoRegistry).
 */
class DemoSeed extends Command
{
    protected $signature = 'demo:seed
        {--company= : Build only this one: summit or fscu}
        {--fresh : Remove a demo company first if it exists}
        {--branding : Only refresh the existing demo companies\' short names and logos, without rebuilding them}';

    /** Packages' own options (App\Demo\DemoOptions), beside the core's. */
    public function __construct()
    {
        parent::__construct();
        foreach (app(DemoRegistry::class)->all() as $seeder) {
            if ($seeder instanceof DemoOptions) {
                foreach ($seeder->options() as $option) {
                    $this->getDefinition()->addOption($option);
                }
            }
        }
    }

    protected $description = 'Build the demo companies (Summit IT, an MSP, and Federal State Credit Union) with equipment and history, for screenshots';

    /** slug => [name, admin email]; the public demo signs visitors in as that admin (App\Demo\Demo). */
    public const COMPANIES = [
        'summit' => ['Summit IT', 'demo@example.com'],
        'fscu' => ['Federal State Credit Union', 'fscu@example.com'],
    ];

    /** Each demo company's short name, shown in its branding. */
    private const SHORT_NAMES = ['summit' => 'Summit', 'fscu' => 'FSCU'];

    /**
     * Every product the demo uses: type, make and model as they exist together, the price paid, the
     * built in specs, the maker's identifiers, and for network gear its role and port count. Equipment
     * is only ever made from one of these, so a type never meets a make that does not build it.
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: float, 4?: array<string, string>, 5?: array<string, mixed>}>
     */
    private const PRODUCTS = [
        'latitude-7440' => ['laptop', 'Dell', 'Latitude 7440', 1689, ['os' => 'Windows 11 Pro 23H2', 'cpu' => 'Intel Core i7-1365U', 'ram' => '16 GB', 'storage' => '512 GB NVMe SSD']],
        'latitude-5440' => ['laptop', 'Dell', 'Latitude 5440', 1249, ['os' => 'Windows 11 Pro 23H2', 'cpu' => 'Intel Core i5-1345U', 'ram' => '16 GB', 'storage' => '256 GB NVMe SSD']],
        'latitude-3540' => ['laptop', 'Dell', 'Latitude 3540', 899, ['os' => 'Windows 11 Pro 23H2', 'cpu' => 'Intel Core i5-1335U', 'ram' => '8 GB', 'storage' => '256 GB NVMe SSD']],
        'latitude-9440' => ['laptop', 'Dell', 'Latitude 9440 2-in-1', 2199, ['os' => 'Windows 11 Pro 23H2', 'cpu' => 'Intel Core i7-1365U', 'ram' => '32 GB', 'storage' => '1 TB NVMe SSD']],
        'thinkpad-t14' => ['laptop', 'Lenovo', 'ThinkPad T14 Gen 4', 1429, ['os' => 'Windows 11 Pro 23H2', 'cpu' => 'Intel Core i5-1345U', 'ram' => '16 GB', 'storage' => '512 GB NVMe SSD'], ['ids' => ['machine_type' => '21HD', 'model_number' => '21HDCTO1WW']]],
        'thinkpad-x1' => ['laptop', 'Lenovo', 'ThinkPad X1 Carbon Gen 11', 1999, ['os' => 'Windows 11 Pro 23H2', 'cpu' => 'Intel Core i7-1365U', 'ram' => '32 GB', 'storage' => '1 TB NVMe SSD'], ['ids' => ['machine_type' => '21HM', 'model_number' => '21HMCTO1WW']]],
        'chromebook' => ['laptop', 'Lenovo', '300e Yoga Chromebook Gen 4', 389, ['os' => 'ChromeOS', 'cpu' => 'MediaTek Kompanio 520', 'ram' => '4 GB', 'storage' => '32 GB eMMC'], ['ids' => ['machine_type' => '82W2', 'model_number' => '82W2000AUS']]],
        'macbook-air' => ['laptop', 'Apple', 'MacBook Air 13-inch M2', 1499, ['os' => 'macOS Sonoma 14.6', 'cpu' => 'Apple M2 8-core', 'ram' => '16 GB', 'storage' => '512 GB SSD']],
        'macbook-pro' => ['laptop', 'Apple', 'MacBook Pro 14-inch M3 Pro', 2399, ['os' => 'macOS Sonoma 14.6', 'cpu' => 'Apple M3 Pro 11-core', 'ram' => '18 GB', 'storage' => '512 GB SSD']],
        'elitedesk-800' => ['desktop', 'HP', 'EliteDesk 800 G9 Mini', 949, ['os' => 'Windows 11 Pro 23H2', 'cpu' => 'Intel Core i5-12500T', 'ram' => '16 GB', 'storage' => '256 GB NVMe SSD'], ['ids' => ['product_number' => '6B2M5UT#ABA']]],
        'optiplex-7010' => ['desktop', 'Dell', 'OptiPlex 7010 Micro', 899, ['os' => 'Windows 11 Pro 23H2', 'cpu' => 'Intel Core i5-13500T', 'ram' => '16 GB', 'storage' => '512 GB NVMe SSD']],
        'optiplex-7050' => ['desktop', 'Dell', 'OptiPlex 7050 Micro', 829, ['os' => 'Windows 10 Pro 22H2', 'cpu' => 'Intel Core i5-7500T', 'ram' => '8 GB', 'storage' => '256 GB SSD']],
        'p2423d' => ['monitor', 'Dell', 'P2423D', 289, ['size' => '24 in', 'resolution' => '2560 x 1440']],
        'p2723qe' => ['monitor', 'Dell', 'P2723QE', 479, ['size' => '27 in', 'resolution' => '3840 x 2160']],
        'thinkvision-t24i' => ['monitor', 'Lenovo', 'ThinkVision T24i-30', 199, ['size' => '23.8 in', 'resolution' => '1920 x 1080'], ['ids' => ['machine_type' => '63CF', 'model_number' => '63CFMATXUS']]],
        'wd19s' => ['dock', 'Dell', 'WD19S 180W Dock', 229, ['connection' => 'USB-C']],
        'thinkpad-dock' => ['dock', 'Lenovo', 'ThinkPad Universal USB-C Dock', 239, ['connection' => 'USB-C'], ['ids' => ['machine_type' => '40AY', 'model_number' => '40AY0090US']]],
        'brother-l8360' => ['printer', 'Brother', 'HL-L8360CDW', 449],
        'epson-wfc4810' => ['printer', 'Epson', 'WorkForce Pro WF-C4810', 299],
        'hp-m528' => ['printer', 'HP', 'LaserJet Enterprise MFP M528f', 1849, [], ['ids' => ['product_number' => '1PV65A#BGJ']]],
        'fg60f' => ['network', 'Fortinet', 'FortiGate 60F', 695, [], ['role' => 'firewall', 'ports' => 10, 'watts' => 18]],
        'fg40f' => ['network', 'Fortinet', 'FortiGate 40F', 495, [], ['role' => 'firewall', 'ports' => 5, 'watts' => 12]],
        'usw-pro-24' => ['network', 'Ubiquiti', 'USW-Pro-24-PoE', 699, [], ['role' => 'switch', 'ports' => 26, 'watts' => 60]],
        'usw-pro-48' => ['network', 'Ubiquiti', 'USW-Pro-48-PoE', 1099, [], ['role' => 'switch', 'ports' => 52, 'watts' => 85]],
        'usw-lite-16' => ['network', 'Ubiquiti', 'USW-Lite-16-PoE', 199, [], ['role' => 'switch', 'ports' => 16, 'watts' => 25]],
        'usw-lite-8' => ['network', 'Ubiquiti', 'USW-Lite-8-PoE', 109, [], ['role' => 'switch', 'ports' => 8, 'watts' => 12]],
        'u6-pro' => ['network', 'Ubiquiti', 'U6-Pro', 159, [], ['role' => 'access_point', 'ports' => 1, 'watts' => 13]],
        'u6-lite' => ['network', 'Ubiquiti', 'U6-Lite', 99, [], ['role' => 'access_point', 'ports' => 1, 'watts' => 12]],
        'ds923' => ['network', 'Synology', 'DS923+', 599, [], ['role' => 'storage', 'ports' => 2, 'watts' => 35]],
        'smart-ups' => ['network', 'APC', 'Smart-UPS 1500 SMT1500RM2UC', 1099, [], ['role' => 'ups', 'ports' => 1, 'capacity' => 1000]],
        'r650' => ['server', 'Dell', 'PowerEdge R650', 6499, ['os' => 'Windows Server 2022 Standard', 'cpu' => 'Intel Xeon Silver 4314', 'ram' => '64 GB', 'storage' => '2 x 960 GB SSD, RAID 1'], ['role' => 'server', 'ports' => 2, 'watts' => 220]],
        'yealink-t54w' => ['phone', 'Yealink', 'T54W', 179],
        'iphone-15' => ['phone', 'Apple', 'iPhone 15', 799, ['os' => 'iOS 17.6', 'carrier' => 'Verizon']],
        'ipad' => ['tablet', 'Apple', 'iPad (10th generation)', 449, ['os' => 'iPadOS 17.6']],
        'epson-projector' => ['other', 'Epson', 'PowerLite 1485Fi', 2299],
        'latitude-5550' => ['laptop', 'Dell', 'Latitude 5550', 1349, ['os' => 'Windows 11 Enterprise 23H2', 'cpu' => 'Intel Core Ultra 5 135U', 'ram' => '16 GB', 'storage' => '256 GB NVMe SSD']],
        'optiplex-7020' => ['desktop', 'Dell', 'OptiPlex 7020 Micro', 919, ['os' => 'Windows 11 Enterprise 23H2', 'cpu' => 'Intel Core i5-14500T', 'ram' => '16 GB', 'storage' => '256 GB NVMe SSD']],
        'optiplex-aio' => ['desktop', 'Dell', 'OptiPlex 7420 All-in-One', 1249, ['os' => 'Windows 11 Enterprise 23H2', 'cpu' => 'Intel Core i5-14500T', 'ram' => '16 GB', 'storage' => '512 GB NVMe SSD']],
        'p2425h' => ['monitor', 'Dell', 'P2425H', 219, ['size' => '24 in', 'resolution' => '1920 x 1080']],
        'tm-t88vii' => ['printer', 'Epson', 'TM-T88VII', 389],
        'hp-m479' => ['printer', 'HP', 'Color LaserJet Pro MFP M479fdw', 629, [], ['ids' => ['product_number' => 'W1A80A#BGJ']]],
        'cx30' => ['other', 'Digital Check', 'CX30', 549],
        'vision-x' => ['other', 'Panini', 'Vision X', 1295],
        'topaz' => ['other', 'Topaz Systems', 'SigLite T-L462-HSB-R', 189],
        'poly-vvx450' => ['phone', 'Poly', 'VVX 450', 249],
        'fg100f' => ['network', 'Fortinet', 'FortiGate 100F', 3295, [], ['role' => 'firewall', 'ports' => 22, 'watts' => 40]],
        'u6-enterprise' => ['network', 'Ubiquiti', 'U6-Enterprise', 279, [], ['role' => 'access_point', 'ports' => 1, 'watts' => 22]],
        'me5012' => ['network', 'Dell', 'PowerVault ME5012', 18900, [], ['role' => 'storage', 'ports' => 8, 'watts' => 450]],
        'ds1823' => ['network', 'Synology', 'DS1823xs+', 2299, [], ['role' => 'storage', 'ports' => 4, 'watts' => 90]],
        'srt3000' => ['network', 'APC', 'Smart-UPS SRT 3000VA SRT3000RMXLA', 2799, [], ['role' => 'ups', 'ports' => 1, 'capacity' => 2700]],
        'pp-24' => ['network', 'Panduit', 'DP24688TGY 24-port Cat6 patch panel', 189, [], ['role' => 'patch_panel', 'ports' => 24]],
        'pdu-0u' => ['network', 'APC', 'Rack PDU 2G Switched AP8941', 1495, [], ['role' => 'pdu', 'ports' => 1, 'capacity' => 2880, 'watts' => 10]],
        'axis-p3265' => ['camera', 'Axis', 'P3265-LVE', 899, ['form_factor' => 'dome', 'power' => 'poe_plus', 'lens_count' => '1', 'resolution_mp' => '2', 'ptz' => '0', 'heater' => '1', 'ir_range_m' => '40', 'microphone' => '0', 'ip_rating' => 'ip66']],
        'axis-q1806' => ['camera', 'Axis', 'Q1806-LE', 1199, ['form_factor' => 'bullet', 'power' => 'poe_plus', 'lens_count' => '1', 'resolution_mp' => '4', 'ptz' => '0', 'heater' => '1', 'ir_range_m' => '50', 'microphone' => '0', 'ip_rating' => 'ip67']],
        'cm8100' => ['network', 'Opengear', 'CM8100 console manager CM8116', 1795, [], ['role' => 'console_server', 'ports' => 16, 'watts' => 15]],
    ];

    /** What goes out with each kind of equipment when it is assigned. */
    private const ACCESSORIES = [
        'laptop' => ['USB-C charger', 'Wireless mouse'],
        'phone' => ['USB-C cable', 'Phone case'],
        'tablet' => ['USB-C charger', 'Protective case'],
    ];

    private Tenancy $tenancy;

    private Carbon $realNow;

    private mixed $previousTestNow;

    private Tenant $tenant;

    private User $admin;

    /** @var array<string, User> */
    private array $users = [];

    /** @var array<string, int> days ago each user joined */
    private array $userSince = [];

    /** @var array<string, Vendor> */
    private array $vendors = [];

    /** @var array<string, Manufacturer> */
    private array $makes = [];

    /** @var array<string, AssetType> */
    private array $types = [];

    private Organization $org;

    private string $domain;

    private ?AssetTagSeries $series = null;

    /** @var array<string, Employee> */
    private array $people = [];

    /** @var array<string, Asset> */
    private array $assets = [];

    /** @var array<string, WarrantyContract> */
    private array $contracts = [];

    /** @var array<string, string> the address each piece of equipment has, by key */
    private array $ips = [];

    public function handle(Tenancy $tenancy): int
    {
        // The public demo instance runs in production on purpose; a customer instance never does (config/demo.php).
        if (app()->isProduction() && ! Demo::active()) {
            $this->error('Not in production: this builds demo companies.');

            return self::FAILURE;
        }

        $only = $this->option('company');
        if ($only !== null && ! isset(self::COMPANIES[$only])) {
            $this->error('Choose --company=summit or --company=fscu.');

            return self::FAILURE;
        }
        $slugs = $only !== null ? [$only] : array_keys(self::COMPANIES);

        if ($this->option('branding')) {
            foreach (Tenant::whereIn('slug', $slugs)->get() as $tenant) {
                $tenancy->run($tenant, fn () => self::brand($tenant));
                $this->info("{$tenant->name}: short name and logos refreshed.");
            }

            return self::SUCCESS;
        }

        $existing = Tenant::whereIn('slug', $slugs)->get()->keyBy('slug');
        if ($existing->isNotEmpty() && ! $this->option('fresh')) {
            foreach ($existing as $slug => $tenant) {
                $this->error("The {$slug} demo company already exists. Run demo:seed --fresh to rebuild it.");
            }

            return self::FAILURE;
        }

        $this->tenancy = $tenancy;
        $this->previousTestNow = Carbon::getTestNow();

        try {
            foreach ($slugs as $slug) {
                // The same instance can run twice in one process (tests), so nothing carries over.
                [$this->users, $this->userSince, $this->vendors, $this->makes, $this->types] = [[], [], [], [], []];
                Carbon::setTestNow($this->previousTestNow);
                $this->realNow = Carbon::now();
                mt_srand($slug === 'summit' ? 2026 : 4410);

                if ($existing->has($slug)) {
                    $this->line("Removing the existing {$slug} demo company...");
                    $this->remove($existing[$slug]);
                }

                $slug === 'summit' ? $this->buildSummit() : $this->buildCreditUnion();
                self::brand($this->tenant);

                // Then each package's own demo data (App\Demo\DemoRegistry).
                $company = new DemoCompany($slug, $this->tenant, $this->admin, $this->users, $this->realNow, $this);
                foreach (app(DemoRegistry::class)->all() as $seeder) {
                    $seeder->seed($company);
                }

                [$name, $email] = self::COMPANIES[$slug];
                $this->info("{$name} is ready.");
                $this->line('Sign in at '.$this->tenant->url()." as {$email} with the password \"password\".");
            }
        } finally {
            Carbon::setTestNow($this->previousTestNow);
            auth()->guard('web')->forgetUser();
        }

        return self::SUCCESS;
    }

    /** The account reaper removes the company and everything it owns, its stored files included. */
    /**
     * The demo company's short name and its made up logos, drawn for the demo (resources/demo/logos): wide on light,
     * wide on dark, and one square mark that reads on both, so the square dark slot falls back to it.
     */
    public static function brand(Tenant $tenant): void
    {
        $tenant->forceFill(['short_name' => self::SHORT_NAMES[$tenant->slug] ?? null])->save();
        CompanyLogo::removeAll(null, $tenant);
        foreach (['wide_light' => '', 'wide_dark' => '-dark', 'square_light' => '-square'] as $slot => $suffix) {
            $file = resource_path("demo/logos/{$tenant->slug}{$suffix}.png");
            CompanyLogo::store(null, $tenant->fresh(), new UploadedFile($file, basename($file), 'image/png', null, true), $slot);
        }
    }

    private function remove(Tenant $tenant): void
    {
        // The demo is reset every three hours, so its logo file must not be left behind each time.
        CompanyLogo::removeAll(null, $tenant);
        app(CompanyDeleter::class)->delete($tenant, 'demo reset');
    }

    /**
     * Signs the company up through CreateTenant with its admin verified; packages set it up from there
     * (App\Demo\DemoSignUp).
     */
    private function signUp(string $slug, string $adminName, string $userKey, int $since, bool $clients, array $settings = []): void
    {
        [$company, $email] = self::COMPANIES[$slug];
        $this->on($since);
        $this->admin = app(CreateTenant::class)([
            'name' => $adminName, 'email' => $email, 'password' => 'password',
            'company' => $company, 'subdomain' => $slug, 'timezone' => 'America/Chicago', 'verified' => true,
        ]);
        $this->tenant = $this->admin->tenant;
        $this->tenant->forceFill([
            'manages_clients' => $clients,
            'settings' => [...($this->tenant->settings ?? []), 'service_reminders' => true, 'loan_reminders' => true, 'service_reminder_days' => [30, 7, 1], ...$settings],
        ])->save();
        foreach (app(DemoRegistry::class)->all() as $seeder) {
            if ($seeder instanceof DemoSignUp) {
                $seeder->signedUp($this->tenant);
            }
        }
        $this->users = [$userKey => $this->admin];
        $this->userSince = [$userKey => $since];
    }

    private function buildSummit(): void
    {
        // Summit IT signed up a little under three years ago.
        $this->signUp('summit', 'Dana Whitfield', 'dana', 1010, true);

        $this->tenancy->run($this->tenant, function () {
            $this->act($this->admin);
            $this->catalog();
            $this->team();
            $this->vendorList();

            $summit = $this->tenant->defaultOrganization();
            $this->on(1000);
            $lakeside = $this->client('Lakeside Family Dental', 940);
            $carter = $this->client('Carter & Hale Law', 560);
            $maple = $this->client('Maple Grove Academy', 320);

            $this->summit($summit);
            $this->maple($maple);
            $this->carter($carter);
            $this->lakeside($lakeside);

            $this->present();
            DemoVault::seedMsp($this->tenant->fresh(), $this->admin, $summit, $lakeside);
            $this->admin->rememberOrganization($summit);
            $this->admin->rememberOrganization($maple);
            $this->admin->rememberOrganization($carter);
            $this->admin->rememberOrganization($lakeside);
        });
    }

    // Setup shared by every client.

    private function catalog(): void
    {
        foreach (AssetType::whereNull('tenant_id')->get() as $type) {
            $this->types[$type->key] = $type;
        }
        foreach (Manufacturer::whereNull('tenant_id')->get() as $make) {
            $this->makes[$make->name] = $make;
        }

        CustomFields::placeOn(AssetField::create([
            'label' => 'Enrolled in Intune', 'kind' => FieldKind::Boolean->value,
            'help' => 'Managed by Microsoft Intune, with compliance policies applied.', 'sort' => 1,
        ]), [$this->types['laptop']->getKey()]);
    }

    private function team(): void
    {
        $team = [
            'marcus' => ['Marcus Chen', 'marcus@example.com', 'Manager', 990],
            'priya' => ['Priya Raman', 'priya@example.com', 'Technician', 610],
            'jordan' => ['Jordan Ellis', 'jordan@example.com', 'Technician', 190],
        ];
        foreach ($team as $key => [$name, $email, $role, $since]) {
            $this->on($since);
            $user = new User(['name' => $name, 'email' => $email, 'password' => 'password']);
            $user->invited_by_user_id = $this->admin->getKey();
            $user->email_verified_at = now();
            $user->save();
            $user->assignRole($role);
            $this->users[$key] = $user;
            $this->userSince[$key] = $since;
        }
    }

    private function vendorList(): void
    {
        $this->on(980);
        $rows = [
            'Dell' => ['name' => 'Dell Technologies', 'provides' => 'Laptops, desktops, monitors and servers', 'account_number' => 'DT-4418-2290', 'website' => 'https://www.dell.com', 'support_phone' => '(800) 456-3355', 'support_url' => 'https://www.dell.com/support'],
            'CDW' => ['name' => 'CDW', 'provides' => 'Hardware and software reseller', 'account_number' => '8834201', 'website' => 'https://www.cdw.com'],
            'Lenovo' => ['name' => 'Lenovo', 'provides' => 'ThinkPads, docks and Premier Support', 'website' => 'https://www.lenovo.com', 'support_phone' => '(855) 253-6686'],
            'Apple' => ['name' => 'Apple Business', 'provides' => 'Macs, iPads and iPhones through Apple Business Manager', 'website' => 'https://www.apple.com/business/'],
            'Pax8' => ['name' => 'Pax8', 'provides' => 'Microsoft 365 and security licensing', 'account_number' => 'P8-SUMMIT-0291', 'website' => 'https://www.pax8.com'],
            'Fortinet' => ['name' => 'Fortinet', 'provides' => 'FortiGate firewalls and FortiCare support', 'website' => 'https://www.fortinet.com', 'support_url' => 'https://support.fortinet.com'],
            'Ubiquiti' => ['name' => 'Ubiquiti Store', 'provides' => 'UniFi switches and access points', 'website' => 'https://store.ui.com'],
            'Comcast' => ['name' => 'Comcast Business', 'provides' => 'Cable internet', 'support_phone' => '(800) 391-3000', 'website' => 'https://business.comcast.com'],
            'ATT' => ['name' => 'AT&T Business', 'provides' => 'Fiber internet', 'support_phone' => '(800) 288-2020', 'website' => 'https://www.business.att.com'],
            'Spectrum' => ['name' => 'Spectrum Business', 'provides' => 'Cable internet and voice', 'support_phone' => '(800) 314-7195', 'website' => 'https://www.spectrum.com/business'],
            'Cloudflare' => ['name' => 'Cloudflare', 'provides' => 'Domain registration and DNS', 'website' => 'https://www.cloudflare.com'],
            'Sectigo' => ['name' => 'Sectigo', 'provides' => 'SSL certificates', 'website' => 'https://www.sectigo.com'],
            'Henry Schein One' => ['name' => 'Henry Schein One', 'provides' => 'Dentrix practice management software and support', 'support_phone' => '(800) 336-8749', 'website' => 'https://www.henryscheinone.com'],
            'Recycler' => ['name' => 'Tri-County Electronics Recycling', 'provides' => 'Equipment recycling with certificates of destruction', 'address' => "1200 Industrial Pkwy\nWaukesha, WI 53186"],
            'Yealink' => ['name' => 'VoIP Supply', 'provides' => 'Yealink desk phones', 'website' => 'https://www.voipsupply.com'],
        ];
        $contacts = [
            'CDW' => [
                ['type' => 'account_rep', 'name' => 'Megan Hart', 'phones' => [['label' => 'Direct', 'number' => '(312) 555-0118'], ['label' => 'Mobile', 'number' => '(312) 555-0188']], 'emails' => [['label' => 'Main', 'address' => 'megan.hart@example.com']]],
                ['type' => 'sales', 'name' => 'Luis Romero', 'phones' => [['label' => 'Direct', 'number' => '(312) 555-0119']], 'emails' => [['label' => 'Main', 'address' => 'luis.romero@example.com']], 'notes' => 'Quotes for docks and monitors.'],
                ['type' => 'billing', 'name' => 'Accounts receivable', 'phones' => [['label' => 'Main', 'number' => '(800) 800-4239']], 'emails' => [['label' => 'Main', 'address' => 'ar@example.com']]],
            ],
            'Pax8' => [['type' => 'other', 'label' => 'Partner development', 'name' => 'Kara Jensen', 'phones' => [['label' => 'Direct', 'number' => '(720) 555-0134']], 'emails' => [['label' => 'Main', 'address' => 'kara.jensen@example.com']]]],
            'Recycler' => [['type' => 'other', 'label' => 'Pickups', 'name' => 'Gary Lindqvist', 'phones' => [['label' => 'Main', 'number' => '(262) 555-0177']], 'emails' => [['label' => 'Main', 'address' => 'gary@example.com']], 'notes' => 'Book pickups a week ahead.']],
            'Henry Schein One' => [['type' => 'support', 'name' => 'Dentrix support desk', 'phones' => [['label' => 'Main', 'number' => '(800) 336-8749']]]],
            'Comcast' => [
                ['type' => 'billing', 'phones' => [['label' => 'Main', 'number' => '(800) 391-3000']], 'emails' => [['label' => 'Main', 'address' => 'business.billing@example.com']], 'notes' => 'Account 8771-22. Say option 2 for billing.'],
                ['type' => 'after_hours', 'name' => 'Business repair', 'phones' => [['label' => 'Main', 'number' => '(800) 391-3000']], 'notes' => 'Open all hours for outages.'],
            ],
            'ATT' => [['type' => 'billing', 'phones' => [['label' => 'Main', 'number' => '(800) 321-2000']]]],
            'Spectrum' => [['type' => 'billing', 'phones' => [['label' => 'Main', 'number' => '(888) 812-2591']]]],
        ];
        foreach ($rows as $key => $row) {
            $this->vendors[$key] = $this->vendorWithContacts($row, $contacts[$key] ?? []);
        }
    }

    /**
     * A demo vendor with its contacts: its support phone and site become a Support contact first.
     *
     * @param  array<string, mixed>  $row
     * @param  list<array<string, mixed>>  $contacts
     */
    private function vendorWithContacts(array $row, array $contacts): Vendor
    {
        $vendor = Vendor::create(Arr::except($row, ['support_phone', 'support_url']));
        if (isset($row['support_phone']) || isset($row['support_url'])) {
            array_unshift($contacts, ['type' => 'support', 'phones' => isset($row['support_phone']) ? [['label' => 'Main', 'number' => $row['support_phone']]] : null,
                'notes' => isset($row['support_url']) ? 'Support site: '.$row['support_url'] : null]);
        }
        foreach ($contacts as $sort => $contact) {
            $vendor->contacts()->create([...$contact, 'sort' => $sort]);
        }

        return $vendor;
    }

    private function client(string $name, int $since): Organization
    {
        $this->on($since);

        return Organization::create(['name' => $name, 'slug' => Str::slug($name)]);
    }

    // Lakeside Family Dental: the richest client, used for most screenshots.

    private function lakeside(Organization $org): void
    {
        $this->enter($org, 'lakesidedental.example');
        $this->on(938);
        $this->lists(['Main Office', 'Westside Clinic', 'Remote'], ['Administration', 'Front Desk', 'Billing', 'Clinical', 'Hygiene', 'Lab']);
        $this->tagSeries('Lakeside tags', 'LFD-', 4, 1001, 1500);
        $this->orgContacts([['Rachel Kim', 'Office manager', '(262) 555-0141', true], ['Dr. Elena Marsh', 'Owner', '(262) 555-0140', false]]);

        $this->employees('(262) 555-0140', [
            ['Dr. Elena Marsh', 'Dentist and Owner', 'Clinical', 'Main Office', 101, 938, '(262) 555-0150'],
            ['Dr. Samuel Okafor', 'Associate Dentist', 'Clinical', 'Westside Clinic', 201, 938, '(262) 555-0151'],
            ['Rachel Kim', 'Office Manager', 'Administration', 'Main Office', 102, 938, '(262) 555-0152'],
            ['Tyler Brooks', 'Billing Specialist', 'Billing', 'Main Office', 110, 938],
            ['Maria Gonzalez', 'Billing Coordinator', 'Billing', 'Main Office', 111, 938],
            ['Grace Sullivan', 'Insurance Coordinator', 'Billing', 'Main Office', 112, 520],
            ['Jasmine Patel', 'Front Desk Coordinator', 'Front Desk', 'Main Office', 103, 938],
            ['Brianna Foster', 'Patient Care Coordinator', 'Front Desk', 'Main Office', 104, 700],
            ['Olivia Hayes', 'Treatment Coordinator', 'Front Desk', 'Main Office', 105, 380],
            ['Lauren Mitchell', 'Registered Dental Hygienist', 'Hygiene', 'Main Office', 120, 938],
            ['Hannah Lee', 'Registered Dental Hygienist', 'Hygiene', 'Main Office', 121, 938],
            ['Megan O\'Neill', 'Registered Dental Hygienist', 'Hygiene', 'Westside Clinic', 220, 610],
            ['Carlos Rivera', 'Dental Assistant', 'Clinical', 'Main Office', 130, 938],
            ['Ashley Turner', 'Dental Assistant', 'Clinical', 'Main Office', 131, 820],
            ['Nicole Bennett', 'Expanded Function Dental Assistant', 'Clinical', 'Westside Clinic', 230, 610],
            ['Jacob Morris', 'Sterilization Technician', 'Clinical', 'Main Office', 132, 450],
            ['Daniel Price', 'Lab Technician', 'Lab', 'Main Office', 140, 938],
            ['Kevin Doyle', 'Dental Assistant', 'Clinical', 'Main Office', 133, 900],
            ['Natalie Chen', 'Marketing Coordinator', 'Administration', 'Remote', null, 330, '(414) 555-0163', true],
            ['Dr. Aisha Rahman', 'Orthodontist', 'Clinical', 'Westside Clinic', 202, 260, '(262) 555-0154', true],
            ['Sofia Alvarez', 'Dental Assistant', 'Clinical', 'Main Office', 134, 4],
        ]);
        $this->locationDetails('Main Office', ['address_line1' => '2140 Lakeshore Drive', 'city' => 'Port Washington', 'region' => 'WI', 'postal_code' => '53074', 'country' => 'United States',
            'phones' => self::phones('(262) 555-0140', '(262) 555-0149'), 'notes' => 'Alarm code is with Rachel. Network closet is behind the sterilization room.']);
        $this->locationDetails('Westside Clinic', ['address_line1' => '815 West Grand Avenue', 'address_line2' => 'Suite 200', 'city' => 'Port Washington', 'region' => 'WI',
            'postal_code' => '53074', 'country' => 'United States', 'phones' => self::phones('(262) 555-0160', '(262) 555-0169')]);

        $this->contract('dell-latitude', ['vendor' => 'Dell', 'name' => 'Dell ProSupport Plus, 3 years (Latitude refresh)', 'order_number' => 'DL-7720419', 'contract_number' => 'PSP-55018273', 'coverage' => 'Next business day onsite, accidental damage', 'bought' => 720, 'years' => 3, 'cost' => 1140]);
        $this->contract('hp-elitedesk', ['vendor' => 'CDW', 'name' => 'HP Care Pack, 3 years (operatory PCs)', 'order_number' => 'CDW-NK41207', 'contract_number' => 'HPCP-U7899E-3301', 'coverage' => 'Next business day onsite', 'bought' => 1035, 'years' => 3, 'cost' => 534]);
        $this->contract('dell-server', ['vendor' => 'Dell', 'name' => 'Dell ProSupport 4 hour, 3 years (PowerEdge R650)', 'order_number' => 'DL-6610934', 'contract_number' => 'PS4H-77120458', 'coverage' => '4 hour mission critical, onsite parts', 'bought' => 880, 'years' => 3, 'cost' => 1899]);

        $fd = ['USB-C charger', 'Wireless mouse'];
        $this->equip([
            ['lt01', 'latitude-7440', 'LFD-LT01', 'Main Office', 'Business office', 'contract' => 'dell-latitude', 'custom' => true, 'history' => [['assign', 'Rachel Kim', 715, [...$fd, 'Laptop bag']]]],
            ['lt02', 'latitude-7440', 'LFD-LT02', 'Main Office', 'Business office', 'contract' => 'dell-latitude', 'custom' => true, 'history' => [['assign', 'Maria Gonzalez', 715]]],
            ['lt03', 'latitude-7440', 'LFD-LT03', 'Main Office', 'Business office', 'contract' => 'dell-latitude', 'custom' => true, 'history' => [['assign', 'Tyler Brooks', 715]]],
            ['lt04', 'latitude-7440', 'LFD-LT04', 'Main Office', 'IT closet', 'contract' => 'dell-latitude', 'custom' => true, 'history' => [['assign', 'Kevin Doyle', 714], ['return', 63, 'fair', 'Returned on his last day. Charger missing.', ['Wireless mouse']]]],
            ['lt05', 'latitude-7440', 'LFD-LT05', 'Main Office', 'Business office', 'contract' => 'dell-latitude', 'custom' => true, 'history' => [['assign', 'Grace Sullivan', 515]]],
            ['lt06', 'latitude-5440', 'LFD-LT06', 'Main Office', 'IT closet', 'bought' => 430, 'vendor' => 'CDW', 'loaner' => true, 'notes' => 'Loaner. Reimage after every return.', 'history' => [
                ['assign', 'Hannah Lee', 300, $fd, 293], ['return', 292, 'good'], ['assign', 'Lauren Mitchell', 140, $fd, 126], ['return', 128, 'good'], ['assign', 'Carlos Rivera', 21, $fd, 9]]],
            ['lt07', 'latitude-5440', 'LFD-LT07', 'Main Office', 'IT closet', 'bought' => 430, 'vendor' => 'CDW', 'loaner' => true, 'notes' => 'Loaner. Reimage after every return.', 'history' => [['assign', 'Brianna Foster', 6, $fd, -5]]],
            ['mba1', 'macbook-air', 'LFD-MBA01', 'Main Office', 'Dr. Marsh office', 'bought' => 545, 'vendor' => 'Apple', 'history' => [['assign', 'Dr. Elena Marsh', 540, $fd]]],
            ['mba2', 'macbook-air', 'LFD-MBA02', 'Westside Clinic', 'Doctor office', 'bought' => 545, 'vendor' => 'Apple', 'history' => [['assign', 'Dr. Samuel Okafor', 540, $fd]]],
            ['t14a', 'thinkpad-t14', 'LFD-LT08', 'Main Office', 'Front desk', 'bought' => 300, 'vendor' => 'CDW', 'custom' => true, 'history' => [['assign', 'Olivia Hayes', 296, $fd]]],
            ['t14b', 'thinkpad-t14', 'LFD-LT09', 'Remote', null, 'bought' => 300, 'vendor' => 'CDW', 'custom' => true, 'history' => [['assign', 'Natalie Chen', 290, $fd], ['return', 15, 'fair', 'Several keys stopped working.'], ['status', 'In repair', 14, 'Sent to Lenovo depot under warranty, case 7004418821.']]],
            ['lt10', 'latitude-7440', 'LFD-LT10', 'Main Office', 'IT closet', 'bought' => 32, 'vendor' => 'Dell', 'custom' => true, 'history' => [['assign', 'Sofia Alvarez', 2, $fd]]],
            ['op1', 'elitedesk-800', 'LFD-OP01', 'Main Office', 'Operatory 1', 'dept' => 'Clinical', 'contract' => 'hp-elitedesk', 'ip' => '10.20.20.101'],
            ['op2', 'elitedesk-800', 'LFD-OP02', 'Main Office', 'Operatory 2', 'dept' => 'Clinical', 'contract' => 'hp-elitedesk', 'ip' => '10.20.20.102'],
            ['op3', 'elitedesk-800', 'LFD-OP03', 'Main Office', 'Operatory 3', 'dept' => 'Clinical', 'bought' => 96, 'vendor' => 'CDW', 'ip' => '10.20.20.103', 'notes' => 'Replaced the OptiPlex 7050 that failed in Operatory 3.'],
            ['op4', 'elitedesk-800', 'LFD-OP04', 'Main Office', 'Operatory 4', 'dept' => 'Clinical', 'contract' => 'hp-elitedesk', 'ip' => '10.20.20.104'],
            ['op5', 'elitedesk-800', 'LFD-OP05', 'Main Office', 'Operatory 5', 'dept' => 'Hygiene', 'contract' => 'hp-elitedesk', 'ip' => '10.20.20.105'],
            ['op6', 'elitedesk-800', 'LFD-OP06', 'Main Office', 'Operatory 6', 'dept' => 'Hygiene', 'contract' => 'hp-elitedesk', 'ip' => '10.20.20.106'],
            ['ws1', 'elitedesk-800', 'LFD-WS01', 'Westside Clinic', 'Operatory W1', 'dept' => 'Clinical', 'bought' => 610, 'vendor' => 'CDW'],
            ['ws2', 'elitedesk-800', 'LFD-WS02', 'Westside Clinic', 'Operatory W2', 'dept' => 'Hygiene', 'bought' => 610, 'vendor' => 'CDW'],
            ['fd1', 'optiplex-7010', 'LFD-FD01', 'Main Office', 'Front desk', 'dept' => 'Front Desk', 'bought' => 390, 'vendor' => 'Dell', 'ip' => '10.20.10.31'],
            ['fd2', 'optiplex-7010', 'LFD-FD02', 'Main Office', 'Front desk', 'dept' => 'Front Desk', 'bought' => 390, 'vendor' => 'Dell', 'ip' => '10.20.10.32'],
            ['old1', 'optiplex-7050', 'LFD-PC03', 'Main Office', 'Lab', 'dept' => 'Lab', 'bought' => 2380, 'vendor' => 'Dell', 'cond' => 'fair', 'notes' => 'Past its replacement date. Runs the lab case tracking software only.'],
            ['old2', 'optiplex-7050', 'LFD-WS03', 'Westside Clinic', 'Front desk', 'dept' => 'Front Desk', 'bought' => 2290, 'vendor' => 'Dell', 'cond' => 'fair', 'notes' => 'Replaced by an OptiPlex 7020; back at the Summit bench for retirement.'],
            ['old3', 'optiplex-7050', 'LFD-OP03-OLD', 'Main Office', 'Operatory 3', 'dept' => 'Clinical', 'bought' => 2380, 'vendor' => 'Dell', 'history' => [['status', 'In repair', 101, 'Will not power on. Motherboard failure.'], ['dispose', 90, 'recycled', 'COD-2026-0412']]],
            ['old4', 'optiplex-7050', 'LFD-PC01', 'Main Office', 'Front desk', 'dept' => 'Front Desk', 'bought' => 2380, 'vendor' => 'Dell', 'history' => [['dispose', 385, 'recycled', 'COD-2025-1187']]],
            ['m01', 'p2423d', null, 'Main Office', 'Business office', 'bought' => 715, 'vendor' => 'Dell', 'history' => [['assign', 'Rachel Kim', 715]]],
            ['m02', 'p2423d', null, 'Main Office', 'Business office', 'bought' => 715, 'vendor' => 'Dell', 'history' => [['assign', 'Maria Gonzalez', 715]]],
            ['m03', 'p2423d', null, 'Main Office', 'Business office', 'bought' => 715, 'vendor' => 'Dell', 'history' => [['assign', 'Tyler Brooks', 715]]],
            ['m04', 'p2423d', null, 'Main Office', 'Business office', 'bought' => 515, 'vendor' => 'Dell', 'history' => [['assign', 'Grace Sullivan', 515]]],
            ['m05', 'p2423d', null, 'Main Office', 'Front desk', 'bought' => 390, 'vendor' => 'Dell'],
            ['m06', 'p2423d', null, 'Main Office', 'Front desk', 'bought' => 390, 'vendor' => 'Dell'],
            ['m07', 'p2723qe', null, 'Main Office', 'Dr. Marsh office', 'bought' => 545, 'vendor' => 'Dell', 'history' => [['assign', 'Dr. Elena Marsh', 540]]],
            ['m08', 'p2723qe', null, 'Westside Clinic', 'Doctor office', 'bought' => 545, 'vendor' => 'Dell', 'history' => [['assign', 'Dr. Samuel Okafor', 540]]],
            ['d01', 'wd19s', null, 'Main Office', 'Business office', 'bought' => 715, 'vendor' => 'Dell', 'history' => [['assign', 'Rachel Kim', 715]]],
            ['d02', 'wd19s', null, 'Main Office', 'Business office', 'bought' => 715, 'vendor' => 'Dell', 'history' => [['assign', 'Tyler Brooks', 715]]],
            ['pr1', 'brother-l8360', 'LFD-PRN01', 'Main Office', 'Front desk', 'bought' => 650, 'vendor' => 'CDW', 'ip' => '10.20.10.21'],
            ['pr2', 'epson-wfc4810', 'LFD-PRN02', 'Main Office', 'Business office', 'bought' => 410, 'vendor' => 'CDW', 'ip' => '10.20.10.22'],
            ['fw', 'fg60f', 'lfd-fw01', 'Main Office', 'IT closet', 'bought' => 880, 'vendor' => 'Fortinet', 'ip' => '10.20.99.1'],
            ['sw', 'usw-pro-24', 'lfd-sw01', 'Main Office', 'IT closet', 'bought' => 880, 'vendor' => 'Ubiquiti', 'ip' => '10.20.99.2'],
            ['ap1', 'u6-pro', 'lfd-ap-front', 'Main Office', 'Reception ceiling', 'bought' => 880, 'vendor' => 'Ubiquiti', 'ip' => '10.20.99.11'],
            ['ap2', 'u6-pro', 'lfd-ap-clinical', 'Main Office', 'Hallway ceiling', 'bought' => 880, 'vendor' => 'Ubiquiti', 'ip' => '10.20.99.12'],
            ['ap3', 'u6-pro', 'lfd-ap-back', 'Main Office', 'Break room ceiling', 'bought' => 880, 'vendor' => 'Ubiquiti', 'ip' => '10.20.99.13'],
            ['ups', 'smart-ups', 'lfd-ups01', 'Main Office', 'IT closet', 'bought' => 880, 'vendor' => 'CDW', 'ip' => '10.20.99.5', 'notes' => 'Battery replaced 2025. Next replacement due 2028.'],
            ['srv', 'r650', 'LFD-SRV01', 'Main Office', 'IT closet', 'contract' => 'dell-server', 'ip' => '10.20.20.10', 'notes' => 'Dentrix G7 database and imaging server.'],
            ['nas', 'ds923', 'lfd-nas01', 'Main Office', 'IT closet', 'bought' => 600, 'vendor' => 'CDW', 'ip' => '10.20.20.20', 'notes' => 'Nightly backups of the Dentrix server and X-ray images. Replicates to Westside.'],
            ['wfw', 'fg40f', 'lfd-west-fw01', 'Westside Clinic', 'Server closet', 'bought' => 610, 'vendor' => 'Fortinet', 'ip' => '10.21.99.1'],
            ['wsw', 'usw-lite-8', 'lfd-west-sw01', 'Westside Clinic', 'Server closet', 'bought' => 610, 'vendor' => 'Ubiquiti', 'ip' => '10.21.99.2'],
            ['wap', 'u6-lite', 'lfd-west-ap01', 'Westside Clinic', 'Lobby ceiling', 'bought' => 610, 'vendor' => 'Ubiquiti', 'ip' => '10.21.99.11'],
            ['ph1', 'yealink-t54w', null, 'Main Office', 'Front desk', 'bought' => 700, 'vendor' => 'Yealink', 'phone' => 'x103'],
            ['ph2', 'yealink-t54w', null, 'Main Office', 'Front desk', 'bought' => 700, 'vendor' => 'Yealink', 'phone' => 'x104'],
            ['ph3', 'yealink-t54w', null, 'Main Office', 'Business office', 'bought' => 700, 'vendor' => 'Yealink', 'phone' => 'x102'],
            ['ph4', 'yealink-t54w', null, 'Main Office', 'Business office', 'bought' => 700, 'vendor' => 'Yealink', 'phone' => 'x111'],
            ['cell1', 'iphone-15', null, 'Main Office', null, 'bought' => 360, 'vendor' => 'Apple', 'phone' => '(262) 555-0161', 'history' => [['assign', 'Rachel Kim', 355]]],
            ['cell2', 'iphone-15', null, 'Main Office', null, 'bought' => 360, 'vendor' => 'Apple', 'phone' => '(262) 555-0162', 'history' => [['assign', 'Kevin Doyle', 355]]],
            ['ipad', 'ipad', 'LFD-KIOSK', 'Main Office', 'Reception', 'bought' => 450, 'vendor' => 'Apple', 'notes' => 'Patient check-in kiosk in a locked stand.'],
        ]);
        // The Westside front desk PC was replaced last week and is waiting for its wipe.
        $this->retiring('old2', 4, 'jordan', 6);

        $this->leaves('Kevin Doyle', 60);

        // Network.
        $this->on(870);
        $main = Location::where('name', 'Main Office')->first();
        $west = Location::where('name', 'Westside Clinic')->first();
        $vlans = $this->vlans($main, [[10, 'Staff', 'Office computers and printers'], [20, 'Clinical', 'Operatory PCs, imaging and the Dentrix server'], [30, 'Voice', 'Yealink desk phones'], [40, 'Guest', 'Patient Wi-Fi, internet only'], [99, 'Management', 'Network equipment']]);
        $wvlans = $this->vlans($west, [[10, 'Staff', null], [20, 'Clinical', null], [99, 'Management', null]]);
        $subnets = $this->subnets($main, $vlans, '10.20', [10 => 'Staff LAN', 20 => 'Clinical LAN', 30 => 'Voice', 40 => 'Guest Wi-Fi', 99 => 'Management']);
        $this->subnets($west, $wvlans, '10.21', [10 => 'Westside staff', 20 => 'Westside clinical', 99 => 'Westside management']);
        $subnets[20]->addresses()->create(['address' => '10.20.20.30', 'kind' => 'static', 'holder' => 'Planmeca ProMax 2D panoramic X-ray', 'hostname' => 'lfd-pano01']);
        $subnets[20]->addresses()->create(['address' => '10.20.20.31', 'kind' => 'static', 'holder' => 'Dexis intraoral sensor hub', 'hostname' => 'lfd-dexis01']);
        $subnets[10]->addresses()->create(['address' => '10.20.10.250', 'kind' => 'reserved', 'note' => 'Held for the second front desk printer']);

        $this->on(860);
        $primary = Circuit::create(['vendor_id' => $this->vendors['ATT']->getKey(), 'circuit_id' => 'BBEC.881204..ATI', 'kind' => 'internet', 'speed' => '500 Mbps / 500 Mbps', 'status' => 'active',
            'a_location_id' => $main->getKey(), 'a_asset_id' => $this->assets['fw']->getKey(), 'account_number' => '287301945518', 'monthly_cost' => 180, 'installed_on' => now()->subDays(5)->toDateString(),
            'notes' => 'Demarc in the IT closet, ONT on the backboard.']);
        $block = Subnet::create(['network' => '203.0.113.40/29', 'name' => 'AT&T static block', 'gateway' => '203.0.113.41']);
        $block->locations()->attach($main);
        $primary->update(['subnet_id' => $block->getKey()]);
        $block->addresses()->create(['address' => '203.0.113.42', 'kind' => 'static', 'asset_id' => $this->assets['fw']->getKey(), 'hostname' => 'lfd-fw01']);
        $published = [
            ['name' => 'FortiGate', 'kind' => 'direct', 'external_address' => '203.0.113.42', 'ports' => 'HTTPS, SSL VPN on TCP 10443', 'asset_id' => $this->assets['fw']->getKey()],
            ['name' => 'Remote Desktop Gateway', 'kind' => 'nat', 'external_address' => '203.0.113.43', 'internal_address' => '10.20.20.10', 'ports' => 'TCP 443',
                'asset_id' => $this->assets['srv']->getKey(), 'notes' => 'For the doctors\' charting from home. MFA through Duo.'],
            ['name' => 'Yealink provisioning', 'kind' => 'nat', 'external_address' => '203.0.113.44', 'internal_address' => '10.20.30.5', 'ports' => 'UDP 5060, 10000 to 20000'],
        ];
        foreach ($published as $service) {
            $primary->publishedServices()->make($service)->forceFill(['organization_id' => $primary->organization_id])->save();
        }
        $backup = Circuit::create(['vendor_id' => $this->vendors['Comcast']->getKey(), 'circuit_id' => '8495 75 412 0093381', 'kind' => 'internet', 'speed' => '300 Mbps / 35 Mbps', 'status' => 'active',
            'a_location_id' => $main->getKey(), 'a_asset_id' => $this->assets['fw']->getKey(), 'account_number' => '8495754120093381', 'monthly_cost' => 129.95, 'installed_on' => now()->subDays(5)->toDateString(),
            'notes' => 'Failover only. SD-WAN rule on the FortiGate prefers the AT&T fiber.']);
        $this->on(600);
        $westCircuit = Circuit::create(['vendor_id' => $this->vendors['Spectrum']->getKey(), 'circuit_id' => 'SBI-44102738', 'kind' => 'internet', 'speed' => '600 Mbps / 35 Mbps', 'status' => 'active',
            'a_location_id' => $west->getKey(), 'a_asset_id' => $this->assets['wfw']->getKey(), 'account_number' => '8352100440912', 'monthly_cost' => 149.99, 'installed_on' => now()->toDateString()]);
        $this->on(25);
        Circuit::create(['vendor_id' => $this->vendors['ATT']->getKey(), 'kind' => 'internet', 'speed' => '1 Gbps / 1 Gbps', 'status' => 'planned', 'a_location_id' => $west->getKey(),
            'notes' => 'Fiber upgrade for Westside. Survey done, install date pending from AT&T.']);

        $this->on(860);
        $room = Room::updateOrCreate(['name' => 'IT closet', 'location_id' => $main->getKey()], ['floor' => '1', 'notes' => 'Behind the sterilization area. Keyed lock, key with Rachel Kim.']);
        $rack = Rack::create(['name' => 'Rack A', 'location_id' => $main->getKey(), 'room_id' => $room->getKey(), 'type' => 'enclosed', 'height_u' => 12, 'numbering' => 'bottom', 'depth_in' => 24, 'notes' => 'Wall mounted cabinet.']);
        $place = app(RackPlacement::class);
        $place->place(null, $this->assets['ups'], $rack, 1, 2, 'full', null);
        $place->place(null, $this->assets['srv'], $rack, 4, 1, 'full', null);
        $place->place(null, $this->assets['sw'], $rack, 8, 1, 'half', 'front');
        $place->place(null, $this->assets['fw'], $rack, 10, 1, 'half', 'front');

        $power = new PowerCircuit(['name' => 'Circuit 14', 'panel' => 'L1', 'breaker' => '14', 'voltage' => 120, 'amps' => 20, 'receptacle' => '5-20', 'note' => 'Dedicated circuit for the IT closet.']);
        $power->forceFill(['room_id' => $room->getKey()])->save();
        $this->assets['ups']->powerFeeds()->create(['power_circuit_id' => $power->getKey()]);
        foreach (['fw' => '1', 'sw' => '2', 'srv' => '3', 'nas' => '4'] as $key => $outlet) {
            $this->assets[$key]->powerFeeds()->create(['source_asset_id' => $this->assets['ups']->getKey(), 'outlet' => $outlet, 'side' => 'A']);
        }

        $this->ports('srv', [[1, 'NIC 1', 'rj45', 'speed' => '1G'], [2, 'NIC 2', 'rj45', 'speed' => '1G']], $vlans, ['bond0' => [1, 2]]);
        $this->ports('sw', [
            [1, 'Uplink to firewall', 'rj45', 'is_uplink' => true, 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 20, 30, 40]],
            [2, 'AP reception', 'rj45', 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 40], 'poe' => 'poe_plus', 'far' => ['ap1', 1], 'cable' => 'LFD-021'],
            [3, 'AP clinical', 'rj45', 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 40], 'poe' => 'poe_plus', 'far' => ['ap2', 1], 'cable' => 'LFD-022'],
            [4, 'AP break room', 'rj45', 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 40], 'poe' => 'poe_plus', 'far' => ['ap3', 1], 'cable' => 'LFD-023'],
            [5, 'Server NIC 1', 'rj45', 'mode' => 'access', 'native' => 20, 'lag' => 'Po1', 'far' => ['srv', 1], 'cable' => 'LFD-031'],
            [6, 'Server NIC 2', 'rj45', 'mode' => 'access', 'native' => 20, 'lag' => 'Po1', 'far' => ['srv', 2], 'cable' => 'LFD-032'],
            [7, 'NAS LAN 1', 'rj45', 'mode' => 'access', 'native' => 20, 'far' => ['nas', 1], 'cable' => 'LFD-033'],
            [8, 'UPS network card', 'rj45', 'mode' => 'access', 'native' => 99, 'far' => ['ups', 1], 'cable' => 'LFD-034'],
            ...collect(range(1, 6))->map(fn ($n) => [8 + $n, 'Operatory '.$n, 'rj45', 'mode' => 'access', 'native' => 20, 'far' => ['op'.$n, null], 'cable' => 'OP-'.$n])->all(),
            [15, 'Front desk 1', 'rj45', 'mode' => 'access', 'native' => 10, 'far' => ['fd1', null], 'cable' => 'FD-1'],
            [16, 'Front desk 2', 'rj45', 'mode' => 'access', 'native' => 10, 'far' => ['fd2', null], 'cable' => 'FD-2'],
            [17, 'Printer front desk', 'rj45', 'mode' => 'access', 'native' => 10, 'far' => ['pr1', null], 'cable' => 'FD-3'],
            [18, 'Printer business office', 'rj45', 'mode' => 'access', 'native' => 10, 'far' => ['pr2', null], 'cable' => 'BO-1'],
            ...collect(range(1, 4))->map(fn ($n) => [18 + $n, 'Phone '.$n, 'rj45', 'mode' => 'trunk', 'native' => 10, 'tagged' => [30], 'poe' => 'poe', 'far' => ['ph'.$n, null]])->all(),
            [25, 'SFP+ 1', 'sfp_plus'],
            [26, 'SFP+ 2', 'sfp_plus'],
        ], $vlans, ['Po1' => [5, 6]]);
        $this->ports('fw', [
            [1, 'wan1', 'rj45', 'is_uplink' => true, 'circuit' => $primary, 'cable' => 'LFD-001'],
            [2, 'wan2', 'rj45', 'is_uplink' => true, 'circuit' => $backup, 'cable' => 'LFD-002'],
            [3, 'dmz', 'rj45'],
            [4, 'internal1', 'rj45', 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 20, 30, 40], 'far' => ['sw', 1], 'cable' => 'LFD-010'],
        ], $vlans);
        $this->ports('wsw', [[1, 'Uplink', 'rj45', 'is_uplink' => true, 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 20]], [2, 'AP lobby', 'rj45', 'mode' => 'trunk', 'native' => 99, 'tagged' => [10], 'poe' => 'poe_plus', 'far' => ['wap', 1]],
            [3, 'Operatory W1', 'rj45', 'mode' => 'access', 'native' => 20, 'far' => ['ws1', null]], [4, 'Operatory W2', 'rj45', 'mode' => 'access', 'native' => 20, 'far' => ['ws2', null]]], $wvlans);

        $this->ports('wfw', [[1, 'wan', 'rj45', 'is_uplink' => true, 'circuit' => $westCircuit], [3, 'lan1', 'rj45', 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 20], 'far' => ['wsw', 1]]], $wvlans);

        // Software and licenses.
        $this->on(900);
        $m365 = $this->license(['Microsoft 365', 'Microsoft', 'productivity'], ['name' => 'Business Premium', 'kind' => 'user', 'seats' => 22, 'vendor' => 'Pax8', 'term' => 'year', 'expires' => 118, 'auto_renew' => true, 'cost' => 5940, 'order_number' => 'P8-M365-LFD']);
        $this->seats($m365, collect($this->people)->filter(fn (Employee $e) => $e->account_enabled)->keys()->all(), 880);
        $dentrix = $this->license(['Dentrix G7', 'Henry Schein One', 'business'], ['name' => 'Practice license and support', 'kind' => 'site', 'vendor' => 'Henry Schein One', 'term' => 'year', 'expires' => 52, 'auto_renew' => true, 'cost' => 4380, 'license_key' => 'DTX-G7-55102-LFD-88410']);
        $acrobat = $this->license(['Adobe Acrobat Pro', 'Adobe', 'productivity'], ['name' => 'Teams, annual', 'kind' => 'user', 'seats' => 5, 'vendor' => 'CDW', 'term' => 'year', 'expires' => 24, 'auto_renew' => false, 'cost' => 1439.40]);
        $this->seats($acrobat, ['Rachel Kim', 'Maria Gonzalez', 'Tyler Brooks', 'Grace Sullivan', 'Dr. Elena Marsh'], 400);
        $edr = $this->license(['Bitdefender GravityZone Business Security', 'Bitdefender', 'security'], ['name' => 'Endpoint protection', 'kind' => 'device', 'seats' => 30, 'vendor' => 'Pax8', 'term' => 'year', 'expires' => 205, 'auto_renew' => true, 'cost' => 990]);
        $this->deviceSeats($edr, ['lt01', 'lt02', 'lt03', 'lt05', 'lt06', 'lt07', 'mba1', 'mba2', 't14a', 'lt10', 'op1', 'op2', 'op3', 'op4', 'op5', 'op6', 'ws1', 'ws2', 'fd1', 'fd2', 'old1', 'old2', 'srv']);
        $dentrix->subscribers()->attach([$this->users['marcus']->getKey()]);
        $acrobat->subscribers()->attach([$this->users['marcus']->getKey(), $this->admin->getKey()]);

        // Services.
        $this->services([
            ['lakesidedental.example', 'domain', 'Cloudflare', 'year', 10.44, 340, 72, true, ['dns_host' => 'Cloudflare', 'portal_url' => 'https://dash.cloudflare.com']],
            ['Website and patient portal certificate', 'certificate', 'Sectigo', 'year', 89, 340, 11, false, ['hostnames' => "lakesidedental.example\nwww.lakesidedental.example\nportal.lakesidedental.example", 'reference' => 'SEC-OV-2231907']],
            ['Microsoft 365 tenant', 'subscription', 'Pax8', 'month', 495, 900, 19, true, ['quantity' => 22, 'account_number' => 'lakesidedental.onmicrosoft.example', 'portal_url' => 'https://admin.microsoft.com']],
            ['Website hosting', 'hosting', null, 'year', 360, 700, 141, true, ['provider_id' => 'wp-lfd-0427', 'notes' => 'WordPress site hosted by the marketing agency. Natalie Chen manages content.']],
            ['Dentrix support plan', 'support', 'Henry Schein One', 'year', 2100, 900, 52, true, ['reference' => 'HS1-SUP-118204']],
            ['Fortinet FortiCare and UTP bundle', 'support', 'Fortinet', 'year', 465, 880, 39, false, ['reference' => 'FGT60FTK22093415']],
        ]);

        // Documentation.
        $this->on(850);
        $network = $this->space('Network', 'Internet, switches, Wi-Fi and firewall rules at both offices', "Everything about the network at both offices. Start with the overview.\n");
        $this->page('Network overview', $this->lakesideNetworkDoc(), $network, 1);
        $this->page('Wi-Fi', "## Networks\n\n| SSID | VLAN | Who | Password |\n| --- | --- | --- | --- |\n| Lakeside-Staff | 10 Staff | Staff laptops and phones | In the password manager |\n| Lakeside-Guest | 40 Guest | Patients | Printed at the front desk, changed quarterly |\n\nAccess points: [[lfd-ap-front]], [[lfd-ap-clinical]] and [[lfd-ap-back]] at the main office, [[lfd-west-ap01]] at Westside. All are managed in the UniFi controller.\n\nGuest Wi-Fi is limited to 25 Mbps per client and cannot reach any internal VLAN.\n", $network, 2);
        $firewall = $this->page('Firewall rules', "The FortiGate [[LFD-1036]] handles routing between VLANs.\n\n1. Staff (10) to Clinical (20): Dentrix ports only (TCP 1433, 445 to the server).\n2. Clinical (20) to the internet: web filtering on, no social media.\n3. Guest (40): internet only, no access to RFC 1918 ranges.\n4. Voice (30): to the hosted PBX only.\n5. Site to site IPsec tunnel to Westside, all VLANs.\n\nAsk Rachel Kim before opening anything new from outside.\n", $network, 3);
        $proc = $this->space('Procedures', 'Computer setup, backups, emergencies and vendors', "Step by step guides for recurring work at Lakeside.\n");
        $this->page('New hire computer setup', "1. Pick a laptop from stock in the IT closet, or order a Latitude 7440 from Dell.\n2. Run the **Computer setup** checklist on it.\n3. Install Dentrix G7 workstation from `\\\\LFD-SRV01\\Dentrix\\Setup`.\n4. Map the shared drives with the snippet in Files.\n5. Assign it to them in TekStacks, with the charger and mouse.\n6. Add a seat for Microsoft 365 and Bitdefender.\n", $proc, 1);
        $this->page('Imaging server backup', "## What is backed up\n\n- The Dentrix database on [[LFD-SRV01]], every night at 11 PM.\n- X-ray images from `D:\\Images`, every night at 11:30 PM.\n\n## Where it goes\n\n[[lfd-nas01]] keeps 30 nightly versions and replicates to the NAS at Westside. A monthly copy goes to cloud storage.\n\n```mermaid\nflowchart LR\n  A[Dentrix server] -->|nightly 11 PM| B[(NAS main office)]\n  B -->|replication| C[(NAS Westside)]\n  B -->|monthly| D[Cloud archive]\n```\n\n## Testing restores\n\nRestore one patient's images to a test folder every quarter and record it in the change log.\n", $proc, 2);
        $this->page('After hours emergencies', "Call Summit IT at (262) 555-0199. For a down internet connection, check the AT&T ONT lights in the IT closet first.\n\nThe Comcast line takes over on its own within a minute; if both are down, call AT&T Business at (800) 288-2020 with account 287301945518.\n", $proc, 3);
        $vendorsPage = $this->page('Vendors and logins', "Accounts for this client are in the password manager under **Lakeside Family Dental**.\n\n- Dentrix support: Henry Schein One, (800) 336-8749\n- Internet: AT&T Business (primary), Comcast Business (backup)\n- Printers: leased from CDW, toner auto ships\n", $proc, 4);
        Service::where('name', 'Fortinet FortiCare and UTP bundle')->sole()->relatedDocs()->attach([$firewall->getKey(), $vendorsPage->getKey()]);

        // Change log.
        $this->change(['title' => 'Upgrade FortiGate firmware to 7.4.4', 'reason' => 'Security advisory for SSL VPN. Vendor recommended upgrade.', 'status' => 'done', 'days' => 21, 'by' => 'priya',
            'description' => 'Backed up the configuration, upgraded from 7.2.8 to 7.4.4 during the lunch closure, checked the IPsec tunnel to Westside and both WAN links.', 'rollback' => 'Restore the 7.2.8 image and the saved configuration from the backup partition.',
            'targets' => [['kind' => 'equipment', 'record' => 'fw'], ['kind' => 'firewall', 'label' => 'SSL VPN portal disabled']], 'requested_by' => 'Rachel Kim']);
        $this->change(['title' => 'Move operatory PCs to the Clinical VLAN', 'reason' => 'Separate clinical devices from office traffic before the HIPAA risk assessment.', 'status' => 'done', 'days' => 160, 'by' => 'marcus',
            'description' => 'Moved ports 9 to 14 on lfd-sw01 to VLAN 20 and added the firewall rules for Dentrix traffic.', 'targets' => [['kind' => 'equipment', 'record' => 'sw'], ['kind' => 'subnet', 'record' => $subnets[20]], ['kind' => 'firewall', 'label' => 'Staff to Clinical: Dentrix only']]]);
        $this->change(['title' => 'Replace Operatory 3 computer', 'reason' => 'The old OptiPlex failed to power on.', 'status' => 'done', 'days' => 95, 'by' => 'jordan',
            'description' => 'Installed a new EliteDesk 800 G9, restored the Dentrix workstation and the sensor drivers, recycled the old one.', 'targets' => [['kind' => 'equipment', 'record' => 'op3'], ['kind' => 'equipment', 'record' => 'old3']]]);
        $this->change(['title' => 'Test restore of patient images', 'reason' => 'Quarterly backup restore test.', 'status' => 'done', 'days' => 33, 'by' => 'priya',
            'description' => 'Restored one patient folder from the NAS to D:\\RestoreTest and opened the images in Dentrix. All good.', 'targets' => [['kind' => 'equipment', 'record' => 'nas'], ['kind' => 'equipment', 'record' => 'srv']]]);
        $this->change(['title' => 'Renew the website certificate', 'reason' => 'Certificate expires soon.', 'status' => 'planned', 'days' => -6, 'by' => 'jordan',
            'description' => 'Generate a new CSR on the host, buy the renewal from Sectigo, install it and check the patient portal.', 'targets' => [['kind' => 'dns', 'label' => '_validation TXT record for lakesidedental.example']]]);
        $this->change(['title' => 'Limit guest Wi-Fi bandwidth', 'reason' => 'Patients streaming video slowed the office down during busy mornings.', 'status' => 'planned', 'days' => -2, 'by' => 'marcus',
            'targets' => [['kind' => 'equipment', 'record' => 'ap1'], ['kind' => 'equipment', 'record' => 'ap2'], ['kind' => 'equipment', 'record' => 'ap3']], 'requested_by' => 'Rachel Kim']);

        // Files and snippets.
        $this->on(400);
        $this->snippet('Map Lakeside shared drives', 'Run at sign in through Intune. Maps the scans and forms shares.', 'map-drives.ps1', 'powershell',
            "\$shares = @{\n    'S:' = '\\\\LFD-SRV01\\Scans'\n    'F:' = '\\\\LFD-SRV01\\Forms'\n}\n\nforeach (\$letter in \$shares.Keys) {\n    if (-not (Test-Path \$letter)) {\n        New-PSDrive -Name \$letter.TrimEnd(':') -PSProvider FileSystem -Root \$shares[\$letter] -Persist -Scope Global | Out-Null\n    }\n}\n");
        $this->on(200);
        $this->snippet('Restart Dentrix services', 'For when workstations cannot reach the database.', 'restart-dentrix.ps1', 'powershell',
            "Get-Service -Name 'Dentrix*' | Restart-Service -Force\nGet-Service -Name 'Dentrix*' | Format-Table Name, Status\n");
        $this->upload('Phone extensions.csv', 'Desk phone extensions, printed for the front desk.', "Name,Extension,Location\nFront desk 1,103,Main Office\nFront desk 2,104,Main Office\nRachel Kim,102,Main Office\nBilling,111,Main Office\nWestside front desk,203,Westside Clinic\n", 'text/csv');

        // Checklists.
        $offboard = $this->template('Employee offboarding');
        $onboard = $this->template('Employee onboarding');
        $setup = $this->template('Computer setup');
        $this->on(3);
        $this->checklist($offboard, $this->people['Tyler Brooks'], 4, 'marcus', now()->addDays(4)->toDateString());
        $this->on(5);
        $this->checklist($onboard, $this->people['Sofia Alvarez'], 6, 'jordan', now()->addDays(3)->toDateString());
        $this->on(4);
        $this->checklist($setup, $this->assets['lt10'], 12, 'jordan');
        $this->on(60);
        $this->checklist($offboard, $this->people['Kevin Doyle'], 9, 'priya');

        $this->tasks([
            ['Order a replacement UPS battery for the IT closet', 6, 'marcus', 'The Smart-UPS self test reported a weak battery.'],
            ['Collect Kevin Doyle\'s iPhone', -12, 'priya', 'He left two months ago and still has the office phone.'],
            ['Follow up with AT&T on the Westside fiber install', 9, 'dana', null],
            ['Renew Adobe Acrobat seats', 20, 'marcus', 'Five seats, annual. Confirm the count with Rachel first.'],
            ['Replace the lab PC before Windows 10 support ends', 45, 'jordan', null],
            ['Swap the toner in the front desk printer', -30, 'jordan', null, true],
        ]);
    }

    private function lakesideNetworkDoc(): string
    {
        return <<<'MD'
## Summary

Two offices joined by an IPsec tunnel. The main office has AT&T fiber with Comcast as failover; Westside has Spectrum.

```mermaid
flowchart TB
  ATT[AT&T fiber 500/500] --> FW[FortiGate 60F lfd-fw01]
  CMC[Comcast 300/35 failover] --> FW
  FW --> SW[USW-Pro-24-PoE lfd-sw01]
  SW --> AP1[U6-Pro reception]
  SW --> AP2[U6-Pro clinical]
  SW --> AP3[U6-Pro break room]
  SW --> SRV[PowerEdge R650 Dentrix]
  SW --> NAS[DS923+ backups]
  SW --> OPS[Operatory PCs 1 to 6]
  FW -.IPsec.- WFW[FortiGate 40F Westside]
  WFW --> WSW[USW-Lite-8-PoE]
```

## VLANs

| VLAN | Name | Subnet | Notes |
| --- | --- | --- | --- |
| 10 | Staff | 10.20.10.0/24 | Office PCs and printers |
| 20 | Clinical | 10.20.20.0/24 | Operatories, imaging, Dentrix server |
| 30 | Voice | 10.20.30.0/24 | Yealink phones |
| 40 | Guest | 10.20.40.0/24 | Patient Wi-Fi |
| 99 | Management | 10.20.99.0/24 | Network gear |

## Key equipment

- Firewall: [[lfd-fw01]]
- Core switch: [[lfd-sw01]]
- Server: [[LFD-SRV01]]
- UPS: [[lfd-ups01]], about 25 minutes of runtime at normal load
MD;
    }

    // Carter & Hale Law.

    private function carter(Organization $org): void
    {
        $this->enter($org, 'carterhale.example');
        $this->on(558);
        $this->lists(['Downtown Office', 'Remote'], ['Attorneys', 'Paralegals', 'Administration', 'Accounting']);
        $this->tagSeries('Carter & Hale tags', 'CHL-', 3, 101, 400);
        $this->orgContacts([['Margaret Hale', 'Managing partner', '(608) 555-0121', true], ['Denise Walker', 'Firm administrator', '(608) 555-0122', false]]);

        $this->employees('(608) 555-0120', [
            ['Margaret Hale', 'Managing Partner', 'Attorneys', 'Downtown Office', 201, 558, '(608) 555-0131'],
            ['Thomas Carter', 'Partner', 'Attorneys', 'Downtown Office', 202, 558, '(608) 555-0132'],
            ['Andrew Feld', 'Senior Associate', 'Attorneys', 'Downtown Office', 203, 558],
            ['Leah Nakamura', 'Associate Attorney', 'Attorneys', 'Downtown Office', 204, 558],
            ['Ryan Ostrowski', 'Associate Attorney', 'Attorneys', 'Downtown Office', 205, 150],
            ['Denise Walker', 'Firm Administrator', 'Administration', 'Downtown Office', 210, 558],
            ['Paula Jimenez', 'Senior Paralegal', 'Paralegals', 'Downtown Office', 211, 558],
            ['Ben Albright', 'Paralegal', 'Paralegals', 'Downtown Office', 212, 558],
            ['Chloe Sanders', 'Paralegal', 'Paralegals', 'Remote', 213, 420],
            ['Victor Lam', 'Legal Assistant', 'Paralegals', 'Downtown Office', 214, 558],
            ['Janet Moore', 'Receptionist', 'Administration', 'Downtown Office', 200, 558],
            ['Howard Kessler', 'Bookkeeper', 'Accounting', 'Downtown Office', 220, 558, null, true],
            ['Evan Pierce', 'Associate Attorney', 'Attorneys', 'Downtown Office', 206, 558],
            ['Monica Reyes', 'Records Clerk', 'Administration', 'Downtown Office', 215, 300],
        ]);
        $this->locationDetails('Downtown Office', ['address_line1' => '25 West Main Street', 'address_line2' => 'Floor 9', 'city' => 'Madison', 'region' => 'WI', 'postal_code' => '53703',
            'country' => 'United States', 'phones' => self::phones('(608) 555-0120', '(608) 555-0129'), 'notes' => 'Building IT contact is the property manager on floor 1.']);

        $this->contract('lenovo-premier', ['vendor' => 'Lenovo', 'name' => 'Lenovo Premier Support, 3 years', 'order_number' => 'LN-4471920', 'contract_number' => 'PREM-88123004', 'coverage' => 'Next business day onsite, Premier technicians', 'bought' => 555, 'years' => 3, 'cost' => 2210]);
        $fd = ['USB-C charger', 'Wireless mouse'];
        $this->equip([
            ['x1a', 'thinkpad-x1', 'CHL-X1-01', 'Downtown Office', 'Partner office 1', 'contract' => 'lenovo-premier', 'custom' => true, 'history' => [['assign', 'Margaret Hale', 550, [...$fd, 'Laptop bag']]]],
            ['x1b', 'thinkpad-x1', 'CHL-X1-02', 'Downtown Office', 'Partner office 2', 'contract' => 'lenovo-premier', 'custom' => true, 'history' => [['assign', 'Thomas Carter', 550, [...$fd, 'Laptop bag']]]],
            ['x1c', 'thinkpad-x1', 'CHL-X1-03', 'Downtown Office', null, 'contract' => 'lenovo-premier', 'custom' => true, 'history' => [['assign', 'Andrew Feld', 550, $fd]]],
            ['t1', 'thinkpad-t14', 'CHL-LT01', 'Downtown Office', null, 'contract' => 'lenovo-premier', 'custom' => true, 'history' => [['assign', 'Leah Nakamura', 550, $fd]]],
            ['t2', 'thinkpad-t14', 'CHL-LT02', 'Downtown Office', null, 'contract' => 'lenovo-premier', 'custom' => true, 'history' => [['assign', 'Evan Pierce', 550, $fd], ['return', 160, 'good', 'Evan Pierce left the firm.'], ['assign', 'Ryan Ostrowski', 148, $fd]]],
            ['t3', 'thinkpad-t14', 'CHL-LT03', 'Downtown Office', null, 'contract' => 'lenovo-premier', 'custom' => true, 'history' => [['assign', 'Denise Walker', 550, $fd]]],
            ['t4', 'thinkpad-t14', 'CHL-LT04', 'Downtown Office', null, 'contract' => 'lenovo-premier', 'custom' => true, 'history' => [['assign', 'Paula Jimenez', 550, $fd]]],
            ['t5', 'thinkpad-t14', 'CHL-LT05', 'Downtown Office', null, 'contract' => 'lenovo-premier', 'custom' => true, 'history' => [['assign', 'Ben Albright', 550, $fd]]],
            ['t6', 'thinkpad-t14', 'CHL-LT06', 'Remote', null, 'bought' => 420, 'vendor' => 'CDW', 'custom' => true, 'history' => [['assign', 'Chloe Sanders', 418, $fd]]],
            ['t7', 'thinkpad-t14', 'CHL-LT07', 'Downtown Office', 'Supply room', 'bought' => 420, 'vendor' => 'CDW', 'custom' => false, 'notes' => 'Spare. Reimaged and ready.'],
            ...collect(range(1, 7))->map(fn ($n) => ['mon'.$n, 'thinkvision-t24i', null, 'Downtown Office', null, 'bought' => 555, 'vendor' => 'CDW',
                'history' => [['assign', ['Margaret Hale', 'Thomas Carter', 'Andrew Feld', 'Leah Nakamura', 'Denise Walker', 'Paula Jimenez', 'Ben Albright'][$n - 1], 550]]])->all(),
            ...collect(range(1, 4))->map(fn ($n) => ['dock'.$n, 'thinkpad-dock', null, 'Downtown Office', null, 'bought' => 555, 'vendor' => 'CDW',
                'history' => [['assign', ['Margaret Hale', 'Thomas Carter', 'Denise Walker', 'Paula Jimenez'][$n - 1], 550]]])->all(),
            ['mfp', 'hp-m528', 'CHL-MFP01', 'Downtown Office', 'Copy room', 'bought' => 540, 'vendor' => 'CDW', 'ip' => '10.30.10.20', 'notes' => 'Scan to email and scan to the DMS. Service contract with the copier dealer.'],
            ['fw', 'fg40f', 'chl-fw01', 'Downtown Office', 'Server closet', 'bought' => 555, 'vendor' => 'Fortinet', 'ip' => '10.30.99.1'],
            ['sw', 'usw-lite-16', 'chl-sw01', 'Downtown Office', 'Server closet', 'bought' => 555, 'vendor' => 'Ubiquiti', 'ip' => '10.30.99.2'],
            ['ap1', 'u6-pro', 'chl-ap01', 'Downtown Office', 'Conference room', 'bought' => 555, 'vendor' => 'Ubiquiti', 'ip' => '10.30.99.11'],
            ['ap2', 'u6-pro', 'chl-ap02', 'Downtown Office', 'Paralegal area', 'bought' => 555, 'vendor' => 'Ubiquiti', 'ip' => '10.30.99.12'],
            ['nas', 'ds923', 'chl-nas01', 'Downtown Office', 'Server closet', 'bought' => 500, 'vendor' => 'CDW', 'ip' => '10.30.10.10', 'notes' => 'Scans archive and local backup of the document management system.'],
            ['pp', 'pp-24', 'chl-pp01', 'Downtown Office', 'Server closet', 'bought' => 555, 'vendor' => 'CDW'],
            ['ups', 'smart-ups', 'chl-ups01', 'Downtown Office', 'Server closet', 'bought' => 555, 'vendor' => 'CDW'],
        ]);
        $this->leaves('Evan Pierce', 160);

        $this->on(540);
        $office = Location::where('name', 'Downtown Office')->first();
        $vlans = $this->vlans($office, [[10, 'Staff', null], [40, 'Guest', 'Visitors in the conference room'], [99, 'Management', null]]);
        $this->subnets($office, $vlans, '10.30', [10 => 'Office LAN', 40 => 'Guest Wi-Fi', 99 => 'Management']);
        $circuit = Circuit::create(['vendor_id' => $this->vendors['Spectrum']->getKey(), 'circuit_id' => 'SBI-30281177', 'kind' => 'internet', 'speed' => '500 Mbps / 35 Mbps', 'status' => 'active',
            'a_location_id' => $office->getKey(), 'a_asset_id' => $this->assets['fw']->getKey(), 'account_number' => '8352100331044', 'monthly_cost' => 139.99, 'installed_on' => now()->toDateString()]);
        $this->ports('sw', [[1, 'Uplink', 'rj45', 'is_uplink' => true, 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 40]],
            [2, 'AP conference', 'rj45', 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 40], 'poe' => 'poe_plus', 'far' => ['ap1', 1]],
            [3, 'AP paralegal', 'rj45', 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 40], 'poe' => 'poe_plus', 'far' => ['ap2', 1]],
            [4, 'Copier', 'rj45', 'mode' => 'access', 'native' => 10, 'far' => ['mfp', null]], [5, 'NAS', 'rj45', 'mode' => 'access', 'native' => 10, 'far' => ['nas', 1]]], $vlans);
        $this->ports('fw', [[1, 'wan', 'rj45', 'is_uplink' => true, 'circuit' => $circuit], [3, 'lan1', 'rj45', 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 40], 'far' => ['sw', 1]]], $vlans);
        Circuit::create(['vendor_id' => $this->vendors['Comcast']->getKey(), 'circuit_id' => 'CBE-55102948', 'kind' => 'internet', 'speed' => '300 Mbps / 30 Mbps', 'status' => 'active',
            'a_location_id' => $office->getKey(), 'a_asset_id' => $this->assets['fw']->getKey(), 'account_number' => '8771402260', 'monthly_cost' => 119.95, 'installed_on' => now()->toDateString(),
            'notes' => 'Backup internet on wan2. The FortiGate fails over to it when Spectrum drops.']);
        // A 10U cabinet on the closet wall: everything here is shallow enough to sit in it.
        $room = Room::updateOrCreate(['name' => 'Server closet', 'location_id' => $office->getKey()], ['floor' => '3', 'notes' => 'Off the copy room. Shares a circuit with the copier; do not add space heaters.']);
        $rack = Rack::create(['name' => 'CHL-WALL1', 'location_id' => $office->getKey(), 'room_id' => $room->getKey(), 'type' => 'enclosed', 'height_u' => 10, 'numbering' => 'bottom', 'depth_in' => 15,
            'notes' => 'Wall mounted 10U cabinet, 15 inches deep, locking glass door. Key on the firm administrator\'s ring.']);
        $this->rackUp($rack, [['pp', 10, 1, 'half'], ['sw', 9, 1, 'half'], ['ups', 1, 2, 'half']], [['Firewall and NAS', 6, 2, ['fw', 'nas']]]);

        $this->on(550);
        $m365 = $this->license(['Microsoft 365', 'Microsoft', 'productivity'], ['name' => 'Business Premium', 'kind' => 'user', 'seats' => 15, 'vendor' => 'Pax8', 'term' => 'year', 'expires' => 176, 'auto_renew' => true, 'cost' => 3960]);
        $this->seats($m365, collect($this->people)->filter(fn (Employee $e) => $e->account_enabled)->keys()->all(), 548);
        $clio = $this->license(['Clio Manage', 'Clio', 'business'], ['name' => 'Advanced', 'kind' => 'user', 'seats' => 10, 'term' => 'year', 'expires' => 63, 'auto_renew' => true, 'cost' => 9480]);
        $this->seats($clio, ['Margaret Hale', 'Thomas Carter', 'Andrew Feld', 'Leah Nakamura', 'Ryan Ostrowski', 'Paula Jimenez', 'Ben Albright', 'Chloe Sanders', 'Denise Walker'], 540);
        $acrobat = $this->license(['Adobe Acrobat Pro', 'Adobe', 'productivity'], ['name' => 'Teams, annual', 'kind' => 'user', 'seats' => 6, 'vendor' => 'CDW', 'term' => 'year', 'expires' => 88, 'auto_renew' => true, 'cost' => 1727.28]);
        $this->seats($acrobat, ['Paula Jimenez', 'Ben Albright', 'Victor Lam', 'Chloe Sanders', 'Denise Walker', 'Monica Reyes'], 290);

        $this->services([
            ['carterhale.example', 'domain', 'Cloudflare', 'year', 10.44, 520, 33, true, ['dns_host' => 'Cloudflare']],
            ['Client portal hosting', 'hosting', null, 'year', 480, 520, 21, true, ['provider_id' => 'clp-chl-2207', 'notes' => 'Secure document portal for clients, hosted by the vendor.']],
            ['Wildcard certificate', 'certificate', 'Sectigo', 'year', 249, 520, 96, false, ['hostnames' => "*.carterhale.example\ncarterhale.example"]],
            ['Microsoft 365 tenant', 'subscription', 'Pax8', 'month', 330, 550, 19, true, ['quantity' => 15]],
            ['Copier service agreement', 'support', null, 'year', 1180, 540, 160, true, ['reference' => 'CSA-55021']],
        ]);

        $this->on(530);
        $office = $this->space('Office', 'Network, printing and compliance at the firm', "How the office is set up and the steps the staff ask for.\n");
        $this->page('Office network', "The Downtown Office runs on a FortiGate 40F [[chl-fw01]] and a USW-Lite-16-PoE [[chl-sw01]].\n\n```mermaid\nflowchart LR\n  ISP[Spectrum 500/35] --> FW[chl-fw01]\n  FW --> SW[chl-sw01]\n  SW --> AP[Two U6-Pro access points]\n  SW --> MFP[HP M528 copier]\n  SW --> NAS[DS923+]\n```\n\nGuest Wi-Fi is on VLAN 40 and reaches the internet only.\n", $office, 1);
        $this->page('Scanning to the document system', "The copier [[CHL-MFP01]] scans to `\\\\chl-nas01\\Scans\\<initials>`. Clio picks files up from there every 5 minutes.\n\nIf scans stop arriving, check the service account password on the copier first; it expires every 180 days.\n", $office, 2);
        $this->page('Ethics wall procedure', "When a conflict wall is ordered:\n\n1. Denise Walker opens a change in TekStacks naming the matter.\n2. Remove the walled staff from the matter's Clio group and the matching folder ACL.\n3. Record both in the change, with the ticket.\n", $office, 3);

        $this->change(['title' => 'Ethics wall for the Northbrook matter', 'reason' => 'Conflict wall ordered by the managing partner.', 'status' => 'done', 'days' => 47, 'by' => 'marcus', 'requested_by' => 'Margaret Hale',
            'targets' => [['kind' => 'group', 'label' => 'Clio group Matter 2291 team'], ['kind' => 'acl', 'label' => '\\\\chl-nas01\\Matters\\2291 Northbrook']]]);
        $this->change(['title' => 'Offboard Evan Pierce', 'reason' => 'Associate left the firm.', 'status' => 'done', 'days' => 160, 'by' => 'priya',
            'targets' => [['kind' => 'account', 'label' => 'evan.pierce@carterhale.example'], ['kind' => 'equipment', 'record' => 't2']]]);
        $this->change(['title' => 'Replace copier scan service account password', 'reason' => 'Password expires in 10 days.', 'status' => 'planned', 'days' => -8, 'by' => 'jordan', 'targets' => [['kind' => 'equipment', 'record' => 'mfp']]]);

        $this->on(300);
        $this->snippet('Reconnect the scan folder', 'Remaps the copier scan share on a paralegal laptop.', 'scan-folder.cmd', 'dos',
            "net use S: /delete /y\nnet use S: \\\\chl-nas01\\Scans /persistent:yes\n");
        $this->on(161);
        $this->checklist($this->template('Employee offboarding'), $this->people['Evan Pierce'], 99, 'priya');

        $this->tasks([
            ['Quote a second NAS for offsite backup', 14, 'marcus', null],
            ['Check the copier scan folder permissions', 3, 'jordan', null],
        ]);
    }

    // Maple Grove Academy.

    private function maple(Organization $org): void
    {
        $this->enter($org, 'maplegroveacademy.example');
        $this->on(318);
        $this->lists(['Main Building', 'Library', 'Gymnasium', 'Early Learning Center', 'Riverbend Campus'], ['Administration', 'Lower School', 'Middle School', 'Specials', 'Facilities']);
        $this->tagSeries('Maple Grove tags', 'MGA-', 5, 1, 9999);
        $this->orgContacts([['Patricia Lowell', 'Head of school', '(920) 555-0110', false], ['Gregory Tan', 'Business manager', '(920) 555-0111', true]]);

        $this->employees('(920) 555-0110', [
            ['Patricia Lowell', 'Head of School', 'Administration', 'Main Building', 100, 318],
            ['Gregory Tan', 'Business Manager', 'Administration', 'Main Building', 101, 318],
            ['Sandra Ortiz', 'Admissions Director', 'Administration', 'Main Building', 102, 318],
            ['Linda Park', 'Kindergarten Teacher', 'Lower School', 'Main Building', 110, 318],
            ['Amy Whitaker', 'First Grade Teacher', 'Lower School', 'Main Building', 111, 318],
            ['Jessica Nolan', 'Second Grade Teacher', 'Lower School', 'Main Building', 112, 318],
            ['Brian Kowalski', 'Third Grade Teacher', 'Lower School', 'Main Building', 113, 318],
            ['Rebecca Stone', 'Sixth Grade Science Teacher', 'Middle School', 'Main Building', 120, 318],
            ['Michael Grant', 'Middle School Math Teacher', 'Middle School', 'Main Building', 121, 318],
            ['Elaine Fischer', 'Middle School English Teacher', 'Middle School', 'Main Building', 122, 318],
            ['Hector Salazar', 'Physical Education Teacher', 'Specials', 'Gymnasium', 130, 318],
            ['Wendy Larsen', 'Librarian', 'Specials', 'Library', 131, 318],
            ['Oscar Diaz', 'Facilities Manager', 'Facilities', 'Main Building', 140, 318],
            ['Fiona McBride', 'Art Teacher', 'Specials', 'Main Building', 132, 200],
        ]);
        $this->locationDetails('Main Building', ['address_line1' => '1400 Maple Grove Road', 'city' => 'Green Bay', 'region' => 'WI', 'postal_code' => '54311', 'country' => 'United States',
            'phones' => self::phones('(920) 555-0110', '(920) 555-0119')]);
        $this->locationDetails('Library', ['address_line1' => '1410 Maple Grove Road', 'city' => 'Green Bay', 'region' => 'WI', 'postal_code' => '54311', 'country' => 'United States']);
        $this->locationDetails('Early Learning Center', ['address_line1' => '215 Harbor Lane', 'city' => 'Green Bay', 'region' => 'WI', 'postal_code' => '54301', 'country' => 'United States']);
        $this->locationDetails('Riverbend Campus', ['address_line1' => '900 Riverbend Drive', 'city' => 'De Pere', 'region' => 'WI', 'postal_code' => '54115', 'country' => 'United States']);

        $this->contract('dell-teacher', ['vendor' => 'Dell', 'name' => 'Dell ProSupport, 4 years (teacher laptops)', 'order_number' => 'DL-8120377', 'contract_number' => 'PS-60914482', 'coverage' => 'Next business day onsite', 'bought' => 300, 'years' => 4, 'cost' => 1290]);
        $this->equip([
            ...collect(range(1, 6))->map(fn ($n) => ['t'.$n, 'latitude-3540', sprintf('MGA-T%02d', $n), 'Main Building', null, 'contract' => 'dell-teacher', 'vendor' => 'Dell',
                'history' => [['assign', ['Linda Park', 'Amy Whitaker', 'Jessica Nolan', 'Rebecca Stone', 'Michael Grant', 'Elaine Fischer'][$n - 1], 296, ['USB-C charger']]]])->all(),
            ['adm1', 'macbook-air', 'MGA-ADM01', 'Main Building', 'Head office', 'bought' => 300, 'vendor' => 'Apple', 'history' => [['assign', 'Patricia Lowell', 296, ['USB-C charger']]]],
            ['adm2', 'latitude-5440', 'MGA-ADM02', 'Main Building', 'Business office', 'bought' => 300, 'vendor' => 'Dell', 'history' => [['assign', 'Gregory Tan', 296, ['USB-C charger', 'Wireless mouse']]]],
            ...collect(range(1, 10))->map(fn ($n) => ['cb'.$n, 'chromebook', sprintf('MGA-CB%02d', $n), 'Library', 'Chromebook cart A', 'dept' => 'Middle School', 'bought' => 310, 'vendor' => 'CDW',
                'history' => $n === 7 ? [['status', 'In repair', 18, 'Cracked screen. Waiting on a replacement panel.']] : []])->all(),
            ...collect(range(1, 3))->map(fn ($n) => ['ipad'.$n, 'ipad', sprintf('MGA-IP%02d', $n), 'Main Building', null, 'bought' => 300, 'vendor' => 'Apple',
                'history' => [['assign', ['Linda Park', 'Amy Whitaker', 'Jessica Nolan'][$n - 1], 290]]])->all(),
            ...collect(range(1, 3))->map(fn ($n) => ['proj'.$n, 'epson-projector', null, 'Main Building', ['Room 104', 'Room 201', 'Room 202'][$n - 1], 'bought' => 305, 'vendor' => 'CDW'])->all(),
            ['prn', 'brother-l8360', 'MGA-PRN01', 'Main Building', 'Office workroom', 'bought' => 300, 'vendor' => 'CDW', 'ip' => '10.40.10.20'],
            ['fw', 'fg60f', 'mga-fw01', 'Main Building', 'MDF', 'bought' => 315, 'vendor' => 'Fortinet', 'ip' => '10.40.99.1'],
            ['sw', 'usw-pro-48', 'mga-sw01', 'Main Building', 'MDF', 'bought' => 315, 'vendor' => 'Ubiquiti', 'ip' => '10.40.99.2'],
            ['pp1', 'pp-24', 'mga-pp01', 'Main Building', 'MDF', 'bought' => 315, 'vendor' => 'CDW'],
            ['pp2', 'pp-24', 'mga-pp02', 'Main Building', 'MDF', 'bought' => 315, 'vendor' => 'CDW'],
            ['ups', 'smart-ups', 'mga-ups01', 'Main Building', 'MDF', 'bought' => 315, 'vendor' => 'CDW'],
            ...collect(range(1, 3))->map(fn ($n) => ['ap'.$n, 'u6-pro', 'mga-ap0'.$n, ['Main Building', 'Library', 'Gymnasium'][$n - 1], 'Ceiling', 'bought' => 315, 'vendor' => 'Ubiquiti', 'ip' => '10.40.99.1'.$n])->all(),
        ]);

        $this->on(315);
        $building = Location::where('name', 'Main Building')->first();
        $vlans = $this->vlans($building, [[10, 'Staff', null], [20, 'Students', 'Chromebooks and iPads, content filtered'], [40, 'Guest', null], [99, 'Management', null]]);
        $this->subnets($building, $vlans, '10.40', [10 => 'Staff', 20 => 'Students', 40 => 'Guest Wi-Fi', 99 => 'Management']);
        $circuit = Circuit::create(['vendor_id' => $this->vendors['ATT']->getKey(), 'circuit_id' => 'BBEC.553019..ATI', 'kind' => 'internet', 'speed' => '1 Gbps / 1 Gbps', 'status' => 'active',
            'a_location_id' => $building->getKey(), 'a_asset_id' => $this->assets['fw']->getKey(), 'account_number' => '287301660219', 'monthly_cost' => 250, 'installed_on' => now()->toDateString(), 'notes' => 'E-Rate funded.']);
        $this->ports('sw', [[1, 'Uplink', 'rj45', 'is_uplink' => true, 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 20, 40]],
            ...collect(range(1, 3))->map(fn ($n) => [1 + $n, 'AP '.$n, 'rj45', 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 20, 40], 'poe' => 'poe_plus', 'far' => ['ap'.$n, 1]])->all(),
            [5, 'Office printer', 'rj45', 'mode' => 'access', 'native' => 10, 'far' => ['prn', null]]], $vlans);
        $this->ports('fw', [[1, 'wan1', 'rj45', 'is_uplink' => true, 'circuit' => $circuit], [4, 'internal1', 'rj45', 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 20, 40], 'far' => ['sw', 1]]], $vlans);
        $library = Location::where('name', 'Library')->first();
        Circuit::create(['owned' => true, 'circuit_id' => 'DF-MGA-0007', 'kind' => 'dark_fiber', 'speed' => '10 Gbps', 'status' => 'active',
            'a_location_id' => $building->getKey(), 'a_asset_id' => $this->assets['sw']->getKey(), 'z_location_id' => $library->getKey(),
            'installed_on' => now()->toDateString(), 'notes' => 'Direct burial under the courtyard, 36 inches deep. Single mode, 2 strands.']);
        // The two campuses across town reach the main building over one Metro Ethernet network.
        $campus = app(PrivateNetworks::class)->add(null, ['name' => 'Campus network', 'kind' => 'vpls', 'notes' => 'Metro Ethernet from Spectrum.']);
        foreach ([
            [$building, '70.VPLS.118420..TWCC', '1 Gbps', 420, $this->assets['fw']],
            [Location::where('name', 'Early Learning Center')->sole(), '70.VPLS.118421..TWCC', '200 Mbps', 260, null],
            [Location::where('name', 'Riverbend Campus')->sole(), '70.VPLS.118422..TWCC', '500 Mbps', 310, null],
        ] as [$site, $id, $speed, $cost, $equipment]) {
            app(Circuits::class)->add(null, ['vendor_id' => $this->vendors['Spectrum']->getKey(), 'circuit_id' => $id, 'kind' => 'vpls', 'speed' => $speed, 'status' => 'active',
                'a_location_id' => $site->getKey(), 'a_asset_id' => $equipment?->getKey(), 'private_network_id' => $campus->getKey(),
                'upstream_circuit_id' => $site->is($building) ? null : $circuit->getKey(),
                'account_number' => '8352100447261', 'monthly_cost' => $cost, 'installed_on' => now()->toDateString()]);
        }
        // A 2-post relay rack in the MDF: patch panels on top, the switch under them, the firewall on a shelf.
        $room = Room::updateOrCreate(['name' => 'MDF', 'location_id' => $building->getKey()], ['floor' => '1', 'notes' => 'Inside the facilities office. Oscar Diaz has the key.']);
        $rack = Rack::create(['name' => 'MGA-MDF1', 'location_id' => $building->getKey(), 'room_id' => $room->getKey(), 'type' => 'two_post', 'height_u' => 24, 'numbering' => 'bottom',
            'notes' => '2-post relay rack bolted to the floor, ladder rack overhead to the classroom wings.']);
        $this->rackUp($rack, [['pp1', 24, 1, 'half'], ['pp2', 23, 1, 'half'], ['sw', 21, 1, 'half'], ['ups', 1, 2, 'half']], [['Firewall', 18, 2, ['fw']]]);

        $this->on(310);
        $a3 = $this->license(['Microsoft 365', 'Microsoft', 'productivity'], ['name' => 'A3 for faculty', 'kind' => 'user', 'seats' => 20, 'vendor' => 'Pax8', 'term' => 'year', 'expires' => 270, 'auto_renew' => true, 'cost' => 1560]);
        $this->seats($a3, array_keys($this->people), 305);
        $filter = $this->license(['GoGuardian Admin', 'GoGuardian', 'security'], ['name' => 'Content filtering', 'kind' => 'device', 'seats' => 12, 'term' => 'year', 'expires' => 44, 'auto_renew' => false, 'cost' => 96]);
        $this->deviceSeats($filter, ['cb1', 'cb2', 'cb3', 'cb4', 'cb5', 'cb6', 'cb7', 'cb8', 'cb9', 'cb10']);
        $cc = $this->license(['Adobe Creative Cloud', 'Adobe', 'design'], ['name' => 'Education, named user', 'kind' => 'user', 'seats' => 2, 'term' => 'year', 'expires' => 131, 'auto_renew' => true, 'cost' => 840]);
        $this->seats($cc, ['Fiona McBride', 'Sandra Ortiz'], 200);

        $this->services([
            ['maplegroveacademy.example', 'domain', 'Cloudflare', 'year', 10.44, 300, 58, true, ['dns_host' => 'Cloudflare']],
            ['Parent portal certificate', 'certificate', 'Sectigo', 'year', 89, 300, 27, false, ['hostnames' => 'portal.maplegroveacademy.example']],
            ['School website hosting', 'hosting', null, 'year', 600, 300, 16, true, ['provider_id' => 'fs-mga-1180', 'notes' => 'Finalsite school website and calendar.']],
            ['E-Rate internet contract', 'support', 'ATT', '3_years', 9000, 310, 210, false, ['reference' => 'FRN 2591044321']],
        ]);

        $this->on(300);
        $classrooms = $this->space('Classroom technology', 'Projectors, laptops and Chromebook carts', "What every classroom has and how to look after it.\n");
        $this->page('Classroom technology guide', "Every classroom has a projector and a teacher laptop.\n\n- Projectors: Epson PowerLite 1485Fi, wireless casting through the Epson iProjection app.\n- Teacher laptops: Dell Latitude 3540.\n- K to 2 classrooms also have an iPad for the teacher.\n\nReport problems to Oscar Diaz or open a ticket with Summit IT.\n", $classrooms, 1);
        $this->page('Chromebook cart procedures', "Cart A lives in the library. Wendy Larsen checks it out to classes.\n\n1. Count the Chromebooks when the cart comes back.\n2. Plug every one in.\n3. Report damage the same day so it can go in TekStacks.\n", $classrooms, 2);

        $this->change(['title' => 'Turn on GoGuardian for the Chromebook cart', 'reason' => 'Content filtering required for student devices.', 'status' => 'done', 'days' => 290, 'by' => 'priya', 'targets' => [['kind' => 'equipment', 'record' => 'cb1'], ['kind' => 'other', 'label' => 'Google Admin OU Students/Cart A']]]);
        $this->change(['title' => 'Summer firmware updates for the access points', 'reason' => 'Patch while school is out.', 'status' => 'done', 'days' => 70, 'by' => 'jordan', 'targets' => [['kind' => 'equipment', 'record' => 'ap1'], ['kind' => 'equipment', 'record' => 'ap2'], ['kind' => 'equipment', 'record' => 'ap3']]]);

        $this->on(280);
        $this->snippet('Powerwash a Chromebook', 'Steps to reset a student Chromebook before it goes back on the cart.', 'powerwash.md', 'markdown',
            "1. Sign out.\n2. Press Ctrl + Alt + Shift + R.\n3. Choose Restart, then Powerwash.\n4. Sign in once with the enrollment account so it re-enrolls in Google Admin.\n");
        $this->on(200);
        $this->checklist($this->template('Employee onboarding'), $this->people['Fiona McBride'], 99, 'jordan');

        $this->on(20);
        $planned = app(Circuits::class)->add(null, ['vendor_id' => $this->vendors['Spectrum']->getKey(), 'kind' => 'internet', 'internet_service' => 'dedicated', 'speed' => '2 Gbps / 2 Gbps', 'status' => 'planned',
            'a_location_id' => $building->getKey(), 'a_asset_id' => $this->assets['fw']->getKey(), 'replaces_circuit_id' => $circuit->getKey(), 'monthly_cost' => 340,
            'planned_install_on' => $this->realNow->copy()->addDays(200)->toDateString(), 'notes' => 'Goes live before the AT&T contract ends. Spectrum brings the fiber in through the MDF.']);
        app(RecordFiles::class)->attach(null, $planned, $this->upload('Spectrum install order.txt', 'Install order for the new internet circuit.',
            "Install order\n\nCustomer: Maple Grove Academy\nSite: 1400 Maple Grove Road, Green Bay, WI 54311\nService: Dedicated internet, 2 Gbps / 2 Gbps\nMonthly: $340.00\nBuilding entry: MDF, first floor, facilities office\nSite contact: Oscar Diaz, facilities manager\n", 'text/plain'));

        $this->tasks([
            ['Order a replacement screen for Chromebook 7', 2, 'jordan', null],
            ['Renew GoGuardian before the license lapses', 30, 'marcus', null],
        ]);
    }

    // Summit IT's own organization.

    private function summit(Organization $org): void
    {
        $this->enter($org, 'summitit.example');
        $this->on(1005);
        $this->lists(['Summit HQ', 'Field'], ['Service desk', 'Projects', 'Management']);
        $this->tagSeries('Summit tags', 'SIT-', 4, 1, 999);

        $this->employees('(262) 555-0199', [
            ['Dana Whitfield', 'Owner and Lead Engineer', 'Management', 'Summit HQ', 10, 1005, '(262) 555-0190'],
            ['Marcus Chen', 'Service Manager', 'Management', 'Summit HQ', 11, 990, '(262) 555-0191'],
            ['Priya Raman', 'Systems Engineer', 'Projects', 'Summit HQ', 12, 610, '(262) 555-0192'],
            ['Jordan Ellis', 'Field Technician', 'Service desk', 'Field', 13, 190, '(262) 555-0193'],
            ['Chris Navarro', 'Help Desk Technician', 'Service desk', 'Summit HQ', 14, 420],
        ]);
        $this->locationDetails('Summit HQ', ['address_line1' => '300 North Corporate Drive', 'address_line2' => 'Suite 120', 'city' => 'Brookfield', 'region' => 'WI',
            'postal_code' => '53045', 'country' => 'United States', 'phone' => '(262) 555-0199']);

        $fd = ['USB-C charger', 'Wireless mouse'];
        $this->equip([
            ['l1', 'latitude-9440', 'SIT-LT01', 'Summit HQ', null, 'bought' => 400, 'vendor' => 'Dell', 'custom' => true, 'history' => [['assign', 'Dana Whitfield', 398, [...$fd, 'Stylus']]]],
            ['l2', 'macbook-pro', 'SIT-MBP01', 'Summit HQ', null, 'bought' => 400, 'vendor' => 'Apple', 'history' => [['assign', 'Marcus Chen', 398, $fd]]],
            ['l3', 'latitude-7440', 'SIT-LT02', 'Summit HQ', null, 'bought' => 600, 'vendor' => 'Dell', 'custom' => true, 'history' => [['assign', 'Priya Raman', 598, $fd]]],
            ['l4', 'thinkpad-t14', 'SIT-LT03', 'Field', null, 'bought' => 192, 'vendor' => 'CDW', 'custom' => true, 'history' => [['assign', 'Jordan Ellis', 189, [...$fd, 'Laptop bag']]]],
            ['l5', 'latitude-7440', 'SIT-LT04', 'Summit HQ', null, 'bought' => 420, 'vendor' => 'Dell', 'custom' => true, 'history' => [['assign', 'Chris Navarro', 418, $fd]]],
            ...collect(range(1, 3))->map(fn ($n) => ['ln'.$n, 'latitude-5440', 'SIT-LN0'.$n, 'Summit HQ', 'Loaner shelf', 'bought' => 380, 'vendor' => 'Dell', 'loaner' => true, 'notes' => 'Client loaner pool.'])->all(),
            ['m1', 'p2723qe', null, 'Summit HQ', null, 'bought' => 400, 'vendor' => 'Dell', 'history' => [['assign', 'Dana Whitfield', 398]]],
            ['m2', 'p2423d', null, 'Summit HQ', null, 'bought' => 600, 'vendor' => 'Dell', 'history' => [['assign', 'Priya Raman', 598]]],
            ['m3', 'p2423d', null, 'Summit HQ', null, 'bought' => 420, 'vendor' => 'Dell', 'history' => [['assign', 'Chris Navarro', 418]]],
            ['fw', 'fg40f', 'sit-fw01', 'Summit HQ', 'Network closet', 'bought' => 900, 'vendor' => 'Fortinet', 'ip' => '10.10.99.1'],
            ['sw', 'usw-lite-8', 'sit-sw01', 'Summit HQ', 'Network closet', 'bought' => 900, 'vendor' => 'Ubiquiti', 'ip' => '10.10.99.2'],
            ['nas', 'ds923', 'sit-nas01', 'Summit HQ', 'Network closet', 'bought' => 700, 'vendor' => 'CDW', 'ip' => '10.10.10.10', 'notes' => 'Imaging share and ISO library for the bench.'],
            ['ups', 'smart-ups', 'sit-ups01', 'Summit HQ', 'Network closet', 'bought' => 900, 'vendor' => 'CDW'],
            ['pve', 'r650', 'sit-pve01', 'Summit HQ', 'Network closet', 'bought' => 880, 'vendor' => 'Dell', 'ip' => '10.10.10.20', 'notes' => 'Proxmox host for the PSA server and lab firewalls.'],
        ]);
        $hq = Location::where('name', 'Summit HQ')->first();
        Circuit::create(['vendor_id' => $this->vendors['Spectrum']->getKey(), 'circuit_id' => 'SBI-10442093', 'kind' => 'internet', 'speed' => '1 Gbps / 35 Mbps', 'status' => 'active',
            'a_location_id' => $hq->getKey(), 'a_asset_id' => $this->assets['fw']->getKey(), 'account_number' => '8352100119870', 'monthly_cost' => 199.99, 'installed_on' => now()->toDateString()]);
        // An open 4-post frame: the network up top, the bench NAS and firewall on a shelf, room left for client builds.
        $room = Room::updateOrCreate(['name' => 'Network closet', 'location_id' => $hq->getKey()], ['floor' => '1', 'notes' => 'Next to the bench. Spare rack space is used to burn in client servers.']);
        $rack = Rack::create(['name' => 'SIT-R1', 'location_id' => $hq->getKey(), 'room_id' => $room->getKey(), 'type' => 'four_post', 'height_u' => 18, 'numbering' => 'bottom', 'depth_in' => 30,
            'notes' => '18U open frame on casters.']);
        $this->rackUp($rack, [['sw', 18, 1, 'half'], ['ups', 1, 2, 'full']], [['Firewall and NAS', 15, 2, ['fw', 'nas']]]);

        $this->on(890);
        $hq = Location::where('name', 'Summit HQ')->first();
        $vlans = $this->vlans($hq, [[10, 'Office', null], [50, 'Bench', 'Isolated network for client machines on the bench'], [99, 'Management', null]]);
        $this->subnets($hq, $vlans, '10.10', [10 => 'Office', 50 => 'Bench', 99 => 'Management']);
        $this->ports('sw', [[1, 'Uplink', 'rj45', 'is_uplink' => true, 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 50]], [8, 'Bench', 'rj45', 'mode' => 'access', 'native' => 50]], $vlans);
        $this->ports('fw', [[3, 'lan1', 'rj45', 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 50], 'far' => ['sw', 1]]], $vlans);
        // The bench Proxmox host and what runs on it.
        $lab = Cluster::create(['name' => 'Summit lab', 'platform' => 'proxmox', 'location_id' => $hq->getKey(), 'management_url' => 'https://sit-pve01.summitit.example:8006',
            'notes' => 'One node for now; a second R650 joins when the PSA moves off the bench.']);
        $this->assets['pve']->forceFill(['specs' => [...$this->assets['pve']->specs, 'os' => 'Proxmox VE 8.2', 'hypervisor' => 'proxmox', 'cpu_cores' => 16, 'ram' => '128 GB'],
            'cluster_id' => $lab->getKey()])->save();
        $office = Subnet::where('network', '10.10.10.0/24')->firstOrFail();
        foreach ([
            ['vm', 'sit-psa01', 'Ubuntu Server', '24.04 LTS', null, 4, 16, '200 GB', '10.10.10.31', 'The PSA and ticketing server.'],
            ['vm', 'sit-docs01', 'Windows Server', '2025', null, 2, 8, '120 GB', '10.10.10.32', 'Backs up client documentation exports nightly.'],
            ['appliance', 'sit-fwlab01', 'FortiGate VM', '7.4.3', 'Fortinet', 1, 2, '32 GB', '10.10.10.33', 'Lab firewall for testing client configs before they go live.'],
        ] as [$kind, $name, $os, $version, $vendor, $vcpus, $memory, $disks, $ip, $notes]) {
            $vm = VirtualMachine::create(['kind' => $kind, 'name' => $name, 'hostname' => $name.'.summitit.example', 'cluster_id' => $lab->getKey(), 'host_asset_id' => $this->assets['pve']->getKey(),
                'os' => $os, 'os_version' => $version, 'vendor_id' => $vendor ? $this->vendors[$vendor]->getKey() : null, 'vcpus' => $vcpus, 'memory_gb' => $memory, 'disks' => $disks, 'notes' => $notes]);
            $office->addresses()->make(['address' => $ip, 'kind' => 'static', 'virtual_machine_id' => $vm->getKey(), 'hostname' => $vm->hostname])->save();
        }

        $this->on(950);
        $ninja = $this->license(['NinjaOne RMM', 'NinjaOne', 'business'], ['name' => 'Endpoint management', 'kind' => 'device', 'seats' => 250, 'term' => 'month', 'expires' => 21, 'auto_renew' => true, 'cost' => 875]);
        $this->deviceSeats($ninja, ['l1', 'l2', 'l3', 'l4', 'l5']);
        $m365 = $this->license(['Microsoft 365', 'Microsoft', 'productivity'], ['name' => 'Business Premium', 'kind' => 'user', 'seats' => 6, 'vendor' => 'Pax8', 'term' => 'year', 'expires' => 230, 'auto_renew' => true, 'cost' => 1584]);
        $this->seats($m365, array_keys($this->people), 940);

        $this->services([
            ['summitit.example', 'domain', 'Cloudflare', 'year', 10.44, 1000, 24, true, ['dns_host' => 'Cloudflare']],
            ['Remote support portal certificate', 'certificate', 'Sectigo', 'year', 89, 700, 9, false, ['hostnames' => 'help.summitit.example']],
            ['Website hosting', 'hosting', null, 'month', 29, 900, 13, true, ['provider_id' => 'wpe-summitit', 'notes' => 'Marketing site on managed WordPress hosting.']],
            ['Microsoft 365 tenant', 'subscription', 'Pax8', 'month', 132, 1000, 19, true, ['quantity' => 6]],
            ['Business insurance (cyber liability)', 'other', null, 'year', 2350, 365, 64, false, ['reference' => 'CYB-4482019']],
        ]);

        $this->on(990);
        $internal = $this->space('Internal', 'Our own runbooks, standards and on call schedule', "How Summit IT works.\n");
        $this->page('Client onboarding runbook', "## Week one\n\n1. Add the client in TekStacks and set up their tag series.\n2. Walk the site: photograph every closet, record racks, switches and circuits.\n3. Import employees from Entra or the spreadsheet.\n4. Tag and add every computer, with serial and warranty.\n\n## Week two\n\n1. Document VLANs and subnets.\n2. Write the network overview page with a diagram.\n3. Add domains, certificates and subscriptions to Services so renewals show on the calendar.\n\n```mermaid\nflowchart LR\n  A[Signed agreement] --> B[Site walk]\n  B --> C[Equipment and people]\n  C --> D[Network]\n  D --> E[Services and renewals]\n  E --> F[Handover meeting]\n```\n", $internal, 1);
        $this->page('Standard laptop build', "Every laptop we deploy gets:\n\n- Windows 11 Pro, latest feature update\n- Intune enrollment and BitLocker, key escrowed to Entra\n- NinjaOne agent and Bitdefender\n- Microsoft 365 apps and Adobe Acrobat Reader\n\nUse the **Computer setup** checklist on the equipment page.\n", $internal, 2);
        $this->page('On call rotation', "| Week | Primary | Backup |\n| --- | --- | --- |\n| 1 | Priya Raman | Marcus Chen |\n| 2 | Jordan Ellis | Priya Raman |\n| 3 | Chris Navarro | Jordan Ellis |\n| 4 | Marcus Chen | Dana Whitfield |\n\nThe on call phone forwards from (262) 555-0199 after 6 PM.\n", $internal, 3);

        $this->on(500);
        $this->snippet('Get BitLocker recovery key', 'Shows the recovery password for the system drive. Run as an administrator.', 'get-bitlocker-key.ps1', 'powershell',
            "(Get-BitLockerVolume -MountPoint \$env:SystemDrive).KeyProtector |\n    Where-Object KeyProtectorType -eq 'RecoveryPassword' |\n    Select-Object KeyProtectorId, RecoveryPassword\n");
        $this->on(260);
        $this->snippet('Reset Windows Update', 'Clears the update cache when updates keep failing.', 'reset-windows-update.cmd', 'dos',
            "net stop wuauserv\nnet stop bits\nren %systemroot%\\SoftwareDistribution SoftwareDistribution.old\nnet start bits\nnet start wuauserv\n");

        $this->change(['title' => 'Move the bench to its own VLAN', 'reason' => 'Keep client machines under repair away from the office network.', 'status' => 'done', 'days' => 240, 'by' => 'priya',
            'description' => 'Created VLAN 50 Bench on sit-fw01 with internet only access and moved port 8 on sit-sw01 to it.', 'targets' => [['kind' => 'equipment', 'record' => 'fw'], ['kind' => 'equipment', 'record' => 'sw']]]);

        $this->on(2);
        $this->checklist($this->template('Computer setup'), $this->assets['ln2'], 5, 'jordan');

        $this->tasks([
            ['Send the quarterly reviews to every client', 8, 'dana', null],
            ['Reimage the loaner returned from Lakeside', 1, 'jordan', null],
            ['Renew the cyber liability policy', 40, 'dana', 'Broker needs the updated security questionnaire.'],
        ]);

        // Links: the tools Summit uses for every client, shared with them all, and its own.
        $this->on(30);
        $this->links([
            ['Cloudflare dashboard', 'https://dash.cloudflare.com', 'Cloud', 'sso', 'Google, the it@summitit.example account', null, 'Bitwarden: Summit / Cloudflare', 'DNS for every client domain we host.', [], true],
            ['NinjaOne', 'https://app.ninjarmm.com', 'Monitoring', 'username', 'Each tech has their own login with MFA', null, null, null, [], true],
            ['Pax8 partner portal', 'https://app.pax8.com', 'Vendors', 'username', null, 'dana@summitit.example', 'Bitwarden: Summit / Pax8', 'Order and change Microsoft 365 seats for every client here.', [$this->vendors['Pax8']], false],
            ['Spectrum business portal', 'https://www.spectrum.net/business', 'Vendors', 'shared', null, 'summitit-billing', 'Bitwarden: Summit / Spectrum', null, [$this->vendors['Spectrum'], Location::where('name', 'Summit HQ')->first()], false],
            ['Proxmox lab', 'https://sit-pve01.summitit.example:8006', 'Admin portals', 'username', 'root@pam for upgrades only', 'root', 'Bitwarden: Summit / Proxmox', null, [$this->assets['pve']], false],
        ], ['Cloudflare dashboard', 'NinjaOne']);
    }

    /**
     * Links for the demo, and the admin's stars on some.
     *
     * @param  list<array{0: string, 1: string, 2: ?string, 3: ?string, 4: ?string, 5: ?string, 6: ?string, 7: ?string, 8: list<Model|null>, 9: bool}>  $rows
     * @param  list<string>  $starred
     */
    private function links(array $rows, array $starred): void
    {
        foreach ($rows as [$name, $url, $category, $signIn, $note, $username, $reference, $notes, $subjects, $everyClient]) {
            $link = app(Links::class)->add(null, ['name' => $name, 'url' => $url, 'category' => $category, 'sign_in' => $signIn, 'sign_in_note' => $note, 'username' => $username,
                'password_reference' => $reference, 'notes' => $notes, 'subjects' => array_values(array_filter($subjects)), 'every_client' => $everyClient]);
            if (in_array($name, $starred, true)) {
                app(Links::class)->star($this->admin, $link);
            }
        }
    }

    // Federal State Credit Union: one company running its own IT.

    /** key => [location, code, second octet, street address] */
    private const BRANCHES = [
        'hq' => ['Headquarters', 'HQ', 100, '2200 Capitol Avenue, Bramwell'],
        'ops' => ['Operations Center', 'OPS', 110, '415 Industrial Parkway, Bramwell'],
        'ng' => ['Northgate Branch', 'NG', 121, '88 Northgate Plaza, Northgate'],
        'rs' => ['Riverside Branch', 'RS', 122, '1310 River Road, Riverside'],
        'lv' => ['Lakeview Branch', 'LV', 123, '507 Shoreline Drive, Lakeview'],
        'ch' => ['Cedar Hollow Branch', 'CH', 124, '29 Main Street, Cedar Hollow'],
    ];

    /**
     * Where the demo's locations are on the street map, set with their address so the demo never asks Amazon Location
     * (the credit union's towns are made up; these put them around Bloomington, Illinois).
     */
    private const COORDINATES = [
        'Main Office' => [43.3872, -87.8756], 'Westside Clinic' => [43.3885, -87.8990], 'Downtown Office' => [43.0747, -89.3843],
        'Main Building' => [44.4950, -88.0700], 'Library' => [44.4958, -88.0682],
        'Early Learning Center' => [44.5190, -88.0198], 'Riverbend Campus' => [44.4489, -88.0604], 'Summit HQ' => [43.0606, -88.1065],
        'Headquarters' => [40.4842, -88.9937], 'Operations Center' => [40.4560, -88.9600], 'Northgate Branch' => [40.5300, -88.9800],
        'Riverside Branch' => [40.4500, -89.0600], 'Lakeview Branch' => [40.5560, -88.8900], 'Cedar Hollow Branch' => [40.3900, -88.9200],
        'Prairie Data Center' => [40.4930, -88.9280],
    ];

    /** @return array<string, mixed> a demo location's coordinates, as if looked up, or nothing */
    private static function placed(string $name): array
    {
        return isset(self::COORDINATES[$name])
            ? ['latitude' => self::COORDINATES[$name][0], 'longitude' => self::COORDINATES[$name][1], 'geocoded_at' => now()]
            : [];
    }

    /**
     * The credit union's move to Metronet dark fiber in Bloomington-Normal, for the circuit map: a colocation data
     * center every site reaches over dark fiber, three runs live and three planned, Metronet internet at the data
     * center, and the old MPLS lines to the branches disconnected. Records only, so the map draws the proposal by
     * itself.
     */
    public function creditUnionCircuitMap(): void
    {
        $fiber = $this->vendorWithContacts(['name' => 'Metronet', 'provides' => 'Fiber internet, dark fiber and metro Ethernet', 'support_phone' => '(877) 555-0142',
            'website' => 'https://www.metronet.com'], [['type' => 'account_rep', 'name' => 'Marcus Bell', 'phones' => [['label' => 'Direct', 'number' => '(309) 555-0193']]]]);
        $dc = (new Location(['name' => 'Prairie Data Center', 'address_line1' => '1 Datacenter Way', 'city' => 'Bramwell', 'region' => 'IL', 'postal_code' => '61704',
            'country' => 'United States', 'notes' => 'Colocation: cage 14, rack 3. Remote hands through the provider portal.']))->forceFill(self::placed('Prairie Data Center'));
        $dc->save();
        $site = fn (string $key) => Location::where('name', self::BRANCHES[$key][0])->firstOrFail();
        $add = fn (array $circuit) => Circuit::create(['vendor_id' => $fiber->getKey(), 'installed_on' => $circuit['status'] === 'planned' ? null : now()->toDateString(), ...$circuit]);

        $add(['circuit_id' => 'MNT-INT-200418', 'kind' => 'internet', 'speed' => '10 Gbps dedicated', 'status' => 'active', 'a_location_id' => $dc->getKey(), 'monthly_cost' => 1800,
            'notes' => 'Primary internet for every site once the dark fiber is lit. BGP, our /28 announced.']);
        foreach (['hq' => 'MNT-DF-10031', 'ops' => 'MNT-DF-10032', 'ng' => 'MNT-DF-10047'] as $key => $id) {
            $add(['circuit_id' => $id, 'kind' => 'dark_fiber', 'speed' => '10 Gbps', 'status' => 'active', 'a_location_id' => $site($key)->getKey(), 'z_location_id' => $dc->getKey(),
                'monthly_cost' => 950, 'notes' => 'Existing dark fiber pair to the data center.']);
        }
        // One VLAN carried over the lit fiber to each of its sites, with its subnet there too.
        $ring = Vlan::create(['number' => 900, 'name' => 'Fiber ring', 'description' => 'Carried over the dark fiber between the data center and the lit sites.']);
        $ring->locations()->attach([$dc->getKey(), $site('hq')->getKey(), $site('ops')->getKey(), $site('ng')->getKey()]);
        Subnet::create(['network' => '10.90.0.0/24', 'name' => 'Fiber ring', 'vlan_id' => $ring->getKey(), 'gateway' => '10.90.0.1']);
        foreach (['rs' => 'MNT-DF-10088', 'lv' => 'MNT-DF-10089', 'ch' => 'MNT-DF-10090'] as $key => $id) {
            $add(['circuit_id' => $id, 'kind' => 'dark_fiber', 'speed' => '10 Gbps', 'status' => 'planned', 'a_location_id' => $site($key)->getKey(), 'z_location_id' => $dc->getKey(),
                'notes' => 'New dark fiber build. Replaces the MPLS line once lit.']);
        }
        foreach (['rs' => 'MNT-MPLS-7702', 'lv' => 'MNT-MPLS-7703', 'ch' => 'MNT-MPLS-7704'] as $key => $id) {
            $add(['circuit_id' => $id, 'kind' => 'mpls', 'speed' => '100 Mbps', 'status' => 'disconnected', 'a_location_id' => $site($key)->getKey(), 'z_location_id' => $site('hq')->getKey(),
                'notes' => 'Old MPLS to Headquarters, disconnected for the dark fiber build.']);
        }
    }

    private function buildCreditUnion(): void
    {
        $this->signUp('fscu', 'Renee Alvarez', 'renee', 820, false, ['changes_need_approval' => true]);

        $this->tenancy->run($this->tenant, function () {
            $this->act($this->admin);
            $this->catalog();
            $org = $this->tenant->defaultOrganization();
            $this->enter($org, 'fscu.example');

            $this->creditUnionTeam();
            $this->creditUnionVendors();
            $this->on(815);
            $this->lists(array_column(self::BRANCHES, 0), ['Member Services', 'Lending', 'Operations', 'Finance', 'Compliance', 'Marketing', 'IT', 'Executive']);
            $this->tagSeries('FSCU tags', 'FSCU-', 5, 10001, 19999);
            $this->creditUnionPeople();
            $this->creditUnionLocations();
            $this->creditUnionEquipment();
            $this->creditUnionNetwork();
            $this->on(40);
            $this->creditUnionCircuitMap();
            $this->creditUnionVirtualMachines();
            $this->creditUnionLinks();
            $this->creditUnionRecords();
            $this->creditUnionSinceScreenshots();
            $this->present();
            DemoVault::seed($this->tenant->fresh(), [$this->admin, $this->users['sam'], $this->users['naomi']]);
            $this->creditUnionTokens();
        });
    }

    /**
     * Three company tokens for the API tokens page and its screenshot, made through ApiTokens like an Admin would, with
     * varied permissions, expiries and use. The emails every Admin gets for a new token are not sent for the demo.
     */
    private function creditUnionTokens(): void
    {
        $mailer = Notification::getFacadeRoot();
        Notification::fake();
        try {
            $tokens = app(ApiTokens::class);
            foreach ([
                ['RMM sync', ['assets.view', 'assets.create', 'assets.update', 'employees.view'], 365, 120, 3, '203.0.113.24'],
                ['Power BI reports', ['assets.view', 'employees.view', 'licenses.view', 'services.view'], null, 210, 60 * 9, '198.51.100.71'],
                ['Onboarding script', ['employees.view', 'employees.manage', 'checklists.view', 'checklists.manage'], 90, 40, 60 * 26, '203.0.113.88'],
            ] as [$name, $permissions, $days, $made, $usedMinutesAgo, $ip]) {
                $this->on($made);
                [$token] = $tokens->make($this->admin, ['name' => $name, 'permissions' => $permissions, 'expires_in_days' => $days]);
                $this->present();
                $token->forceFill(['last_used_at' => now()->subMinutes($usedMinutesAgo), 'last_used_ip' => $ip])->saveQuietly();
            }
        } finally {
            Notification::swap($mailer);
        }
    }

    private function creditUnionTeam(): void
    {
        $team = [
            'sam' => ['Sam Whitlock', 'Technician', 790],
            'naomi' => ['Naomi Sterling', 'Manager', 600],
            'tina' => ['Tina Brandt', 'Technician', 410],
            'luis' => ['Luis Ferreira', 'Technician', 230],
            'jake' => ['Jake Lindholm', 'Technician', 700],
        ];
        foreach ($team as $key => [$name, $role, $since]) {
            $this->on($since);
            $email = $this->email($name);
            $user = new User(['name' => $name, 'email' => $email, 'password' => 'password']);
            $user->invited_by_user_id = $this->admin->getKey();
            $user->email_verified_at = now();
            $user->save();
            $user->assignRole($role);
            $this->users[$key] = $user;
            $this->userSince[$key] = $since;
        }

        // New hires start onboarding when the directory sync brings them in; leavers start offboarding.
        $this->tenant->forceFill(['settings' => [...$this->tenant->settings, 'onboard_auto' => true, 'offboard_auto' => true,
            'onboard_assignee_id' => $this->users['tina']->getKey(), 'offboard_assignee_id' => $this->users['luis']->getKey()]])->save();
    }

    private function creditUnionVendors(): void
    {
        $this->on(810);
        $rows = [
            'Dell' => ['name' => 'Dell Technologies', 'provides' => 'Laptops, desktops, servers and storage', 'account_number' => 'DT-7781-0431', 'website' => 'https://www.dell.com', 'support_phone' => '(800) 456-3355', 'support_url' => 'https://www.dell.com/support'],
            'CDW' => ['name' => 'CDW Government', 'provides' => 'Hardware, software and branch peripherals', 'account_number' => '9920417', 'website' => 'https://www.cdwg.com'],
            'Microsoft' => ['name' => 'Microsoft', 'provides' => 'Microsoft 365 E3 under an Enterprise Agreement', 'website' => 'https://admin.microsoft.com'],
            'Fortinet' => ['name' => 'Fortinet', 'provides' => 'FortiGate firewalls and FortiCare support', 'website' => 'https://www.fortinet.com', 'support_url' => 'https://support.fortinet.com'],
            'Ubiquiti' => ['name' => 'Ubiquiti Store', 'provides' => 'UniFi switches and access points', 'website' => 'https://store.ui.com'],
            'ATT' => ['name' => 'AT&T Business', 'provides' => 'Fiber and dedicated internet', 'support_phone' => '(800) 288-2020', 'website' => 'https://www.business.att.com'],
            'Comcast' => ['name' => 'Comcast Business', 'provides' => 'Cable internet and metro Ethernet', 'support_phone' => '(800) 391-3000', 'website' => 'https://business.comcast.com'],
            'Spectrum' => ['name' => 'Spectrum Business', 'provides' => 'Cable internet', 'support_phone' => '(800) 314-7195', 'website' => 'https://www.spectrum.com/business'],
            'Cloudflare' => ['name' => 'Cloudflare', 'provides' => 'Domain registration and DNS', 'website' => 'https://www.cloudflare.com'],
            'Sectigo' => ['name' => 'Sectigo', 'provides' => 'OV and EV certificates', 'website' => 'https://www.sectigo.com'],
            'KnowBe4' => ['name' => 'KnowBe4', 'provides' => 'Security awareness training and phishing tests', 'website' => 'https://www.knowbe4.com'],
            'Veeam' => ['name' => 'Veeam', 'provides' => 'Backup and replication', 'website' => 'https://www.veeam.com'],
            'Alkami' => ['name' => 'Alkami', 'provides' => 'Digital banking platform: online and mobile banking', 'website' => 'https://www.alkami.com'],
            'ATM' => ['name' => 'Prairie ATM Services', 'provides' => 'ATM maintenance, cash handling and network monitoring', 'support_phone' => '(309) 555-0170'],
            'Recycler' => ['name' => 'Bramwell Secure Recycling', 'provides' => 'Equipment recycling and certified drive destruction', 'address' => "900 Depot Street\nBramwell"],
        ];
        $contacts = [
            'CDW' => [
                ['type' => 'account_rep', 'name' => 'Rob Kessler', 'phones' => [['label' => 'Direct', 'number' => '(312) 555-0126']], 'emails' => [['label' => 'Main', 'address' => 'rob.kessler@example.com']]],
                ['type' => 'billing', 'name' => 'Government billing', 'emails' => [['label' => 'Main', 'address' => 'cdwg.billing@example.com']]],
            ],
            'ATM' => [
                ['type' => 'other', 'label' => 'Field service', 'name' => 'Dale Hutchins', 'phones' => [['label' => 'Mobile', 'number' => '(309) 555-0171']], 'emails' => [['label' => 'Main', 'address' => 'dale@example.com']]],
                ['type' => 'after_hours', 'name' => 'Dispatch', 'phones' => [['label' => 'Main', 'number' => '(309) 555-0170']], 'notes' => 'For a down ATM outside business hours.'],
            ],
            'Dell' => [['type' => 'support', 'name' => 'Dell ProSupport', 'phones' => [['label' => 'Main', 'number' => '(800) 945-3355']], 'notes' => 'Mission critical support for the core servers.']],
            'Recycler' => [['type' => 'other', 'label' => 'Pickups', 'name' => 'Joan Teller', 'phones' => [['label' => 'Main', 'number' => '(309) 555-0177']]]],
            'ATT' => [
                ['type' => 'billing', 'name' => 'Business billing', 'phones' => [['label' => 'Main', 'number' => '(800) 321-2000']], 'emails' => [['label' => 'Main', 'address' => 'att.billing@example.com']]],
                ['type' => 'account_rep', 'name' => 'Kevin Marsh', 'phones' => [['label' => 'Direct', 'number' => '(309) 555-0188']], 'emails' => [['label' => 'Main', 'address' => 'kevin.marsh@example.com']]],
            ],
            'Comcast' => [['type' => 'billing', 'phones' => [['label' => 'Main', 'number' => '(800) 391-3000']], 'notes' => 'Option 2 for billing.']],
            'Spectrum' => [['type' => 'billing', 'phones' => [['label' => 'Main', 'number' => '(888) 812-2591']]]],
        ];
        foreach ($rows as $key => $row) {
            $this->vendors[$key] = $this->vendorWithContacts($row, $contacts[$key] ?? []);
        }
    }

    private function creditUnionPeople(): void
    {
        $hq = 'Headquarters';
        $ops = 'Operations Center';
        $rows = [
            ['Catherine Holloway', 'President and CEO', 'Executive', $hq],
            ['Douglas Brenner', 'Chief Financial Officer', 'Executive', $hq],
            ['Angela Whitmore', 'Chief Operating Officer', 'Executive', $hq],
            ['Raymond Delgado', 'VP of Lending', 'Executive', $hq],
            ['Sharon Lindgren', 'VP of Member Experience', 'Executive', $hq],
            ['Linda Carver', 'Controller', 'Finance', $hq],
            ['Jason Mertz', 'Senior Accountant', 'Finance', $hq],
            ['Priscilla Young', 'Staff Accountant', 'Finance', $hq],
            ['Tom Becker', 'Accounts Payable Specialist', 'Finance', $hq],
            ['Diane Kowal', 'BSA Officer', 'Compliance', $hq],
            ['Aaron Fitch', 'Compliance Analyst', 'Compliance', $hq],
            ['Melissa Grant', 'Internal Auditor', 'Compliance', $hq],
            ['Jenna Morales', 'Marketing Manager', 'Marketing', $hq],
            ['Tyler Nguyen', 'Marketing Specialist', 'Marketing', $hq],
            ['Carl Jansen', 'Lending Manager', 'Lending', $hq],
            ['Erica Holt', 'Mortgage Loan Officer', 'Lending', $hq],
            ['Victor Osei', 'Consumer Loan Officer', 'Lending', $hq],
            ['Bethany Cole', 'Loan Processor', 'Lending', $hq],
            ['Ian Prescott', 'Loan Processor', 'Lending', $hq],
            ['Monica Faulk', 'Senior Underwriter', 'Lending', $hq],
            ['Derek Wynn', 'Collections Specialist', 'Lending', $hq],
            ['Rosa Medina', 'Receptionist', 'Member Services', $hq],
            ['Renee Alvarez', 'IT Director', 'IT', $ops],
            ['Sam Whitlock', 'Systems Administrator', 'IT', $ops],
            ['Naomi Sterling', 'Information Security Officer', 'IT', $ops],
            ['Tina Brandt', 'Help Desk Technician', 'IT', $ops],
            ['Luis Ferreira', 'Help Desk Technician', 'IT', $ops],
            ['Jake Lindholm', 'Network Engineer', 'IT', $ops],
            ['Gloria Payne', 'Operations Manager', 'Operations', $ops],
            ['Hector Vance', 'Card Services Specialist', 'Operations', $ops],
            ['Ruth Abernathy', 'Card Services Specialist', 'Operations', $ops],
            ['Dwayne Little', 'Deposit Operations Specialist', 'Operations', $ops],
            ['Kim Sato', 'Deposit Operations Specialist', 'Operations', $ops],
            ['Alicia Bowen', 'Contact Center Supervisor', 'Member Services', $ops],
            ['Marco Ruiz', 'Contact Center Representative', 'Member Services', $ops],
            ['Danielle Hughes', 'Contact Center Representative', 'Member Services', $ops],
            ['Omar Haddad', 'Contact Center Representative', 'Member Services', $ops],
            ['Lily Fontaine', 'Contact Center Representative', 'Member Services', $ops],
        ];
        $branchStaff = [
            'ng' => ['Brenda Fowler', 'Curtis Wade', 'Joanne Pike', 'Kayla Stevens', 'Andre Lyons', 'Heather Quinn', 'Simon Burke', 'Valerie Ortega'],
            'rs' => ['Gregory Hammond', 'Stacy Ingram', 'Paula Reed', 'Mason Trent', 'Chelsea Vaughn', 'Felix Dunn', 'Holly Barrett', 'Neil Sanford'],
            'lv' => ['Yvonne Castillo', 'Bradley Kerr', 'Tamara Nash', 'Cody Fleming', 'Brooke Ellison', 'Whitney Shaw', 'Isaac Monroe', 'Gina Patterson'],
            'ch' => ['Martin Albers', 'Carla Benson', 'Wesley Ford', 'Amber Riggs', 'Noah Kendrick', 'Tessa Lowry', 'Grant Mercer', 'Lena Sorensen'],
        ];
        $titles = [['Branch Manager', 'Member Services'], ['Assistant Branch Manager', 'Member Services'], ['Head Teller', 'Member Services'], ['Teller', 'Member Services'],
            ['Teller', 'Member Services'], ['Member Service Representative', 'Member Services'], ['Member Service Representative', 'Member Services'], ['Consumer Loan Officer', 'Lending']];
        foreach ($branchStaff as $branch => $names) {
            foreach ($names as $i => $name) {
                $rows[] = [$name, $titles[$i][0], $titles[$i][1], self::BRANCHES[$branch][0]];
            }
        }

        foreach ($rows as $i => [$name, $title, $department, $location]) {
            $this->member($name, $title, $department, $location, 2100 + $i, $i % 9 === 4 ? 400 - $i : 815, true);
        }
    }

    /**
     * A location's numbers: the main phone, the fax and any further faxes by label.
     *
     * @param  array<string, string>  $faxes
     * @return list<array{label: string, number: string, kind: string}>
     */
    private static function phones(string $phone, string $fax, array $faxes = []): array
    {
        return [['label' => 'Main', 'number' => $phone, 'kind' => 'phone'], ['label' => 'Fax', 'number' => $fax, 'kind' => 'fax'],
            ...array_map(fn (string $label, string $number) => ['label' => $label, 'number' => $number, 'kind' => 'fax'], array_keys($faxes), $faxes)];
    }

    /** Each branch's address, phones, and its charter branch number and branch manager, custom fields for locations. */
    private function creditUnionLocations(): void
    {
        $this->on(812);
        AssetField::create(['label' => 'Branch number', 'kind' => FieldKind::Text->value, 'applies_to' => 'location', 'help' => 'The number the NCUA and the core system use.', 'sort' => 1]);
        AssetField::create(['label' => 'Branch manager', 'kind' => FieldKind::Employee->value, 'applies_to' => 'location', 'sort' => 2]);
        AssetField::create(['label' => 'Contract end', 'kind' => FieldKind::Date->value, 'applies_to' => 'vendor', 'help' => 'When the current agreement ends.', 'sort' => 2]);
        $postal = ['Bramwell' => '61701', 'Northgate' => '61704', 'Riverside' => '61705', 'Lakeview' => '61710', 'Cedar Hollow' => '61722'];
        $i = 0;
        foreach (self::BRANCHES as $key => [$name, $code, , $address]) {
            [$street, $city] = array_map('trim', explode(',', $address));
            $manager = Employee::where('location_id', Location::where('name', $name)->value('id'))->where('job_title', 'Branch Manager')->value('public_id')
                ?? ($key === 'hq' ? Employee::where('name', 'Angela Whitmore')->value('public_id') : null);
            $this->locationDetails($name, ['address_line1' => $street, 'city' => $city, 'region' => 'IL', 'postal_code' => $postal[$city] ?? '61701', 'country' => 'United States',
                'phones' => self::phones(sprintf('(309) 555-01%02d', 10 + $i * 10), sprintf('(309) 555-01%02d', 19 + $i * 10), $key === 'ng' ? ['Member support fax' => sprintf('(309) 555-01%02d', 18 + $i * 10)] : []),
                'custom' => ['branch_number' => sprintf('%03d', $i + 1), ...($manager === null ? [] : ['branch_manager' => $manager])],
                'notes' => $key === 'ops' ? 'Back office only: no member traffic. Data closet on the ground floor, badge access.' : null]);
            $i++;
        }
        $this->vendors['Alkami']->update(['custom' => ['contract_end' => $this->realNow->copy()->addMonths(14)->toDateString()]]);
        $this->vendors['ATM']->update(['custom' => ['contract_end' => $this->realNow->copy()->addMonths(5)->toDateString()]]);
    }

    /**
     * Fills in a demo location's details.
     *
     * @param  array<string, mixed>  $details
     */
    private function locationDetails(string $name, array $details): void
    {
        Location::where('name', $name)->firstOrFail()->fill($details)->forceFill(self::placed($name))->save();
    }

    /** One person as the directory sync brings them in from the All Staff group. */
    private function member(string $name, string $title, string $department, string $location, int $extension, int $since, bool $existingStaff): Employee
    {
        $this->on($since);
        $employee = new Employee([
            'name' => $name, 'email' => $this->email($name), 'job_title' => $title,
            'department_id' => Department::where('name', $department)->value('id'), 'location_id' => Location::where('name', $location)->value('id'),
            'phone' => '(309) 555-0100', 'extension' => (string) $extension,
            'mobile' => in_array($title, ['Branch Manager', 'IT Director', 'Systems Administrator', 'Network Engineer', 'President and CEO'], true) ? sprintf('(309) 555-01%02d', 40 + $extension % 50) : null,
        ]);
        $employee->save();
        // New in the directory is a new hire: onboarding starts, as a directory sync would start it.
        if (! $existingStaff) {
            app(StartOnChange::class)($employee, 'onboard');
        }

        return $this->people[$name] = $employee;
    }

    private function creditUnionEquipment(): void
    {
        $this->contract('laptops', ['vendor' => 'Dell', 'name' => 'Dell ProSupport Plus, 3 years (2025 laptop refresh)', 'order_number' => 'DL-9104477', 'contract_number' => 'PSP-61230094', 'coverage' => 'Next business day onsite, accidental damage, keep your hard drive', 'bought' => 420, 'years' => 3, 'cost' => 9860]);
        $this->contract('branch-pcs', ['vendor' => 'Dell', 'name' => 'Dell ProSupport, 3 years (branch and operations PCs)', 'order_number' => 'DL-7720118', 'contract_number' => 'PS-48810372', 'coverage' => 'Next business day onsite', 'bought' => 1035, 'years' => 3, 'cost' => 3720]);
        $this->contract('datacenter', ['vendor' => 'Dell', 'name' => 'Dell ProSupport Mission Critical, 5 years (servers and SAN)', 'order_number' => 'DL-8015526', 'contract_number' => 'PSMC-90021547', 'coverage' => '4 hour onsite, 24 by 7, keep your hard drive', 'bought' => 700, 'years' => 5, 'cost' => 14800]);

        $rows = [];
        $laptopHolders = ['Catherine Holloway', 'Douglas Brenner', 'Angela Whitmore', 'Raymond Delgado', 'Sharon Lindgren', 'Linda Carver', 'Jason Mertz', 'Priscilla Young', 'Tom Becker',
            'Diane Kowal', 'Aaron Fitch', 'Melissa Grant', 'Jenna Morales', 'Carl Jansen', 'Erica Holt', 'Victor Osei', 'Bethany Cole', 'Ian Prescott', 'Monica Faulk', 'Derek Wynn',
            'Renee Alvarez', 'Sam Whitlock', 'Naomi Sterling', 'Tina Brandt', 'Luis Ferreira', 'Jake Lindholm', 'Gloria Payne',
            'Brenda Fowler', 'Gregory Hammond', 'Yvonne Castillo', 'Martin Albers', 'Valerie Ortega', 'Neil Sanford', 'Gina Patterson', 'Lena Sorensen'];
        foreach ($laptopHolders as $i => $holder) {
            $employee = $this->people[$holder];
            $code = collect(self::BRANCHES)->first(fn ($b) => $b[0] === $employee->location?->name)[1] ?? 'HQ';
            $rows[] = ['lt'.$i, 'latitude-7440', sprintf('%s-LT%02d', $code, $i + 1), $employee->location?->name, null, 'contract' => 'laptops', 'custom' => true,
                'history' => [['assign', $holder, max(5, min(415, (int) $employee->created_at->diffInDays($this->realNow, true) - 2)), ['USB-C charger', 'Wireless mouse']]]];
        }
        $rows[] = ['mac', 'macbook-pro', 'HQ-MBP01', 'Headquarters', 'Marketing', 'bought' => 300, 'vendor' => 'CDW', 'history' => [['assign', 'Tyler Nguyen', 298, ['USB-C charger']]]];
        $rows[] = ['loan1', 'latitude-5550', 'OPS-LN01', 'Operations Center', 'IT workroom', 'bought' => 260, 'vendor' => 'Dell', 'loaner' => true, 'notes' => 'Loaner pool. Reimage on return.',
            'history' => [['assign', 'Aaron Fitch', 200, ['USB-C charger'], 190], ['return', 191, 'good'], ['assign', 'Erica Holt', 4, ['USB-C charger'], -10]]];
        $rows[] = ['loan2', 'latitude-5550', 'OPS-LN02', 'Operations Center', 'IT workroom', 'bought' => 260, 'vendor' => 'Dell', 'loaner' => true, 'notes' => 'Loaner pool. Reimage on return.',
            'history' => [['assign', 'Simon Burke', 19, ['USB-C charger'], 6]]];
        $rows[] = ['loan3', 'latitude-5550', 'OPS-LN03', 'Operations Center', 'IT workroom', 'bought' => 260, 'vendor' => 'Dell', 'loaner' => true, 'notes' => 'Loaner pool. Reimage on return.'];

        foreach (['ng', 'rs', 'lv', 'ch'] as $b) {
            [$location, $code, $octet] = self::BRANCHES[$b];
            foreach ([1, 2, 3] as $n) {
                $rows[] = ["{$b}tlr{$n}", 'optiplex-7020', "{$code}-TLR0{$n}", $location, "Teller station {$n}", 'dept' => 'Member Services', 'contract' => 'branch-pcs', 'ip' => "10.{$octet}.20.10{$n}"];
                $rows[] = ["{$b}mon{$n}", 'p2425h', null, $location, "Teller station {$n}", 'dept' => 'Member Services', 'contract' => 'branch-pcs'];
                $rows[] = ["{$b}rcp{$n}", 'tm-t88vii', null, $location, "Teller station {$n}", 'dept' => 'Member Services', 'bought' => 1030, 'vendor' => 'CDW'];
                $rows[] = ["{$b}chk{$n}", 'cx30', null, $location, "Teller station {$n}", 'dept' => 'Member Services', 'bought' => 1030, 'vendor' => 'CDW'];
            }
            foreach ([1, 2] as $n) {
                $rows[] = ["{$b}msr{$n}", 'optiplex-aio', "{$code}-MSR0{$n}", $location, "Member services desk {$n}", 'dept' => 'Member Services', 'bought' => 380, 'vendor' => 'Dell', 'ip' => "10.{$octet}.10.10{$n}"];
                $rows[] = ["{$b}sig{$n}", 'topaz', null, $location, "Member services desk {$n}", 'dept' => 'Member Services', 'bought' => 380, 'vendor' => 'CDW'];
            }
            $rows[] = ["{$b}prn", 'hp-m479', "{$code}-PRN01", $location, 'Work room', 'bought' => 700, 'vendor' => 'CDW', 'ip' => "10.{$octet}.10.21"];
            $rows[] = ["{$b}ph", 'poly-vvx450', null, $location, 'Teller line', 'bought' => 700, 'vendor' => 'CDW', 'phone' => 'x'.(2200 + $octet)];
            $rows[] = ["{$b}fw", 'fg60f', strtolower("{$code}-fw01"), $location, 'Network closet', 'bought' => 760, 'vendor' => 'Fortinet', 'ip' => "10.{$octet}.99.1"];
            $rows[] = ["{$b}sw", 'usw-pro-24', strtolower("{$code}-sw01"), $location, 'Network closet', 'bought' => 760, 'vendor' => 'Ubiquiti', 'ip' => "10.{$octet}.99.2"];
            $rows[] = ["{$b}ap", 'u6-pro', strtolower("{$code}-ap01"), $location, 'Lobby ceiling', 'bought' => 760, 'vendor' => 'Ubiquiti', 'ip' => "10.{$octet}.99.11"];
        }

        $rows[] = ['hqrcp', 'optiplex-aio', 'HQ-RCP01', 'Headquarters', 'Reception', 'dept' => 'Member Services', 'bought' => 380, 'vendor' => 'Dell'];
        $rows[] = ['hqph', 'poly-vvx450', null, 'Headquarters', 'Reception', 'bought' => 700, 'vendor' => 'CDW', 'phone' => 'x2121'];
        $rows[] = ['hqprn', 'hp-m479', 'HQ-PRN01', 'Headquarters', 'Copy room', 'bought' => 700, 'vendor' => 'CDW', 'ip' => '10.100.10.21'];
        $rows[] = ['hqfw', 'fg100f', 'hq-fw01', 'Headquarters', 'Network closet', 'bought' => 760, 'vendor' => 'Fortinet', 'ip' => '10.100.99.1'];
        $rows[] = ['hqsw', 'usw-pro-48', 'hq-sw01', 'Headquarters', 'Network closet', 'bought' => 760, 'vendor' => 'Ubiquiti', 'ip' => '10.100.99.2'];
        $rows[] = ['hqap1', 'u6-enterprise', 'hq-ap01', 'Headquarters', 'Lobby ceiling', 'bought' => 760, 'vendor' => 'Ubiquiti', 'ip' => '10.100.99.11'];
        $rows[] = ['hqap2', 'u6-enterprise', 'hq-ap02', 'Headquarters', 'Second floor ceiling', 'bought' => 760, 'vendor' => 'Ubiquiti', 'ip' => '10.100.99.12'];

        foreach (['Hector Vance', 'Ruth Abernathy', 'Dwayne Little', 'Kim Sato', 'Alicia Bowen', 'Marco Ruiz', 'Danielle Hughes', 'Omar Haddad', 'Lily Fontaine'] as $i => $holder) {
            $n = $i + 1;
            $room = $i < 4 ? 'Operations floor' : 'Contact center';
            $rows[] = ["opspc{$n}", 'optiplex-7020', sprintf('OPS-PC%02d', $n), 'Operations Center', $room, 'dept' => $i < 4 ? 'Operations' : 'Member Services', 'contract' => 'branch-pcs', 'ip' => "10.110.10.1{$n}"];
            if ($i < 5) {
                $rows[] = ["opsmona{$n}", 'p2425h', null, 'Operations Center', $room, 'contract' => 'branch-pcs', 'history' => [['assign', $holder, 360]]];
                $rows[] = ["opsmonb{$n}", 'p2425h', null, 'Operations Center', $room, 'contract' => 'branch-pcs', 'history' => [['assign', $holder, 360]]];
            }
        }
        $rows[] = ['opschk', 'vision-x', null, 'Operations Center', 'Operations floor', 'dept' => 'Operations', 'bought' => 640, 'vendor' => 'CDW', 'notes' => 'Back office check capture for branch deposits.'];
        $rows[] = ['opsfw', 'fg100f', 'ops-fw01', 'Operations Center', 'Server room', 'bought' => 700, 'vendor' => 'Fortinet', 'ip' => '10.110.99.1'];
        $rows[] = ['opssw', 'usw-pro-48', 'ops-core01', 'Operations Center', 'Server room', 'bought' => 700, 'vendor' => 'Ubiquiti', 'ip' => '10.110.99.2'];
        $rows[] = ['opsap', 'u6-enterprise', 'ops-ap01', 'Operations Center', 'Operations floor ceiling', 'bought' => 700, 'vendor' => 'Ubiquiti', 'ip' => '10.110.99.11'];
        foreach ([1, 2, 3] as $n) {
            $rows[] = ["srv{$n}", 'r650', "OPS-HV0{$n}", 'Operations Center', 'Server room', 'contract' => 'datacenter', 'ip' => "10.110.50.1{$n}", 'rack' => 'Server room, OPS-R1, U'.(8 + $n),
                'notes' => 'Hyper-V cluster node. Runs file, print, domain controllers and the imaging system.'];
        }
        $rows[] = ['san', 'me5012', 'ops-san01', 'Operations Center', 'Server room', 'contract' => 'datacenter', 'ip' => '10.110.60.10', 'notes' => '12 x 2.4 TB SAS, two controllers, iSCSI to the Hyper-V cluster.'];
        $rows[] = ['nas', 'ds1823', 'ops-bak01', 'Operations Center', 'Server room', 'bought' => 650, 'vendor' => 'CDW', 'ip' => '10.110.50.20', 'notes' => 'Veeam backup repository, immutable for 30 days. Copies to Headquarters nightly.'];
        $rows[] = ['upsa', 'srt3000', 'ops-ups-a', 'Operations Center', 'Server room', 'bought' => 700, 'vendor' => 'CDW', 'ip' => '10.110.99.5'];
        $rows[] = ['upsb', 'srt3000', 'ops-ups-b', 'Operations Center', 'Server room', 'bought' => 700, 'vendor' => 'CDW', 'ip' => '10.110.99.6'];
        $rows[] = ['pdua', 'pdu-0u', 'ops-pdu-a', 'Operations Center', 'Server room', 'bought' => 700, 'vendor' => 'CDW', 'ip' => '10.110.99.7'];
        $rows[] = ['pdub', 'pdu-0u', 'ops-pdu-b', 'Operations Center', 'Server room', 'bought' => 700, 'vendor' => 'CDW', 'ip' => '10.110.99.8'];
        $rows[] = ['opscon', 'cm8100', 'ops-con01', 'Operations Center', 'Server room', 'bought' => 650, 'vendor' => 'CDW', 'ip' => '10.110.99.9', 'notes' => 'Out of band console access over LTE when the network is down.'];
        $rows[] = ['opspp1', 'pp-24', 'OPS-PP1', 'Operations Center', 'Server room', 'bought' => 700, 'vendor' => 'CDW', 'notes' => 'Front patched to ops-core01; rear runs to the operations floor.'];
        $rows[] = ['opspp2', 'pp-24', 'OPS-FLOOR-PP', 'Operations Center', 'Operations floor', 'bought' => 700, 'vendor' => 'CDW', 'notes' => 'Wall mounted at the operations floor; each port is a desk jack.'];
        $rows[] = ['old1', 'optiplex-7050', 'RS-TLR04', 'Riverside Branch', 'Teller station 4', 'bought' => 2300, 'vendor' => 'Dell', 'history' => [['dispose', 160, 'recycled', 'BSR-2026-0221']]];
        $rows[] = ['old2', 'optiplex-7050', 'NG-TLR04', 'Northgate Branch', 'Teller station 4', 'bought' => 2300, 'vendor' => 'Dell', 'history' => [['dispose', 160, 'recycled', 'BSR-2026-0221']]];
        // Replaced this month and back in IT, going through retirement: one waiting for its wipe, one wiped.
        $rows[] = ['ret1', 'optiplex-7050', 'RS-TLR05', 'Operations Center', 'IT workroom', 'bought' => 2300, 'vendor' => 'Dell', 'cond' => 'fair', 'notes' => 'Replaced by an OptiPlex 7020 at Riverside teller 5.'];
        $rows[] = ['ret2', 'optiplex-7050', 'NG-TLR05', 'Operations Center', 'IT workroom', 'bought' => 2300, 'vendor' => 'Dell', 'cond' => 'fair', 'notes' => 'Replaced by an OptiPlex 7020 at Northgate teller 5.'];

        $this->equip($rows);
        $this->retiring('ret1', 4, 'jake', 9);
        $this->retiring('ret2', 6, 'jake', 12, 'NIST 800-88 purge (Dell Data Wipe)');

        // Victor Osei left 12 days ago: the directory disabled him, the sync marked him as left and started
        // offboarding.
        $this->leaves('Victor Osei', 12);
        $this->tickOpenChecklist($this->people['Victor Osei'], 3, 'luis');

        // A new member service representative arrived through the sync three days ago, and onboarding started.
        $newHire = $this->member('Elena Voss', 'Member Service Representative', 'Member Services', 'Riverside Branch', 2190, 3, false);
        $this->tickOpenChecklist($newHire, 4, 'tina');
    }

    private function creditUnionNetwork(): void
    {
        $this->on(750);
        $sites = [];
        foreach (self::BRANCHES as $b => [$name, $code, $octet]) {
            $location = Location::where('name', $name)->first();
            $vlanRows = match ($b) {
                'hq' => [[10, 'Staff', null], [40, 'Member Wi-Fi', 'Lobby guest network, internet only'], [99, 'Management', null]],
                'ops' => [[10, 'Staff', null], [50, 'Servers', 'Hyper-V hosts and backup'], [60, 'iSCSI', 'Storage traffic to the SAN, not routed'], [99, 'Management', null]],
                default => [[10, 'Staff', 'Member service desks and printers'], [20, 'Teller', 'Teller stations, check scanners and receipt printers'], [30, 'ATM', 'ATM network, vendor managed, to the processor only'], [40, 'Member Wi-Fi', 'Lobby guest network, isolated, internet only'], [99, 'Management', null]],
            };
            $vlans = $this->vlans($location, $vlanRows);
            $names = collect($vlanRows)->mapWithKeys(fn ($v) => [$v[0] => "{$code} {$v[1]}"])->all();
            $subnets = $this->subnets($location, $vlans, "10.{$octet}", $names, [10, 20, 40]);
            if (isset($subnets[30])) {
                $subnets[30]->addresses()->create(['address' => "10.{$octet}.30.10", 'kind' => 'static', 'holder' => 'Drive up ATM (Prairie ATM Services)', 'hostname' => strtolower("{$code}-atm01")]);
                $subnets[30]->addresses()->create(['address' => "10.{$octet}.30.11", 'kind' => 'static', 'holder' => 'Lobby ATM (Prairie ATM Services)', 'hostname' => strtolower("{$code}-atm02")]);
            }
            $sites[$b] = [$location, $vlans, $subnets];
        }

        // The address plan: one /11 for the whole credit union, a /16 per site, the VLAN /24s inside each.
        Subnet::create(['network' => '10.96.0.0/11', 'name' => 'FSCU address plan', 'description' => 'Every site takes a /16 from here. 10.125 to 10.127 are held for new branches.']);
        foreach (self::BRANCHES as $b => [$name, $code, $octet]) {
            Subnet::create(['network' => "10.{$octet}.0.0/16", 'name' => "{$code} site"])->locations()->attach($sites[$b][0]);
            if (isset($sites[$b][2][10])) {
                foreach ([['Printers', 50, 69], ['Phones', 70, 89]] as [$label, $from, $to]) {
                    $range = $sites[$b][2][10]->ranges()->make(['name' => $label, 'start_address' => "10.{$octet}.10.{$from}", 'end_address' => "10.{$octet}.10.{$to}"]);
                    $range->forceFill(['organization_id' => $sites[$b][2][10]->organization_id])->save();
                }
            }
        }

        $circuits = [];
        foreach ([
            'hq' => ['ATT', 'BBEC.771402..ATI', '1 Gbps / 1 Gbps', 290, 'Static block 198.51.100.16/29.'],
            'ops' => ['ATT', 'DIA-31KXGS-449120', '1 Gbps dedicated', 1150, 'Primary. BGP with AT&T, our /28 announced.'],
            'ng' => ['Spectrum', 'SBI-55107231', '600 Mbps / 35 Mbps', 149.99, null],
            'rs' => ['Comcast', '8495 75 413 0021467', '500 Mbps / 35 Mbps', 139.95, null],
            'lv' => ['ATT', 'BBEC.880177..ATI', '500 Mbps / 500 Mbps', 180, null],
            'ch' => ['Spectrum', 'SBI-55109044', '300 Mbps / 20 Mbps', 119.99, 'Fiber upgrade is planned.'],
        ] as $b => [$vendor, $id, $speed, $cost, $notes]) {
            $circuits[$b] = Circuit::create(['vendor_id' => $this->vendors[$vendor]->getKey(), 'circuit_id' => $id, 'kind' => 'internet', 'speed' => $speed, 'status' => 'active',
                'a_location_id' => $sites[$b][0]->getKey(), 'a_asset_id' => $this->assets[$b === 'ops' ? 'opsfw' : "{$b}fw"]->getKey(), 'monthly_cost' => $cost,
                'installed_on' => now()->toDateString(), 'account_number' => $this->digits(12), 'internal_account_number' => 'GL 6420-'.strtoupper($b), 'notes' => $notes]);
        }
        // HQ's static block: the circuit's IP block, with AT&T's gateway and the firewall's address in it.
        $block = Subnet::create(['network' => '198.51.100.16/29', 'name' => 'AT&T static block', 'gateway' => '198.51.100.17',
            'description' => 'Public addresses from AT&T. The gateway is theirs.']);
        $block->locations()->attach($sites['hq'][0]);
        $block->addresses()->make(['address' => '198.51.100.18', 'kind' => 'static', 'asset_id' => $this->assets['hqfw']->getKey(), 'hostname' => 'hq-fw01', 'note' => 'WAN interface'])->save();
        $block->addresses()->make(['address' => '198.51.100.19', 'kind' => 'reserved', 'holder' => 'Member VPN', 'note' => 'Virtual IP on the firewall'])->save();
        $circuits['hq']->update(['subnet_id' => $block->getKey()]);
        $backup = Circuit::create(['vendor_id' => $this->vendors['Comcast']->getKey(), 'circuit_id' => 'CBE-70214551', 'kind' => 'internet', 'speed' => '500 Mbps dedicated', 'status' => 'active',
            'a_location_id' => $sites['ops'][0]->getKey(), 'a_asset_id' => $this->assets['opsfw']->getKey(), 'monthly_cost' => 690, 'installed_on' => now()->toDateString(), 'notes' => 'Secondary. SD-WAN fails over in under a second.']);
        Circuit::create(['vendor_id' => $this->vendors['Comcast']->getKey(), 'circuit_id' => 'CME-80033127', 'kind' => 'p2p', 'speed' => '1 Gbps', 'status' => 'active',
            'a_location_id' => $sites['hq'][0]->getKey(), 'a_asset_id' => $this->assets['hqfw']->getKey(), 'z_location_id' => $sites['ops'][0]->getKey(), 'z_asset_id' => $this->assets['opsfw']->getKey(),
            'monthly_cost' => 850, 'installed_on' => now()->toDateString(), 'notes' => 'Metro Ethernet between Headquarters and the Operations Center.']);
        $this->on(30);
        Circuit::create(['vendor_id' => $this->vendors['ATT']->getKey(), 'kind' => 'internet', 'speed' => '1 Gbps / 1 Gbps', 'status' => 'planned', 'a_location_id' => $sites['ch'][0]->getKey(),
            'notes' => 'Replaces the Spectrum line at Cedar Hollow. Construction scheduled.']);

        // The Operations Center server room and its rack.
        $this->on(700);
        [$opsLocation, $opsVlans] = $sites['ops'];
        $room = Room::updateOrCreate(['name' => 'Server room', 'location_id' => $opsLocation->getKey()], ['floor' => '1', 'notes' => 'Badge access, IT only. FM-200 suppression, two CRAC units.']);
        $rack = Rack::create(['name' => 'OPS-R1', 'location_id' => $opsLocation->getKey(), 'room_id' => $room->getKey(), 'type' => 'enclosed', 'height_u' => 42, 'numbering' => 'bottom', 'depth_in' => 42]);
        $place = app(RackPlacement::class);
        foreach ([['upsa', 1, 2], ['upsb', 3, 2], ['san', 6, 2], ['srv1', 9, 1], ['srv2', 10, 1], ['srv3', 11, 1], ['nas', 13, 2], ['opscon', 38, 1], ['opsfw', 40, 1], ['opssw', 42, 1]] as [$key, $u, $units]) {
            $place->place(null, $this->assets[$key], $rack, $u, $units, 'full', null);
        }
        $place->place(null, $this->assets['opspp1'], $rack, 39, 1, 'half', 'front');
        $place->mountVertical(null, $this->assets['pdua'], $rack, 'left');
        $place->mountVertical(null, $this->assets['pdub'], $rack, 'right');
        foreach (['opssw' => 'top_of_rack', 'opscon' => 'management'] as $key => $role) {
            $this->assets[$key]->forceFill(['rack_role' => $role])->save();
        }
        foreach (['A' => ['upsa', '21'], 'B' => ['upsb', '22']] as $side => [$ups, $breaker]) {
            $power = new PowerCircuit(['name' => "Circuit {$breaker}", 'panel' => 'P2', 'breaker' => $breaker, 'voltage' => 120, 'amps' => 30, 'receptacle' => 'L5-30', 'note' => "{$side} side feed for OPS-R1."]);
            $power->forceFill(['room_id' => $room->getKey()])->save();
            $this->assets[$ups]->powerFeeds()->create(['power_circuit_id' => $power->getKey(), 'side' => $side]);
            $this->assets[$side === 'A' ? 'pdua' : 'pdub']->powerFeeds()->create(['source_asset_id' => $this->assets[$ups]->getKey(), 'outlet' => '8', 'side' => $side]);
            foreach (['san', 'srv1', 'srv2', 'srv3', 'nas', 'opssw', 'opsfw'] as $i => $key) {
                $this->assets[$key]->powerFeeds()->create(['source_asset_id' => $this->assets[$ups]->getKey(), 'outlet' => (string) ($i + 1), 'side' => $side]);
            }
        }

        foreach ([1, 2, 3] as $n) {
            $this->ports("srv{$n}", [[1, 'NIC 1', 'rj45', 'speed' => '10G'], [2, 'NIC 2', 'rj45', 'speed' => '10G']], $opsVlans, ['Team1' => [1, 2]]);
        }
        $this->ports('san', [[1, 'Controller A port 0', 'sfp_plus', 'tech' => 'iscsi'], [2, 'Controller B port 0', 'sfp_plus', 'tech' => 'iscsi']], $opsVlans);
        $this->ports('opssw', [
            [1, 'Uplink to firewall', 'rj45', 'is_uplink' => true, 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 50]],
            [2, 'OPS-HV01 NIC 1', 'rj45', 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 50, 60], 'lag' => 'Po1', 'far' => ['srv1', 1], 'cable' => 'R1-021', 'type' => 'cat6a', 'color' => 'blue', 'length' => 1],
            [3, 'OPS-HV01 NIC 2', 'rj45', 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 50, 60], 'lag' => 'Po1', 'far' => ['srv1', 2], 'cable' => 'R1-022', 'type' => 'cat6a', 'color' => 'red', 'length' => 1],
            [4, 'OPS-HV02 NIC 1', 'rj45', 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 50, 60], 'lag' => 'Po2', 'far' => ['srv2', 1], 'cable' => 'R1-023', 'type' => 'cat6a', 'color' => 'blue', 'length' => 1],
            [5, 'OPS-HV02 NIC 2', 'rj45', 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 50, 60], 'lag' => 'Po2', 'far' => ['srv2', 2], 'cable' => 'R1-024', 'type' => 'cat6a', 'color' => 'red', 'length' => 1],
            [6, 'OPS-HV03 NIC 1', 'rj45', 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 50, 60], 'lag' => 'Po3', 'far' => ['srv3', 1], 'cable' => 'R1-025', 'type' => 'cat6a', 'color' => 'blue', 'length' => 1.5],
            [7, 'OPS-HV03 NIC 2', 'rj45', 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 50, 60], 'lag' => 'Po3', 'far' => ['srv3', 2], 'cable' => 'R1-026', 'type' => 'cat6a', 'color' => 'red', 'length' => 1.5],
            [8, 'Backup NAS', 'rj45', 'mode' => 'access', 'native' => 50, 'far' => ['nas', 1], 'cable' => 'R1-027', 'type' => 'cat6', 'color' => 'green', 'length' => 2],
            [9, 'UPS A card', 'rj45', 'mode' => 'access', 'native' => 99, 'far' => ['upsa', 1]],
            [10, 'UPS B card', 'rj45', 'mode' => 'access', 'native' => 99, 'far' => ['upsb', 1]],
            [11, 'AP operations floor', 'rj45', 'mode' => 'trunk', 'native' => 99, 'tagged' => [10], 'poe' => 'poe_bt', 'far' => ['opsap', 1]],
            // The first four desks go through the patch panels (the rest predate them): switch, rack panel, floor
            // panel, desk.
            ...collect(range(1, 9))->map(fn ($n) => [11 + $n, sprintf('OPS-PC%02d', $n), 'rj45', 'mode' => 'access', 'native' => 10,
                ...($n <= 4 ? ['far' => ['opspp1', $n], 'far_side' => 'front', 'cable' => sprintf('PP1-%02d', $n), 'type' => 'cat6', 'color' => 'blue', 'length' => 1, 'unit' => 'ft'] : ['far' => ["opspc{$n}", null]])])->all(),
            [49, 'SAN controller A', 'sfp_plus', 'mode' => 'access', 'native' => 60, 'tech' => 'iscsi', 'far' => ['san', 1], 'cable' => 'R1-F01', 'type' => 'om4', 'color' => 'aqua', 'length' => 3],
            [50, 'SAN controller B', 'sfp_plus', 'mode' => 'access', 'native' => 60, 'tech' => 'iscsi', 'far' => ['san', 2], 'cable' => 'R1-F02', 'type' => 'om4', 'color' => 'aqua', 'length' => 3],
            [51, 'SFP+ 3', 'sfp_plus'],
            [52, 'SFP+ 4', 'sfp_plus'],
        ], $opsVlans, ['Po1' => [2, 3], 'Po2' => [4, 5], 'Po3' => [6, 7]]);
        $this->ports('opsfw', [[1, 'wan1', 'rj45', 'is_uplink' => true, 'circuit' => $circuits['ops']], [2, 'wan2', 'rj45', 'is_uplink' => true, 'circuit' => $backup],
            [7, 'port1', 'rj45', 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 50], 'far' => ['opssw', 1], 'cable' => 'R1-001', 'type' => 'cat6a', 'color' => 'yellow', 'length' => 0.5]], $opsVlans);

        // Behind the rack panel, runs to the operations floor panel; its front ports are desk jacks to each PC.
        foreach (range(1, 4) as $n) {
            Connection::create(['a_asset_id' => $this->assets['opspp1']->getKey(), 'a_port' => (string) $n, 'a_port_number' => $n, 'a_side' => 'rear',
                'z_asset_id' => $this->assets['opspp2']->getKey(), 'z_port' => (string) $n, 'z_port_number' => $n, 'z_side' => 'rear',
                'cable_type' => 'cat6', 'cable_color' => 'blue', 'cable_length' => 30 + $n * 4, 'cable_length_unit' => 'm', 'cable_label' => sprintf('OPS-D%02d', $n)]);
            Connection::create(['a_asset_id' => $this->assets['opspp2']->getKey(), 'a_port' => (string) $n, 'a_port_number' => $n, 'a_side' => 'front',
                'z_asset_id' => $this->assets["opspc{$n}"]->getKey(), 'z_port' => 'NIC', 'cable_type' => 'cat6', 'cable_color' => 'gray', 'cable_length' => 7, 'cable_length_unit' => 'ft']);
        }

        // Every device in the rack with a console port, on the console server.
        foreach (['opsfw', 'opssw', 'srv1', 'srv2', 'srv3', 'san'] as $i => $key) {
            Connection::create(['a_asset_id' => $this->assets[$key]->getKey(), 'a_port' => 'Console', 'z_asset_id' => $this->assets['opscon']->getKey(),
                'z_port' => (string) ($i + 1), 'z_port_number' => $i + 1, 'cable_type' => 'console', 'cable_color' => 'black', 'cable_label' => sprintf('CON-%02d', $i + 1)]);
        }

        [, $hqVlans] = $sites['hq'];
        $this->ports('hqsw', [[1, 'Uplink to firewall', 'rj45', 'is_uplink' => true, 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 40]],
            [2, 'AP lobby', 'rj45', 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 40], 'poe' => 'poe_bt', 'far' => ['hqap1', 1]],
            [3, 'AP second floor', 'rj45', 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 40], 'poe' => 'poe_bt', 'far' => ['hqap2', 1]],
            [4, 'Copy room printer', 'rj45', 'mode' => 'access', 'native' => 10, 'far' => ['hqprn', null]],
            [6, 'Reception PC', 'rj45', 'mode' => 'access', 'native' => 10, 'far' => ['hqrcp', null]], [7, 'Reception phone', 'rj45', 'mode' => 'access', 'native' => 10, 'poe' => 'poe', 'far' => ['hqph', null]]], $hqVlans);
        $this->ports('hqfw', [[1, 'wan1', 'rj45', 'is_uplink' => true, 'circuit' => $circuits['hq']], [7, 'port1', 'rj45', 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 40], 'far' => ['hqsw', 1]]], $hqVlans);

        foreach (['ng', 'rs', 'lv', 'ch'] as $b) {
            [, $vlans] = $sites[$b];
            $this->ports("{$b}sw", [
                [1, 'Uplink to firewall', 'rj45', 'is_uplink' => true, 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 20, 30, 40]],
                [2, 'AP lobby', 'rj45', 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 40], 'poe' => 'poe_plus', 'far' => ["{$b}ap", 1]],
                ...collect([1, 2, 3])->map(fn ($n) => [2 + $n, 'Teller station '.$n, 'rj45', 'mode' => 'access', 'native' => 20, 'far' => ["{$b}tlr{$n}", null]])->all(),
                [6, 'Member services 1', 'rj45', 'mode' => 'access', 'native' => 10, 'far' => ["{$b}msr1", null]],
                [7, 'Member services 2', 'rj45', 'mode' => 'access', 'native' => 10, 'far' => ["{$b}msr2", null]],
                [8, 'Printer', 'rj45', 'mode' => 'access', 'native' => 10, 'far' => ["{$b}prn", null]],
                [9, 'Phone', 'rj45', 'mode' => 'access', 'native' => 10, 'poe' => 'poe', 'far' => ["{$b}ph", null]],
                [10, 'Drive up ATM', 'rj45', 'mode' => 'access', 'native' => 30, 'note' => 'Vendor managed. Do not repatch.'],
                [11, 'Lobby ATM', 'rj45', 'mode' => 'access', 'native' => 30, 'note' => 'Vendor managed. Do not repatch.'],
            ], $vlans);
            $this->ports("{$b}fw", [[1, 'wan1', 'rj45', 'is_uplink' => true, 'circuit' => $circuits[$b]], [4, 'internal1', 'rj45', 'mode' => 'trunk', 'native' => 99, 'tagged' => [10, 20, 30, 40], 'far' => ["{$b}sw", 1]]], $vlans);
        }
    }

    /**
     * The Operations Center's Hyper-V cluster: its three hosts, the virtual machines on them with their addresses in
     * the Servers subnet, an appliance, one machine moved between hosts and one decommissioned, so each page and its
     * history has something to show.
     */
    private function creditUnionVirtualMachines(): void
    {
        $this->on(690);
        $ops = Location::where('name', 'Operations Center')->firstOrFail();
        $cluster = Cluster::create(['name' => 'OPS Hyper-V', 'platform' => 'hyperv', 'location_id' => $ops->getKey(), 'management_url' => 'https://ops-wac01.fscu.local',
            'notes' => 'Three node failover cluster on the SAN. Keep one host\'s worth of memory free so a node can be patched.']);
        foreach ([1, 2, 3] as $n) {
            $host = $this->assets["srv{$n}"];
            $host->forceFill(['specs' => [...$host->specs, 'hypervisor' => 'hyperv', 'cpu_cores' => 32, 'ram' => '512 GB', 'os' => 'Windows Server 2022 Datacenter'],
                'cluster_id' => $cluster->getKey()])->save();
        }
        $servers = Subnet::where('network', '10.110.50.0/24')->firstOrFail();
        $machines = [];
        foreach ([
            ['DC01', 'dc01.fscu.local', 1, 'Windows Server', '2022', 2, 8, 'C: 80 GB', '10.110.50.31', 'Domain controller, DNS and DHCP.'],
            ['DC02', 'dc02.fscu.local', 2, 'Windows Server', '2022', 2, 8, 'C: 80 GB', '10.110.50.32', 'Domain controller and DNS.'],
            ['FS01', 'fs01.fscu.local', 1, 'Windows Server', '2022', 4, 16, 'C: 100 GB, D: 2 TB', '10.110.50.35', 'Department shares and redirected folders.'],
            ['PRINT01', 'print01.fscu.local', 3, 'Windows Server', '2022', 2, 8, 'C: 80 GB', '10.110.50.36', 'Print server for every branch.'],
            ['IMG01', 'img01.fscu.local', 2, 'Windows Server', '2022', 8, 32, 'C: 120 GB, D: 4 TB', '10.110.50.40', 'Check and document imaging.'],
            ['SQL01', 'sql01.fscu.local', 3, 'Windows Server', '2022', 8, 64, 'C: 120 GB, D: 1 TB, L: 200 GB', '10.110.50.41', 'SQL Server for imaging and the loan system.'],
            ['VEEAM01', 'veeam01.fscu.local', 3, 'Windows Server', '2022', 4, 16, 'C: 100 GB', '10.110.50.45', 'Veeam Backup and Replication, to ops-bak01.'],
        ] as [$name, $hostname, $host, $os, $version, $vcpus, $memory, $disks, $ip, $notes]) {
            $machines[$name] = VirtualMachine::create(['name' => $name, 'hostname' => $hostname, 'cluster_id' => $cluster->getKey(), 'host_asset_id' => $this->assets["srv{$host}"]->getKey(),
                'os' => $os, 'os_version' => $version, 'vcpus' => $vcpus, 'memory_gb' => $memory, 'disks' => $disks, 'notes' => $notes]);
            $servers->addresses()->make(['address' => $ip, 'kind' => 'static', 'virtual_machine_id' => $machines[$name]->getKey(), 'hostname' => $hostname])->save();
        }
        $analyzer = VirtualMachine::create(['kind' => 'appliance', 'name' => 'FAZ01', 'hostname' => 'faz01.fscu.local', 'cluster_id' => $cluster->getKey(),
            'host_asset_id' => $this->assets['srv2']->getKey(), 'os' => 'FortiAnalyzer VM', 'os_version' => '7.4.3', 'vendor_id' => $this->vendors['Fortinet']->getKey(),
            'vcpus' => 4, 'memory_gb' => 16, 'disks' => '500 GB', 'notes' => 'Logs from every FortiGate, kept 365 days for the examiners.']);
        $servers->addresses()->make(['address' => '10.110.50.50', 'kind' => 'static', 'virtual_machine_id' => $analyzer->getKey(), 'hostname' => 'faz01.fscu.local'])->save();
        $old = VirtualMachine::create(['name' => 'DC-OLD', 'hostname' => 'fscu-dc.fscu.local', 'cluster_id' => $cluster->getKey(), 'host_asset_id' => $this->assets['srv1']->getKey(),
            'os' => 'Windows Server', 'os_version' => '2012 R2', 'vcpus' => 2, 'memory_gb' => 4, 'notes' => 'The old domain controller, demoted after DC01 and DC02 took over.']);

        // The old domain controller retired; the file server live migrated during patching, so its history shows the
        // move.
        $this->on(200);
        $old->forceFill(['status' => 'decommissioned', 'decommissioned_at' => now()])->save();
        $this->on(40);
        $machines['FS01']->update(['host_asset_id' => $this->assets['srv2']->getKey()]);
    }

    /** The credit union's important addresses, two of them starred by the admin. */
    private function creditUnionLinks(): void
    {
        $this->on(60);
        $this->links([
            ['Microsoft 365 admin center', 'https://admin.microsoft.com', 'Admin portals', 'sso', 'Entra, your admin account (adm-)', null, null, 'Licenses, mailboxes and the tenant settings.', [$this->vendors['Microsoft']], false],
            ['Entra admin center', 'https://entra.microsoft.com', 'Admin portals', 'sso', 'Entra, your admin account (adm-)', null, null, 'Conditional access, groups and the TekStacks sign in app.', [], false],
            ['Windows Admin Center', 'https://ops-wac01.fscu.local', 'Admin portals', 'sso', 'Domain admin account', null, null, 'Manages the OPS Hyper-V cluster.', [$this->assets['srv1'], $this->assets['srv2'], $this->assets['srv3']], false],
            ['FortiAnalyzer', 'https://faz01.fscu.local', 'Network', 'username', null, 'admin', 'Keeper: IT / FortiAnalyzer', 'Logs from every FortiGate, kept 365 days.', [], false],
            ['Dell support', 'https://www.dell.com/support', 'Vendors', 'username', null, 'it@fscu.example', 'Keeper: IT / Dell TechDirect', 'ProSupport cases for the servers and the SAN.', [$this->vendors['Dell']], false],
        ], ['Microsoft 365 admin center', 'Windows Admin Center']);
    }

    /**
     * Features the marketing screenshots do not show, so each can be tried on dev: branch cameras, management links,
     * faceplates from the device library, QR labels and the found page. The rack, cable, subnet and console data is in
     * creditUnionNetwork.
     */
    private function creditUnionSinceScreenshots(): void
    {
        $this->on(400);
        $rows = [];
        foreach (self::BRANCHES as $b => [$name, $code]) {
            $rows[] = ["{$b}cam1", 'axis-p3265', strtolower("{$code}-cam-lobby"), $name, 'Lobby', 'bought' => 400, 'vendor' => 'CDW'];
            if (! in_array($b, ['hq', 'ops'], true)) {
                $rows[] = ["{$b}cam2", 'axis-q1806', strtolower("{$code}-cam-driveup"), $name, 'Drive up', 'bought' => 400, 'vendor' => 'CDW', 'notes' => 'Covers the drive up lanes and the ATM.'];
            }
        }
        $this->equip($rows);

        // Management links on everything with a web console.
        foreach ($this->assets as $key => $asset) {
            if (isset($this->ips[$key]) && in_array($asset->type->key, ['server', 'switch', 'firewall', 'ups', 'pdu', 'console_server', 'storage', 'access_point'], true)) {
                $asset->forceFill(['specs' => [...($asset->specs ?? []), 'management_url' => 'https://'.$this->ips[$key]]])->save();
            }
        }

        // The real faceplate on the rack drawing wherever the device library knows the model.
        $catalog = app(ModelMatch::class);
        foreach ($this->assets as $asset) {
            if ($entry = $catalog->exact($asset->manufacturer?->name, $asset->model, $asset->type->key)) {
                $asset->forceFill(['device_model_id' => $entry->getKey()])->save();
            }
        }

        // QR labels: the found page shows details and mentions a reward; the laptops already have their codes printed.
        $this->tenant->forceFill(['settings' => [...($this->tenant->settings ?? []), 'qr_found_reports' => true, 'qr_public_view' => true,
            'qr_public_contact' => 'IT Service Desk, (555) 014-2200', 'qr_reward' => true]])->save();
        collect($this->assets)->filter(fn (Asset $a) => $a->type->key === 'laptop' && ! $a->isDisposed())->take(20)->each(fn (Asset $a) => AssetShareCode::for($a));
        $this->act($this->admin);
    }

    private function creditUnionRecords(): void
    {
        // Software and licenses.
        $this->on(800);
        $current = collect($this->people)->filter(fn (Employee $e) => $e->account_enabled)->keys()->all();
        $e3 = $this->license(['Microsoft 365', 'Microsoft', 'productivity'], ['name' => 'E3', 'kind' => 'user', 'seats' => 80, 'vendor' => 'Microsoft', 'term' => 'year', 'expires' => 141, 'auto_renew' => true, 'cost' => 34560, 'order_number' => 'EA-6612094']);
        $this->seats($e3, $current, 790);
        $acrobat = $this->license(['Adobe Acrobat Pro', 'Adobe', 'productivity'], ['name' => 'Teams, annual', 'kind' => 'user', 'seats' => 10, 'vendor' => 'CDW', 'term' => 'year', 'expires' => 33, 'auto_renew' => false, 'cost' => 2878.80]);
        $this->seats($acrobat, ['Diane Kowal', 'Aaron Fitch', 'Melissa Grant', 'Carl Jansen', 'Erica Holt', 'Bethany Cole', 'Ian Prescott', 'Monica Faulk', 'Linda Carver'], 500);
        $knowbe4 = $this->license(['KnowBe4 Security Awareness Training', 'KnowBe4', 'security'], ['name' => 'Diamond', 'kind' => 'user', 'seats' => 80, 'vendor' => 'KnowBe4', 'term' => 'year', 'expires' => 61, 'auto_renew' => true, 'cost' => 3840]);
        $this->seats($knowbe4, $current, 700);
        $veeam = $this->license(['Veeam Data Platform Foundation', 'Veeam', 'security'], ['name' => 'Universal licenses', 'kind' => 'device', 'seats' => 10, 'vendor' => 'Veeam', 'term' => 'year', 'expires' => 205, 'auto_renew' => true, 'cost' => 4250, 'license_key' => 'VEEAM-UL-10-FSCU-5521-0098']);
        $this->deviceSeats($veeam, ['srv1', 'srv2', 'srv3', 'nas']);
        $edr = $this->license(['SentinelOne Singularity Complete', 'SentinelOne', 'security'], ['name' => 'Endpoint protection', 'kind' => 'device', 'seats' => 150, 'vendor' => 'CDW', 'term' => 'year', 'expires' => 98, 'auto_renew' => true, 'cost' => 11250]);
        $this->deviceSeats($edr, collect($this->assets)->filter(fn (Asset $a) => in_array($a->type->key, ['laptop', 'desktop', 'server'], true) && ! $a->isDisposed())->keys()->all());
        $acrobat->subscribers()->attach([$this->users['renee']->getKey(), $this->users['sam']->getKey()]);
        $knowbe4->subscribers()->attach([$this->users['naomi']->getKey()]);

        $this->services([
            ['fscu.example', 'domain', 'Cloudflare', 'year', 10.44, 800, 47, true, ['dns_host' => 'Cloudflare', 'portal_url' => 'https://dash.cloudflare.com']],
            ['fscuonline.example', 'domain', 'Cloudflare', 'year', 10.44, 800, 163, true, ['dns_host' => 'Cloudflare']],
            ['Online banking EV certificate', 'certificate', 'Sectigo', 'year', 499, 700, 18, false, ['hostnames' => "online.fscu.example\nfscuonline.example", 'reference' => 'SEC-EV-7710342']],
            ['Website certificate', 'certificate', 'Sectigo', 'year', 89, 700, 95, false, ['hostnames' => "fscu.example\nwww.fscu.example"]],
            ['Microsoft 365 tenant', 'subscription', 'Microsoft', 'month', 2880, 800, 12, true, ['quantity' => 80, 'account_number' => 'fscu.onmicrosoft.example', 'portal_url' => 'https://admin.microsoft.com']],
            ['Alkami digital banking platform', 'hosting', 'Alkami', 'year', 42000, 800, 230, true, ['notes' => 'Hosted online and mobile banking for members. Contract renews each January.']],
            ['Cyber liability insurance', 'other', null, 'year', 18500, 365, 79, false, ['reference' => 'CL-2291-0047']],
            ['FortiCare support for all FortiGates', 'support', 'Fortinet', 'year', 6120, 760, 112, true, ['reference' => 'FC-FSCU-6UNIT']],
        ]);

        // Documentation.
        $this->on(700);
        $compliance = $this->space('Compliance', 'Policies, plans and exam preparation', "What the examiners ask for, in one place.\n");
        $policies = $this->page('Policies and plans', "Plans the examiners ask for. Reviewed every year by the IT steering committee.\n", $compliance, 1);
        $this->page('Incident response plan', $this->incidentResponseDoc(), $policies, 1);
        $this->page('Disaster recovery runbook', $this->disasterRecoveryDoc(), $policies, 2);
        $this->on(60);
        $this->page('Exam preparation checklist', "Get ready for the NCUA examination and the annual IT audit.\n\n## Six weeks out\n\n- [x] Pull the equipment list from TekStacks and confirm every item has an owner and location\n- [x] Export the change log for the last 12 months\n- [ ] Confirm the incident response plan was tested this year\n- [ ] Collect the latest penetration test report and remediation status\n\n## Four weeks out\n\n- [ ] Board approved information security program, signed\n- [ ] Vendor management reviews for core processor, digital banking and ATM vendor\n- [ ] KnowBe4 training completion report, all staff\n- [ ] Access review for the core system, signed by department heads\n\n## Two weeks out\n\n- [ ] Backup restore test results from Veeam\n- [ ] Firewall rule review with change tickets\n- [ ] List of staff who left this year, with dates their access was removed\n", $policies, 3);
        $this->on(690);
        $infrastructure = $this->space('Infrastructure', 'Network, servers and branches', "How the systems behind every branch are built.\n");
        $network = $this->page('Network', "How the network is built and why.\n", $infrastructure, 2);
        $this->page('Branch network standard', $this->branchStandardDoc(), $network, 1);
        $this->page('Branch directory', collect(self::BRANCHES)->map(fn ($b) => "| {$b[0]} | {$b[1]} | {$b[3]} | 10.{$b[2]}.0.0/16 |")->prepend("| Site | Code | Address | Range |\n| --- | --- | --- | --- |")->join("\n")."\n", $network, 2);
        $this->page('Operations Center server room', "Rack OPS-R1 holds the Hyper-V cluster ([[OPS-HV01]], [[OPS-HV02]], [[OPS-HV03]]), the SAN [[ops-san01]] and the backup repository [[ops-bak01]].\n\nEach device has two power supplies: A side from [[ops-ups-a]] on circuit 21, B side from [[ops-ups-b]] on circuit 22. Runtime at normal load is about 35 minutes; the generator starts within 30 seconds.\n", $network, 3);

        foreach (['Incident response plan', 'Branch directory'] as $title) {
            app(SavePage::class)->pin(null, DocPage::where('title', $title)->sole());
        }

        // Change log, with approvals.
        $this->approvedChange(['title' => 'Require MFA for all staff and block legacy authentication', 'reason' => 'Examiner finding from last year and cyber insurance requirement.', 'days' => 75, 'by' => 'sam', 'approver' => 'naomi', 'status' => 'done',
            'description' => 'Rolled out in three waves: IT, Headquarters, then branches. Conditional Access policy CA01 now applies to All Staff. Legacy authentication blocked by CA02.',
            'rollback' => 'Set CA01 and CA02 to report only.', 'targets' => [['kind' => 'group', 'label' => 'All Staff'], ['kind' => 'other', 'label' => 'Conditional Access CA01 and CA02']], 'requested_by' => 'Renee Alvarez']);
        $this->approvedChange(['title' => 'Upgrade core switch firmware', 'reason' => 'Vendor fix for a memory leak on the USW-Pro-48-PoE.', 'days' => 30, 'by' => 'jake', 'approver' => 'renee', 'status' => 'done',
            'description' => 'Upgraded ops-core01 during the Sunday maintenance window. Cluster traffic failed over cleanly on the LAGs.', 'rollback' => 'Boot the previous image from the backup partition.',
            'targets' => [['kind' => 'equipment', 'record' => 'opssw']]]);
        $this->approvedChange(['title' => 'Allow the card processor\'s new address range through the firewall', 'reason' => 'The card processor moved data centers.', 'days' => 9, 'by' => 'jake', 'approver' => 'naomi', 'status' => 'done',
            'targets' => [['kind' => 'firewall', 'label' => 'ops-fw01 policy 41: card processor to card services'], ['kind' => 'equipment', 'record' => 'opsfw']]]);
        $this->approvedChange(['title' => 'Replace the Cedar Hollow internet line with fiber', 'reason' => 'The cable line drops during storms.', 'days' => -6, 'by' => 'jake', 'approver' => 'renee', 'status' => 'planned',
            'targets' => [['kind' => 'equipment', 'record' => 'chfw']]]);
        $this->approvedChange(['title' => 'Open SFTP to the new statement printing vendor', 'reason' => 'Member statements move to a new print vendor in the next quarter.', 'days' => -14, 'by' => 'sam', 'approver' => null, 'status' => 'planned',
            'targets' => [['kind' => 'firewall', 'label' => 'ops-fw01: outbound SFTP to the statement vendor']]]);

        // Files and snippets.
        $this->on(300);
        $this->snippet('Clear a stuck receipt printer queue', 'For when a teller station stops printing receipts.', 'clear-receipt-queue.ps1', 'powershell',
            "Stop-Service -Name Spooler -Force\nRemove-Item -Path \"\$env:SystemRoot\\System32\\spool\\PRINTERS\\*\" -Force\nStart-Service -Name Spooler\nGet-Printer | Where-Object Name -like '*TM-T88*' | Format-Table Name, PrinterStatus\n");
        $this->on(120);
        $this->snippet('BitLocker status on branch PCs', 'Checks every teller and member service PC in a branch OU.', 'bitlocker-report.ps1', 'powershell',
            "Get-ADComputer -SearchBase 'OU=Branches,DC=fscu,DC=example' -Filter * | ForEach-Object {\n    Invoke-Command -ComputerName \$_.Name -ScriptBlock {\n        Get-BitLockerVolume -MountPoint C: | Select-Object @{n='Computer';e={\$env:COMPUTERNAME}}, ProtectionStatus, EncryptionPercentage\n    }\n} | Format-Table -AutoSize\n");

        $this->tasks([
            ['Collect Victor Osei\'s laptop from Headquarters', -2, 'luis', 'His last day was twelve days ago. Laptop and charger.'],
            ['Send the exam document request list to department heads', 5, 'naomi', null],
            ['Schedule the quarterly Veeam restore test', 9, 'sam', null],
            ['Renew Adobe Acrobat seats', 25, 'renee', 'Ten seats. Compliance and lending use them.'],
            ['Replace the toner in the Riverside printer', 1, 'tina', null],
            ['Review firewall rules before the audit', -20, 'jake', null, true],
        ]);
    }

    private function incidentResponseDoc(): string
    {
        return <<<'MD'
## Purpose

How Federal State Credit Union detects, contains and recovers from a security incident, and who must be told.

## Roles

| Role | Person | Backup |
| --- | --- | --- |
| Incident lead | Naomi Sterling, Information Security Officer | Renee Alvarez |
| Technical lead | Sam Whitlock, Systems Administrator | Jake Lindholm |
| Communications | Sharon Lindgren, VP of Member Experience | Jenna Morales |
| Regulatory notice | Diane Kowal, BSA Officer | Catherine Holloway |

## Steps

1. **Detect and report.** Anyone who suspects an incident calls the help desk at extension 2125.
2. **Assess.** The incident lead decides the severity within 30 minutes.
3. **Contain.** Isolate affected devices with SentinelOne, disable affected accounts in Entra.
4. **Notify.** A reportable cyber incident goes to the NCUA within 72 hours. Members are notified as state law requires.
5. **Recover.** Restore from Veeam, confirm with the business owner, and watch for 30 days.
6. **Review.** Record the incident as a change with what was learned, within two weeks.

## Contacts

- Cyber insurance claims line: on the policy in Services
- Outside forensics firm: retained through the insurer
MD;
    }

    private function disasterRecoveryDoc(): string
    {
        return <<<'MD'
## Recovery targets

| System | Recovery time | Data loss allowed |
| --- | --- | --- |
| Core processing (hosted) | Vendor, 4 hours | None |
| Online banking (hosted) | Vendor, 2 hours | None |
| File, print and imaging | 8 hours | 24 hours |
| Email (Microsoft 365) | Microsoft | None |

## If the Operations Center is lost

1. Declare a disaster: Renee Alvarez or Angela Whitmore.
2. Headquarters becomes the primary site. The backup copy on the Headquarters NAS is restored to the standby host.
3. Branches keep working: their tunnels fail over to Headquarters automatically.
4. Call Dell ProSupport Mission Critical for replacement hardware.

```mermaid
flowchart LR
  OPS[Operations Center] -->|nightly Veeam copy| HQ[Headquarters NAS]
  OPS -->|weekly| CLOUD[Immutable cloud copy]
  HQ -->|restore| STANDBY[Standby host at HQ]
```

## Testing

Restore test every quarter, full failover test every year. Record each test in the change log.
MD;
    }

    private function branchStandardDoc(): string
    {
        return <<<'MD'
Every branch is built the same way, so any technician can work on any branch.

```mermaid
flowchart TB
  ISP[Internet circuit] --> FW[FortiGate 60F]
  FW -.IPsec.-> OPS[Operations Center]
  FW --> SW[USW-Pro-24-PoE]
  SW --> TLR[Teller VLAN 20: teller PCs, check scanners, receipt printers]
  SW --> STAFF[Staff VLAN 10: member service desks, printer, phone]
  SW --> ATM[ATM VLAN 30: vendor managed ATMs]
  SW --> AP[U6-Pro access point]
  AP --> WIFI[Member Wi-Fi VLAN 40: internet only]
```

## Addressing

Each branch has its own 10.x.0.0/16. The third octet is the VLAN: 10.121.20.0/24 is the Teller VLAN at Northgate.

## Rules

- Member Wi-Fi reaches the internet only. No route to any internal network.
- The ATM VLAN reaches the ATM processor only, through the tunnel to the Operations Center.
- Teller stations reach the core processor and the imaging system, nothing else.
- Switch ports 10 and 11 belong to the ATM vendor. Never repatch them.
MD;
    }

    // Building blocks.

    private function enter(Organization $org, string $domain): void
    {
        $this->tenancy->useOrganization($org);
        $this->org = $org;
        $this->domain = $domain;
        $this->series = null;
        $this->people = [];
        $this->assets = [];
        $this->contracts = [];
        $this->ips = [];
    }

    /** @param list<string> $locations @param list<string> $departments */
    private function lists(array $locations, array $departments): void
    {
        foreach ($locations as $name) {
            Location::named($name);
        }
        foreach ($departments as $name) {
            Department::named($name);
        }
        foreach (['USB-C charger', 'Wireless mouse', 'Laptop bag', 'Stylus', 'USB-C cable', 'Phone case', 'Protective case'] as $name) {
            Accessory::named($name);
        }
    }

    private function tagSeries(string $name, string $prefix, int $padding, int $start, int $end): void
    {
        $this->series = AssetTagSeries::create(['name' => $name, 'kind' => AssetTagSeries::NUMBERED, 'prefix' => $prefix, 'padding' => $padding, 'start_number' => $start, 'end_number' => $end]);
    }

    /** @param list<array{0: string, 1: string, 2: string, 3: bool}> $rows */
    private function orgContacts(array $rows): void
    {
        foreach ($rows as [$name, $role, $phone, $primary]) {
            $contact = new Contact(['name' => $name, 'role' => $role, 'phone' => $phone, 'email' => $this->email($name), 'is_primary' => $primary]);
            $contact->forceFill(['organization_id' => $this->org->getKey()])->save();
        }
    }

    /** @param list<array{0: string, 1: string, 2: string, 3: string, 4: ?int, 5: int, 6?: ?string, 7?: bool}> $rows */
    private function employees(string $mainNumber, array $rows): void
    {
        foreach ($rows as $row) {
            [$name, $title, $department, $location, $extension, $since] = $row;
            $this->on($since);
            $this->people[$name] = Employee::create([
                'name' => $name, 'email' => $this->email($name), 'job_title' => $title,
                'department_id' => Department::where('name', $department)->value('id'), 'location_id' => Location::where('name', $location)->value('id'),
                'phone' => $extension ? $mainNumber : null, 'extension' => $extension ? (string) $extension : null, 'mobile' => $row[6] ?? null, 'is_contractor' => $row[7] ?? false,
            ]);
        }
    }

    private function leaves(string $name, int $daysAgo): void
    {
        $this->on($daysAgo);
        $this->people[$name]->update(['account_enabled' => false]);
    }

    /**
     * @param array{vendor: string, name: string, order_number: string, contract_number: string, coverage: string,
     * bought: int, years: int, cost: float} $c
     */
    private function contract(string $key, array $c): void
    {
        $bought = $this->realNow->copy()->subDays($c['bought']);
        $this->on(min($c['bought'], (int) $this->org->created_at->diffInDays($this->realNow, true)));
        $this->contracts[$key] = WarrantyContract::create([
            'vendor_id' => $this->vendors[$c['vendor']]->getKey(), 'name' => $c['name'], 'order_number' => $c['order_number'], 'contract_number' => $c['contract_number'],
            'coverage' => $c['coverage'], 'purchased_at' => $bought->toDateString(), 'starts_at' => $bought->toDateString(), 'ends_at' => $bought->copy()->addYears($c['years'])->toDateString(), 'cost' => $c['cost'],
        ]);
    }

    /**
     * Adds each piece of equipment on the day it arrived (or the day the client came on board, for older
     * equipment), then plays its history: assignments, returns, repairs and disposal.
     *
     * @param  list<array<int|string, mixed>>  $rows  [key, product, name, location, room, ...options]
     */
    private function equip(array $rows): void
    {
        $orgSince = (int) $this->org->created_at->diffInDays($this->realNow, true);

        foreach ($rows as $row) {
            [$key, $productKey, $name, $location, $room] = $row;
            $product = self::PRODUCTS[$productKey];
            [$typeKey, $makeName, $model, $price] = $product;
            $defaults = $product[4] ?? [];
            $extra = $product[5] ?? [];
            // A network role is a type now (Switch, Firewall, UPS...): the product's role names its type.
            $typeKey = isset($extra['role']) && $extra['role'] !== 'other' && isset($this->types[$extra['role']]) ? $extra['role'] : $typeKey;
            $contract = isset($row['contract']) ? $this->contracts[$row['contract']] : null;
            $bought = $contract ? (int) $contract->purchased_at->diffInDays($this->realNow, true) : ($row['bought'] ?? $orgSince);
            $make = $this->makes[$makeName] ??= Manufacturer::create(['name' => $makeName]);

            $this->on(min($bought, $orgSince));
            $specs = $this->specs($typeKey, $makeName, $defaults, $row);
            $mac = $specs['mac_address'] ?? null;
            unset($specs['mac_address']);
            $asset = new Asset([
                'asset_type_id' => $this->types[$typeKey]->getKey(), 'manufacturer_id' => $make->getKey(), 'model' => $model, 'name' => $name,
                'serial_number' => $this->serial($makeName, $typeKey, $productKey), 'location_id' => ($locationId = Location::where('name', $location)->value('id')), 'room_id' => $room && $locationId ? Room::firstOrCreate(['location_id' => $locationId, 'name' => $room])->getKey() : null,
                'department_id' => isset($row['dept']) ? Department::where('name', $row['dept'])->value('id') : null,
                'condition' => ($row['cond'] ?? null) ?: ($bought > 365 ? AssetCondition::Good->value : AssetCondition::New->value),
                'is_loaner' => $row['loaner'] ?? false, 'purchased_at' => $this->realNow->copy()->subDays($bought)->toDateString(), 'purchase_price' => $price,
                'vendor_id' => isset($row['vendor']) ? $this->vendors[$row['vendor']]->getKey() : null, 'warranty_contract_id' => $contract?->getKey(),
                'order_number' => $contract ? null : sprintf('PO-%d-%04d', $this->realNow->copy()->subDays($bought)->year, mt_rand(100, 9999)),
                'warranty_expires_at' => $contract ? null : $this->realNow->copy()->subDays($bought)->addYears(in_array($typeKey, Asset::NETWORK_TYPES, true) && $typeKey !== 'server' ? 1 : 3)->toDateString(),
                'specs' => $specs ?: null, 'identifiers' => $extra['ids'] ?? null, 'notes' => $row['notes'] ?? null,
                'custom' => isset($row['custom']) ? ['enrolled_in_intune' => $row['custom']] : null,
            ]);
            $asset->asset_tag = app(TagAllocator::class)->next($this->series);
            $asset->asset_tag_series_id = $this->series->getKey();
            $asset->forceFill(array_filter([
                'port_count' => $extra['ports'] ?? null,
                'power_watts' => $extra['watts'] ?? null, 'power_capacity_w' => $extra['capacity'] ?? null,
            ]));
            $asset->save();
            if ($mac !== null) {
                (new AssetMacAddress)->forceFill(['asset_id' => $asset->getKey(), 'organization_id' => $asset->organization_id, 'address' => MacAddress::digits($mac),
                    'label' => in_array($typeKey, ['laptop', 'desktop'], true) ? 'Ethernet' : null])->save();
            }
            $this->assets[$key] = $asset;
            if (isset($row['ip'])) {
                $this->ips[$key] = $row['ip'];
            }

            foreach ($row['history'] ?? [] as $event) {
                $this->history($asset, $typeKey, $event);
            }
        }
    }

    /** @param array<string, string> $defaults @param array<int|string, mixed> $row @return array<string, string> */
    private function specs(string $type, string $make, array $defaults, array $row): array
    {
        $specs = $defaults;
        $networked = in_array($type, Asset::NETWORK_TYPES, true) && $type !== 'patch_panel';
        if (in_array($type, ['laptop', 'desktop'], true) || $networked || ($type === 'printer' && isset($row['ip']))) {
            $specs['mac_address'] = $this->mac($make);
        }
        if (isset($row['ip']) && ($networked || $type === 'printer')) {
            $specs['ip_address'] = $row['ip'];
        }
        if ($type === 'phone') {
            $specs['phone_number'] = $row['phone'] ?? null;
            if ($make === 'Apple') {
                $specs['imei'] = '35'.$this->digits(13);
            }
        }
        if ($type === 'server') {
            $specs['rack_location'] = $row['rack'] ?? 'IT closet, Rack A, U4';
        }

        return array_filter($specs);
    }

    /** @param array<int, mixed> $event */
    private function history(Asset $asset, string $type, array $event): void
    {
        $custody = app(Custody::class);
        $day = in_array($event[0], ['assign', 'status'], true) ? $event[2] : $event[1];
        $this->on($day);
        $asset->refresh();
        $by = $this->userAt($day);
        $this->act($by);

        match ($event[0]) {
            'assign' => $custody->assign($asset, $this->people[$event[1]], $by, null, $event[3] ?? (self::ACCESSORIES[$type] ?? []),
                isset($event[4]) ? $this->realNow->copy()->subDays($event[4])->toDateString() : null),
            'return' => $custody->checkIn($asset, $by, $event[3] ?? null, AssetCondition::from($event[2]), returned: $event[4] ?? null),
            'status' => $custody->move($asset, ['status_id' => Status::where('name', $event[1])->value('id')], $by, $event[3] ?? null),
            'dispose' => app(DisposeAsset::class)($asset, DisposalMethod::from($event[2]), $by->can('assets.dispose') ? $by : $this->admin, $event[3] ?? null, now()->subDays(2), 'NIST 800-88 purge, certificate on file', null, $this->vendors['Recycler']->getKey()),
        };
        $this->act($this->admin);
    }

    /** @param list<array{0: int, 1: string, 2: ?string}> $rows @return array<int, Vlan> */
    private function vlans(Location $location, array $rows): array
    {
        $vlans = [];
        foreach ($rows as [$number, $name, $description]) {
            $vlans[$number] = Vlan::create(['number' => $number, 'name' => $name, 'description' => $description]);
            $vlans[$number]->locations()->attach($location);
        }

        return $vlans;
    }

    /**
     * One /24 per VLAN, with the gateway on .1, a DHCP pool where people connect, and every piece of
     * equipment given an address in its range recorded against it.
     *
     * @param  array<int, Vlan>  $vlans  @param array<int, string> $names
     * @return array<int, Subnet>
     */
    private function subnets(Location $location, array $vlans, string $prefix, array $names, array $pools = [10, 20, 30, 40, 50]): array
    {
        $subnets = [];
        foreach ($names as $number => $name) {
            $base = "{$prefix}.{$number}";
            $pool = in_array($number, $pools, true);
            $subnets[$number] = Subnet::create([
                'network' => "{$base}.0/24", 'name' => $name, 'vlan_id' => $vlans[$number]->getKey(), 'gateway' => "{$base}.1",
                'dns_servers' => $number === 40 ? '1.1.1.1, 1.0.0.1' : "{$base}.1", 'dhcp_start' => $pool ? "{$base}.100" : null, 'dhcp_end' => $pool ? "{$base}.199" : null,
            ]);
        }

        foreach ($this->assets as $key => $asset) {
            $ip = $this->ips[$key] ?? null;
            $match = $ip ? collect($subnets)->first(fn (Subnet $s) => str_starts_with($ip, substr($s->network, 0, strrpos($s->network, '.')).'.')) : null;
            if ($match && $ip !== $match->gateway) {
                $match->addresses()->create(['address' => $ip, 'kind' => $asset->type->key === 'desktop' ? 'dhcp' : 'static', 'asset_id' => $asset->getKey(), 'hostname' => $asset->name]);
            }
        }

        return $subnets;
    }

    /**
     * Describes ports on a device and wires their connections, as the port map would.
     *
     * @param  list<array<int|string, mixed>>  $rows  [number, name, kind, ...options]
     * @param  array<int, Vlan>  $vlans
     * @param  array<string, list<int>>  $lags
     */
    private function ports(string $key, array $rows, array $vlans, array $lags = []): void
    {
        $asset = $this->assets[$key];
        $lagIds = [];
        foreach ($lags as $name => $members) {
            $lagIds[$name] = $asset->lags()->create(['name' => $name, 'protocol' => 'lacp', 'note' => 'Members: '.implode(' and ', $members)])->getKey();
        }

        foreach ($rows as $row) {
            [$number, $name, $kind] = $row;
            $port = new Port(['number' => $number, 'name' => $name, 'kind' => $kind, 'speed' => $row['speed'] ?? null, 'poe' => $row['poe'] ?? null,
                'is_uplink' => $row['is_uplink'] ?? false, 'mode' => $row['mode'] ?? null, 'technology' => $row['tech'] ?? 'ethernet', 'note' => $row['note'] ?? null]);
            $port->asset_id = $asset->getKey();
            $port->native_vlan_id = isset($row['native']) ? $vlans[$row['native']]->getKey() : null;
            $lag = collect($lags)->search(fn (array $members) => in_array($number, $members, true));
            $port->lag_id = $lag === false ? null : $lagIds[$lag];
            $port->save();
            if (! empty($row['tagged'])) {
                $port->taggedVlans()->sync(collect($row['tagged'])->map(fn ($n) => $vlans[$n]->getKey())->all());
            }

            if (isset($row['far']) || isset($row['circuit'])) {
                [$farKey, $farNumber] = $row['far'] ?? [null, null];
                $far = $farKey ? $this->assets[$farKey] : null;
                $farName = $far && $farNumber ? ($far->ports()->where('number', $farNumber)->value('name') ?: ($far->type->key === 'access_point' ? 'eth0' : (string) $farNumber)) : null;
                Connection::create([
                    'a_asset_id' => $asset->getKey(), 'a_port' => $name, 'a_port_number' => $number,
                    'z_asset_id' => $far?->getKey(), 'z_port' => $farName, 'z_port_number' => $farNumber, 'z_circuit_id' => isset($row['circuit']) ? $row['circuit']->getKey() : null,
                    'z_side' => $row['far_side'] ?? null, 'cable_label' => $row['cable'] ?? null, 'cable_type' => $row['type'] ?? null, 'cable_color' => $row['color'] ?? null,
                    'cable_length' => $row['length'] ?? null, 'cable_length_unit' => isset($row['length']) ? ($row['unit'] ?? 'm') : null,
                ]);
            }
        }
    }

    /** @param array{0: string, 1: string, 2: string} $software @param array<string, mixed> $l */
    private function license(array $software, array $l): License
    {
        [$name, $publisher, $category] = $software;
        $product = Software::firstOrCreate(['name' => $name], ['publisher' => $publisher, 'category' => $category]);
        $expires = $this->realNow->copy()->addDays($l['expires']);
        $license = new License([
            'name' => $l['name'], 'kind' => $l['kind'], 'seats' => $l['seats'] ?? null, 'license_key' => $l['license_key'] ?? null,
            'vendor_id' => isset($l['vendor']) ? $this->vendors[$l['vendor']]->getKey() : null, 'order_number' => $l['order_number'] ?? null,
            'purchased_on' => $expires->copy()->subYear()->toDateString(), 'term' => $l['term'], 'expires_on' => $expires->toDateString(),
            'auto_renew' => $l['auto_renew'], 'cost' => $l['cost'], 'status' => 'active',
        ]);
        $license->software()->associate($product);
        $license->save();

        return $license;
    }

    /** @param list<string> $names */
    private function seats(License $license, array $names, int $daysAgo): void
    {
        $this->on($daysAgo);
        foreach (array_slice($names, 0, $license->seats ?? count($names)) as $name) {
            $employee = $this->people[$name] ?? null;
            if ($employee?->account_enabled && $employee->created_at->lte(now())) {
                $license->assignments()->create(['employee_id' => $employee->getKey(), 'assigned_on' => now()->toDateString()]);
            }
        }
    }

    /** @param list<string> $keys */
    private function deviceSeats(License $license, array $keys): void
    {
        foreach ($keys as $key) {
            $asset = $this->assets[$key];
            $license->assignments()->create(['asset_id' => $asset->getKey(), 'assigned_on' => $asset->created_at->toDateString()]);
        }
    }

    /**
     * @param  list<array{0: string, 1: string, 2: ?string, 3: string, 4: float, 5: int, 6: int, 7: bool, 8: array<string, mixed>}>  $rows
     *                                                                                                                                      [name, kind, vendor, term, cost, added days ago, expires in days, auto renew, extra]
     */
    private function services(array $rows): void
    {
        foreach ($rows as [$name, $kind, $vendor, $term, $cost, $added, $expiresIn, $autoRenew, $extra]) {
            $this->on($added);
            $expires = $this->realNow->copy()->addDays($expiresIn);
            $service = Service::create([
                'name' => $name, 'kind' => $kind, 'vendor_id' => $vendor ? $this->vendors[$vendor]->getKey() : null, 'term' => $term, 'cost' => $cost,
                'purchased_on' => $this->realNow->copy()->subDays($added)->toDateString(), 'expires_on' => $expires->toDateString(), 'auto_renew' => $autoRenew, 'status' => 'active',
                'issuer' => $kind === 'certificate' ? 'Sectigo Limited' : null, ...$extra,
            ]);
            $service->subscribers()->attach(collect($this->users)->take(2)->map->getKey()->values()->all());
            // As the daily check would have found it; services:check replaces this with what it really finds.
            if (in_array($kind, ['domain', 'certificate'], true)) {
                $service->forceFill(['checked_at' => $this->realNow->copy()->subHours(7), 'found_expires_on' => $expires->toDateString(),
                    'found_detail' => $kind === 'domain' ? 'Registered with Cloudflare, Inc.' : 'Issued by Sectigo Limited, served on '.$service->hostnameList()[0]])->saveQuietly();
            }
        }
    }

    /** A documentation space whose home page reads $body. */
    private function space(string $name, string $description, string $body): DocSpace
    {
        $by = $this->userAt((int) now()->diffInDays($this->realNow, true));
        $space = app(Spaces::class)->create(null, $name, $description, $by);
        app(SavePage::class)(null, $space->homePage, $name, $body, null, $by);

        return $space;
    }

    /** A page at the top of a space, or under another page. */
    private function page(string $title, string $body, DocSpace|DocPage $in, int $sort): DocPage
    {
        return app(SavePage::class)(null, new DocPage, $title, $body, $in instanceof DocPage ? $in : null, $this->userAt((int) now()->diffInDays($this->realNow, true)), $sort,
            space: $in instanceof DocSpace ? $in : null);
    }

    /**
     * Racks equipment by key ([key, lowest U, height, depth]) on the front rails, and sets non rack mount equipment on
     * shelves ([label, lowest U, height, keys]).
     *
     * @param  list<array{0: string, 1: int, 2: int, 3: string}>  $equipment
     * @param  list<array{0: string, 1: int, 2: int, 3: list<string>}>  $shelves
     */
    private function rackUp(Rack $rack, array $equipment, array $shelves = []): void
    {
        $place = app(RackPlacement::class);
        foreach ($equipment as [$key, $u, $units, $depth]) {
            $place->place(null, $this->assets[$key], $rack, $u, $units, $depth, 'front');
        }
        foreach ($shelves as [$label, $u, $units, $keys]) {
            $shelf = new RackItem(['kind' => 'shelf', 'label' => $label]);
            $place->placeItem(null, $shelf, $rack, $u, $units, 'half', 'front');
            foreach ($keys as $key) {
                $place->shelve(null, $this->assets[$key], $shelf);
            }
        }
    }

    /** @param array<string, mixed> $c */
    private function change(array $c): void
    {
        $when = $this->realNow->copy()->subDays($c['days']);
        $this->on(max($c['days'], 0) + ($c['status'] === 'planned' ? 3 : 1));
        $by = $this->users[$c['by']];
        $this->act($by);
        $targets = $this->changeTargets($c['targets'] ?? []);
        $done = $c['status'] === 'done';
        if ($done) {
            $this->on($c['days']);
        }
        app(SaveChange::class)(null, null, [
            'title' => $c['title'], 'reason' => $c['reason'], 'description' => $c['description'] ?? null, 'rollback' => $c['rollback'] ?? null, 'status' => $c['status'],
            'planned_for' => $when->copy()->setTime(12, 30), 'done_at' => $done ? $when->copy()->setTime(18, 30) : null,
            'requested_by' => isset($c['requested_by']) ? $this->people[$c['requested_by']]->public_id : null, 'done_by' => $done ? $by->public_id : null,
            'targets' => $targets,
        ], $by);
        $this->act($this->admin);
    }

    /** @param list<array<string, mixed>> $rows @return list<array<string, ?string>> */
    private function changeTargets(array $rows): array
    {
        return collect($rows)->map(function (array $t) {
            $record = $t['record'] ?? null;

            return ['kind' => $t['kind'], 'label' => $t['label'] ?? null, 'record' => match (true) {
                is_string($record) => $this->assets[$record]->public_id,
                $record !== null => $record->public_id,
                default => null,
            }];
        })->all();
    }

    /**
     * A change at a company that approves changes first: planned, approved, then done. @param array<string, mixed> $c
     */
    private function approvedChange(array $c): void
    {
        $save = app(SaveChange::class);
        $by = $this->users[$c['by']];
        $when = $this->realNow->copy()->subDays($c['days']);

        $this->on(max($c['days'], 0) + 5);
        $this->act($by);
        $change = $save(null, null, [
            'title' => $c['title'], 'reason' => $c['reason'], 'description' => $c['description'] ?? null, 'rollback' => $c['rollback'] ?? null, 'status' => 'planned',
            'planned_for' => $when->copy()->setTime(13, 0), 'requested_by' => isset($c['requested_by']) ? $this->people[$c['requested_by']]->public_id : null,
            'targets' => $this->changeTargets($c['targets'] ?? []),
        ], $by);

        if ($c['approver']) {
            $approver = $this->users[$c['approver']];
            $this->on(max($c['days'], 0) + 3);
            $this->act($approver);
            $save->approve(null, $change, $approver);
        }
        if ($c['status'] === 'done') {
            $this->on($c['days']);
            $this->act($by);
            $save->setStatus(null, $change->refresh(), 'done', $by);
        }
        $this->act($this->admin);
    }

    /** Ticks the first $ticked steps of the checklist the app started on its own for someone. */
    private function tickOpenChecklist(Employee $employee, int $ticked, string $by): void
    {
        $user = $this->users[$by];
        $checklist = Checklist::open()->whereMorphedTo('subject', $employee)->latest('id')->firstOrFail();
        foreach ($checklist->items()->get()->take($ticked) as $item) {
            $item->forceFill(['done_at' => now(), 'done_by_user_id' => $user->getKey()])->save();
        }
        $checklist->settle();
    }

    /** A version 4 UUID from the seeded generator, so ids repeat between runs. */
    private function uuid(): string
    {
        $hex = $this->code(32, '0123456789abcdef');

        return sprintf('%s-%s-4%s-%s%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 13, 3), '89ab'[mt_rand(0, 3)], substr($hex, 17, 3), substr($hex, 20, 12));
    }

    private function snippet(string $name, string $description, string $file, string $language, string $content): void
    {
        app(SaveFile::class)->snippet(null, null, $name, $description, [['name' => $file, 'language' => $language, 'content' => $content]], $this->userAt((int) now()->diffInDays($this->realNow, true)));
    }

    private function upload(string $name, string $description, string $content, string $mime): File
    {
        $path = tempnam(sys_get_temp_dir(), 'demo');
        file_put_contents($path, $content);
        try {
            return app(SaveFile::class)->upload(null, null, new UploadedFile($path, $name, $mime, null, true), $this->userAt((int) now()->diffInDays($this->realNow, true)), $name, $description);
        } finally {
            @unlink($path);
        }
    }

    private function template(string $name): ChecklistTemplate
    {
        return ChecklistTemplate::where('name', $name)->firstOrFail();
    }

    /** Starts a checklist and ticks its first $ticked steps over the following days. */
    /** Equipment part way through the Equipment retirement checklist; with $wipe, its drive is wiped and recorded. */
    private function retiring(string $key, int $ticked, string $by, int $daysAgo, ?string $wipe = null): void
    {
        $was = now()->copy();
        $this->on($daysAgo);
        $this->checklist($this->template('Equipment retirement'), $this->assets[$key], $ticked, $by);
        if ($wipe !== null) {
            $this->on(max(0, $daysAgo - 2));
            $this->assets[$key]->forceFill(['data_sanitized_at' => now()->startOfDay(), 'data_sanitization_method' => $wipe, 'data_sanitized_by_user_id' => $this->users[$by]->getKey()])->save();
        }
        Carbon::setTestNow($was);
    }

    private function checklist(ChecklistTemplate $template, Employee|Asset $subject, int $ticked, string $assignee, ?string $dueOn = null): void
    {
        $user = $this->users[$assignee];
        $startedDaysAgo = (int) now()->diffInDays($this->realNow, true);
        $this->act($user);
        $checklist = Checklist::start($template, $subject, $user, $dueOn, $user->getKey());

        foreach ($checklist->items()->get()->take($ticked)->values() as $i => $item) {
            $this->on(max(0, $startedDaysAgo - intdiv($i, 4)));
            $item->forceFill(['done_at' => now(), 'done_by_user_id' => $user->getKey()])->save();
        }
        $checklist->settle();
        $this->act($this->admin);
    }

    /**
     * @param  list<array{0: string, 1: int, 2: string, 3: ?string, 4?: bool}>  $rows  [title, due in days, assignee,
     *                                                                                 notes, done]
     */
    private function tasks(array $rows): void
    {
        foreach ($rows as $row) {
            [$title, $due, $assignee, $notes] = $row;
            $this->on(max(4, 5 - $due));
            $task = Task::create(['title' => $title, 'notes' => $notes, 'due_on' => $this->realNow->copy()->addDays($due)->toDateString(), 'assigned_to_user_id' => $this->users[$assignee]->getKey()]);
            if ($row[4] ?? false) {
                $this->on(max(0, -$due));
                $task->complete($this->users[$assignee]);
            }
        }
    }

    // Time, actors and identifiers.

    /** Moves the clock to $daysAgo days before now, at a working hour in the company's time zone. */
    private function on(int $daysAgo): void
    {
        if ($daysAgo <= 0) {
            $this->present();

            return;
        }
        $at = $this->realNow->copy()->setTimezone('America/Chicago')->subDays($daysAgo)->setTime(8 + $daysAgo % 9, ($daysAgo * 13) % 60)->utc();
        Carbon::setTestNow($at->min($this->realNow));
    }

    private function present(): void
    {
        Carbon::setTestNow($this->previousTestNow ?? $this->realNow);
    }

    private function act(User $user): void
    {
        auth()->guard('web')->setUser($user);
    }

    /** One of the team members who worked here on that day, taking turns. */
    private function userAt(int $daysAgo): User
    {
        $here = collect($this->userSince)->filter(fn (int $since) => $since >= $daysAgo)->keys()->values();

        return $this->users[$here[$daysAgo % max(1, $here->count())] ?? array_key_first($this->users)];
    }

    private function email(string $name): string
    {
        $clean = Str::of($name)->replace(['Dr. ', '\''], '')->lower()->explode(' ');

        return $clean->first().'.'.$clean->last().'@'.$this->domain;
    }

    /** A serial in the format the maker prints. */
    private function serial(string $make, string $type, string $product): string
    {
        $alnum = '0123456789ABCDEFGHJKLMNPQRSTUVWXYZ';

        return match ($make) {
            'Dell' => $this->code(7, '0123456789BCDFGHJKLMNPQRSTVWXYZ'),
            'Lenovo' => ['PF', 'PW', 'MP', 'R9'][mt_rand(0, 3)].$this->code(6, $alnum),
            'Apple' => $this->code(mt_rand(0, 1) ? 10 : 12, '0123456789CDFGHJKLMNPQRTVWXY'),
            'HP' => match ($type) {
                'laptop' => '5CG', 'desktop' => 'MXL', default => 'VNB',
            }.$this->digits(1).$this->code(6, $alnum),
            'Brother' => 'E'.$this->digits(5).'K'.$this->digits(1).'N'.$this->digits(6),
            'Epson' => 'X'.$this->code(3, $alnum).$this->digits(6),
            'Fortinet' => ($product === 'fg60f' ? 'FGT60FTK' : 'FGT40FTK').'22'.$this->digits(6),
            'Ubiquiti' => str_replace(':', '', $this->mac('Ubiquiti')),
            'APC' => 'AS'.$this->digits(10),
            'Synology' => '23B0'.$this->code(3, 'ABCDEFGHJKLMNPRSTUVWXYZ').$this->digits(6),
            'Yealink' => '80190'.$this->digits(11),
            'Poly' => str_replace(':', '', $this->mac('Poly')),
            'Digital Check' => 'CX3'.$this->digits(7),
            'Panini' => 'VX1'.$this->digits(7),
            'Topaz Systems' => 'TL462'.$this->digits(7),
            default => $this->code(10, $alnum),
        };
    }

    private function mac(string $make): string
    {
        $oui = ['Dell' => 'D0:8E:79', 'Lenovo' => '38:F3:AB', 'Apple' => 'F0:18:98', 'HP' => '3C:52:82', 'Ubiquiti' => '24:5A:4C', 'Fortinet' => '04:D5:90',
            'Brother' => '30:05:5C', 'Epson' => '64:EB:8C', 'Synology' => '00:11:32', 'APC' => '00:C0:B7', 'Poly' => '64:16:7F'][$make] ?? '02:00:00';

        return $oui.':'.implode(':', array_map(fn () => sprintf('%02X', mt_rand(0, 255)), range(1, 3)));
    }

    private function code(int $length, string $alphabet): string
    {
        return implode('', array_map(fn () => $alphabet[mt_rand(0, strlen($alphabet) - 1)], range(1, $length)));
    }

    private function digits(int $length): string
    {
        return $this->code($length, '0123456789');
    }
}
