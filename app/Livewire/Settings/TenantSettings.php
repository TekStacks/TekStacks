<?php

namespace App\Livewire\Settings;

use App\Assets\Lifecycle;
use App\Branding\CompanyLogo;
use App\Features\Feature;
use App\Filament\Action;
use App\Http\Controllers\Assets\QrCodeController;
use App\Mail\MailSwitch;
use App\Models\AssetType;
use App\Models\ChecklistTemplate;
use App\Models\Organization;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Renewals\ReminderList;
use App\Settings\CompanySettings;
use App\Tenancy\ClientsMode;
use App\Tenancy\Tenancy;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View as ViewComponent;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Company settings. Needs settings.manage.
 */
#[Layout('layouts::tenant')]
#[Title('Settings')]
class TenantSettings extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        // Links from before the tabs had plain keys carried Filament's own (lifecycle::data::tab): open the same tab.
        if (preg_match('/^([a-z0-9-]+)::data::tab$/', (string) request()->query('tab'), $old) === 1) {
            $this->redirectRoute('settings', ['tab' => $old[1]]);

            return;
        }
        $tenant = app(Tenancy::class)->tenant();

        $this->form->fill([
            ...$tenant->only(['name', 'short_name', 'manages_clients']),
            'timezone' => $tenant->timezone ?: 'UTC',
            // Settings store years by type key; the form names each type by its public id.
            'lifecycle_years' => AssetType::pluck('public_id', 'id')->mapWithKeys(fn ($publicId, $id) => [$publicId => $tenant->settings['lifecycle_years'][$id] ?? null])->all(),
            'lifecycle_warning_months' => $tenant->settings['lifecycle_warning_months'] ?? Lifecycle::DEFAULT_WARNING_MONTHS,
            'changes_need_approval' => (bool) ($tenant->settings['changes_need_approval'] ?? false),
            'loan_reminders' => (bool) ($tenant->settings['loan_reminders'] ?? false),
            'service_reminders' => (bool) ($tenant->settings['service_reminders'] ?? false),
            ...collect(['onboard', 'offboard'])->flatMap(fn ($t) => [
                "{$t}_auto" => (bool) ($tenant->settings["{$t}_auto"] ?? false),
                "{$t}_template_id" => $tenant->settings["{$t}_template_id"] ?? null,
                "{$t}_assignee_id" => $tenant->settings["{$t}_assignee_id"] ?? null,
            ])->all(),
            'service_reminder_days' => implode(', ', $tenant->settings['service_reminder_days'] ?? Service::DEFAULT_REMINDER_DAYS),
            // Only people still active in the company, so one who left does not block the save.
            'reminder_users' => ReminderList::of($tenant)->users()->pluck('public_id')->all(),
            'reminder_emails' => array_values($tenant->settings['reminder_emails'] ?? []),
            ...collect(QrCodeController::settings($tenant))->mapWithKeys(fn ($value, $key) => ['qr_'.$key => $value])->all(),
            // Only people still active, so one who left does not block the save.
            'qr_recipients' => User::whereNull('deactivated_at')->whereIn('public_id', QrCodeController::settings($tenant)['recipients'])->pluck('public_id')->all(),
            'asset_fields' => collect(Tenant::CONFIGURABLE_ASSET_FIELDS)->mapWithKeys(fn ($label, $field) => [$field => $tenant->assetFieldMode($field)])->all(),
            // A choice since hidden shows as none, as the form no longer uses it.
            'default_asset_field' => $tenant->defaultAssetField() === ($tenant->settings['default_asset_field'] ?? null) ? $tenant->defaultAssetField() : null,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Tabs::make('settings')->vertical()->persistTabInQueryString()->tabs([
                Tab::make('General')->key('general', isInheritable: false)->schema([
                    Select::make('timezone')->label('Time zone')->required()->searchable()
                        ->options(array_combine(timezone_identifiers_list(), timezone_identifiers_list()))
                        ->helperText('Every time is shown in this zone, for everyone in the company.'),
                ]),
                // The company's name, short name and logos.
                Tab::make('Branding')->key('branding', isInheritable: false)->schema([
                    Grid::make(['default' => 1, 'md' => 2])->schema([
                        TextInput::make('name')->label('Company name')->required()->maxLength(255),
                        TextInput::make('short_name')->label('Short name')->maxLength(20)->placeholder('FSCU')
                            ->helperText('Where the full name does not fit: browser tabs, the phone header and labels. Blank uses the full name.'),
                    ]),
                    Text::make('Logos show in the menu, on your sign in page, on labels and on the page your labels open. Labels always print the light versions.'),
                    // Each saves the moment its upload finishes and Remove takes effect at once; the rest of Settings
                    // still saves with Save.
                    Grid::make(['default' => 1, 'md' => 2])->schema(collect(CompanyLogo::SLOTS)->map(fn (string $label, string $slot) => Section::make($label)
                        ->description(str_starts_with($slot, 'wide')
                            ? 'Transparent PNG or WebP, about 4:1, at least 400 px wide.'
                            : 'Transparent, square, at least 256 px; your mark without the name.')
                        ->compact()->extraAttributes(['data-logo-card' => $slot, 'class' => 'h-full'])
                        ->schema([
                            Html::make(fn () => $this->logoPreview($slot)),
                            FileUpload::make(self::logoField($slot))->hiddenLabel()
                                ->placeholder(fn () => CompanyLogo::path(app(Tenancy::class)->tenant(), $slot) ? 'Drop a new one here to replace it, or click' : 'Drop it here, or click to upload')
                                ->storeFiles(false)->image()->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])->maxSize(2048)->live()
                                ->disabled(fn () => $slot !== 'wide_light' && CompanyLogo::path(app(Tenancy::class)->tenant(), 'wide_light') === null)
                                ->helperText(fn () => $slot !== 'wide_light' && CompanyLogo::path(app(Tenancy::class)->tenant(), 'wide_light') === null ? 'Add the wide on light logo first.' : null)
                                ->extraAttributes(['data-autosaves' => true])
                                ->afterStateUpdated(fn ($state) => $this->saveLogo($state, $slot)),
                            Actions::make([$this->{self::removeLogoName($slot).'Action'}()]),
                            // An empty slot keeps Remove's row, so the four cards line up.
                            Html::make(new HtmlString('<div class="h-9" aria-hidden="true"></div>'))->visible(fn () => CompanyLogo::path(app(Tenancy::class)->tenant(), $slot) === null),
                        ]))->values()->all()),
                ]),
                Tab::make('Equipment fields')->key('equipment-fields', isInheritable: false)->columns(2)->schema([
                    Text::make('Hidden fields leave the form, the equipment page and the list. Type is always required; custom fields set their own.')->columnSpanFull(),
                    Select::make('default_asset_field')->label('Default field')->placeholder('Automatic')
                        ->options(fn (Get $get) => collect(Tenant::CONFIGURABLE_ASSET_FIELDS)->filter(fn (string $label, string $field) => $get("asset_fields.{$field}") !== 'hidden')->all())
                        ->helperText('Where the cursor starts when adding equipment, and after Save and add another. Automatic means Serial number, or the first field that shows.'),
                    ...collect(Tenant::CONFIGURABLE_ASSET_FIELDS)->map(fn (string $label, string $field) => ToggleButtons::make("asset_fields.{$field}")
                        ->label($label)->inline()->grouped()->required()->live()
                        // A field being hidden can no longer be the default.
                        ->afterStateUpdated(fn (Get $get, Set $set, ?string $state) => $state === 'hidden' && $get('default_asset_field') === $field ? $set('default_asset_field', null) : null)
                        ->options(in_array($field, Tenant::NEVER_REQUIRED, true)
                            ? ['hidden' => 'Hidden', 'optional' => 'Shown']
                            : ['hidden' => 'Hidden', 'optional' => 'Optional', 'required' => 'Required']))
                        ->values()->all(),
                ]),
                Tab::make('Lifecycle')->key('lifecycle', isInheritable: false)->columns(4)->schema([
                    Text::make('How long each type of equipment lasts. End of life is the purchase date plus this. Leave a type blank to not track it.')->columnSpanFull(),
                    TextInput::make('lifecycle_warning_months')->label('Warn this many months ahead')->numeric()->integer()->minValue(0)->maxValue(60)->required()->columnSpan(2),
                    ...AssetType::orderBy('sort')->orderBy('name')->get()->map(fn (AssetType $type) => TextInput::make("lifecycle_years.{$type->public_id}")
                        ->label($type->name)->numeric()->integer()->minValue(1)->maxValue(30)->suffix('years'))
                        ->all(),
                ]),
                Tab::make('Loaners')->key('loaners', isInheritable: false)->schema([
                    Toggle::make('loan_reminders')->label('Send loan reminders')
                        // With mail off only the lender hears, in their Inbox.
                        ->helperText(fn () => MailSwitch::off()
                            ? 'Remind whoever lent it, in their Inbox, the day before a loaner is due back, the day after it was due, and every week while it stays out.'
                            : 'Email the borrower and whoever lent it the day before a loaner is due back, the day after it was due, and every week while it stays out. Borrowers without an email address are skipped.'),
                ]),
                Tab::make('Found equipment')->key('found-equipment', isInheritable: false)->schema([
                    Text::make('A QR label opens a page for anyone who scans it. Staff who are signed in go straight to the equipment.'),
                    Toggle::make('qr_found_reports')->label('Let anyone who scans a QR label report it found')->live()
                        ->helperText('They leave their name and an email or phone. The report goes through TekStacks, so they never see your addresses.'),
                    Select::make('qr_recipients')->label('Who hears about it')->multiple()->searchable()
                        ->options(fn () => User::whereNull('deactivated_at')->orderBy('name')->pluck('name', 'public_id'))
                        ->placeholder('Every Admin'),
                    Toggle::make('qr_public_view')->label('Show details on the page')->live()
                        ->helperText(fn () => 'Off: the page names no company and shows nothing about the equipment. On: your company '.(app(Tenancy::class)->tenant()->managesClients() ? 'or client ' : '').'name, logo and the fields below.'),
                    Grid::make(1)->visible(fn (Get $get) => (bool) $get('qr_public_view'))->schema([
                        CheckboxList::make('qr_fields')->label('Fields')->options(QrCodeController::FIELDS)->columns(4)->live()
                            ->helperText('Serial number is off by default: with the model, it lets someone claim warranty service or register the equipment to themselves.'),
                        Textarea::make('qr_message')->label('Message')->rows(2)->maxLength(300)->required()->live(onBlur: true)
                            ->helperText(fn () => '{company} becomes your company '.(app(Tenancy::class)->tenant()->managesClients() ? 'or client ' : '').'name, {device} the type of equipment.'),
                        TextInput::make('qr_contact')->label('Contact shown')->maxLength(120)->live(onBlur: true)
                            ->helperText('A shared address or phone, such as helpdesk@ or the front desk. Leave blank to show none.'),
                    ]),
                    Toggle::make('qr_reward')->label('Mention a reward for returning it')->live()
                        ->helperText('Shown whether or not details are on. Turning it on tells finders you will pay a reward for its return; the amount is yours to decide and is not shown. Have your legal team review the wording first: it is your company\'s statement.'),
                    TextInput::make('qr_reward_text')->label('Reward wording')->maxLength(200)->required()->live(onBlur: true)
                        ->helperText('{device} becomes the type of equipment: laptop, phone, network device.')
                        ->visible(fn (Get $get) => (bool) $get('qr_reward')),
                    // The guest page itself for a made up laptop, following the choices above before they are saved.
                    ViewComponent::make('qr.preview')->viewData(fn () => ['src' => $this->qrPreviewUrl()]),
                ]),
                Tab::make('Change management')->key('change-management', isInheritable: false)->visible(fn () => app(Tenancy::class)->tenant()->hasFeature(Feature::ChangeLog))->schema([
                    Toggle::make('changes_need_approval')->label('Changes need approval')
                        ->helperText('A planned change has to be approved by someone who can approve changes (Admins and Managers by default) before it can be marked done. The approver and time are kept with it.'),
                ]),
                // Every plan: warranties and end of life remind too (RemindEquipment).
                Tab::make('Renewal reminders')->key('renewal-reminders', isInheritable: false)->schema([
                    Toggle::make('service_reminders')->label('Send renewal reminders')->live()
                        ->helperText(fn () => self::remindsRecords()
                            ? self::remindersIn().' before dates come up. Licenses and services remind the people on each one\'s reminder list, which anyone who can see it joins from its page, and everyone under Who is reminded. Warranties and end of life remind anyone who chose Remind me on the Renewals page.'
                            : self::remindersIn().' before warranties end and equipment reaches end of life, to anyone who chose Remind me on the Renewals page.'),
                    TextInput::make('service_reminder_days')->label('Days before')->visible(fn (Get $get) => (bool) $get('service_reminders'))
                        ->regex('/^\s*\d{1,3}(\s*,\s*\d{1,3})*\s*$/')->validationMessages(['regex' => 'Enter numbers of days separated by commas, such as 30, 7, 1.'])
                        ->helperText('One reminder on each of these days before the date, such as 30, 7, 1.'),
                    Grid::make(1)->visible(fn (Get $get) => (bool) $get('service_reminders') && self::remindsRecords())->schema([
                        Select::make('reminder_users')->label('Who is reminded')->multiple()->searchable()
                            ->options(fn () => User::whereNull('deactivated_at')->orderBy('name')->pluck('name', 'public_id'))
                            ->placeholder('Only the people on each record')
                            ->helperText('Reminded of every service and license, on top of the people on each one\'s own list. Once this list reminds anyone, adding a record no longer puts the person adding it on its list.'),
                        TagsInput::make('reminder_emails')->label('Also email these addresses')->placeholder('it@example.com')
                            ->nestedRecursiveRules(['email', 'max:255'])
                            ->validationMessages(['*.email' => 'Enter a full email address, such as it@example.com.'])
                            ->helperText(fn () => MailSwitch::off()
                                ? 'A shared mailbox, such as your IT team\'s. Mail is off, so these addresses get nothing until it is turned on.'
                                : 'A shared mailbox, such as your IT team\'s. Press Enter after each one.'),
                        Text::make(fn () => self::clientListsLine())->visible(fn () => app(Tenancy::class)->tenant()->managesClients()),
                        Actions::make([$this->clientReminderListAction()])->visible(fn () => app(Tenancy::class)->tenant()->managesClients()),
                    ]),
                ]),
                Tab::make('Checklists')->key('checklists', isInheritable: false)->visible(fn () => app(Tenancy::class)->tenant()->hasFeature(Feature::Checklists))->schema([
                    ...self::autoStart('onboard', 'Start onboarding for new employees',
                        'When a connected source adds someone, an onboarding checklist is started for them. Also turns on Start onboarding when adding an employee by hand. Importing a spreadsheet never starts one.'),
                    ...self::autoStart('offboard', 'Start offboarding when an employee leaves',
                        'When an employee is marked as left, by hand or by a connected source that sees their account disabled, an offboarding checklist is started for them with a step for each piece of equipment they have.'),
                ]),
                Tab::make('Clients')->key('clients', isInheritable: false)->visible(fn () => app(ClientsMode::class)->offered(app(Tenancy::class)->tenant()))->schema([
                    Toggle::make('manages_clients')
                        ->label('We manage equipment for clients')
                        ->helperText('For MSPs, IT consultants and repair shops. Adds a Clients page and a switcher to work in one client at a time. Leave off if you only track your own equipment.'),
                ]),
            ]),
        ]);
    }

    /** @return list<\Filament\Schemas\Components\Component> */
    private static function autoStart(string $trigger, string $label, string $help): array
    {
        $on = fn (Get $get) => (bool) $get("{$trigger}_auto");

        return [
            Toggle::make("{$trigger}_auto")->label($label)->live()->helperText($help),
            Grid::make(2)->visible($on)->schema([
                Select::make("{$trigger}_template_id")->label('Checklist')
                    ->options(fn () => ChecklistTemplate::active()->where('applies_to', 'employee')->orderBy('sort')->pluck('name', 'public_id'))
                    ->publicIds(ChecklistTemplate::class)
                    ->placeholder($trigger === 'offboard' ? 'First that collects equipment' : 'First employee checklist'),
                Select::make("{$trigger}_assignee_id")->label('For')
                    ->options(fn () => User::whereNull('deactivated_at')->orderBy('name')->get()->filter->can('checklists.manage')->pluck('name', 'public_id'))
                    ->publicIds(User::class)->placeholder('Anyone'),
            ]),
        ];
    }

    /** The form field for a logo slot; the wide light one keeps the name the single logo had. */
    private static function logoField(string $slot): string
    {
        return $slot === 'wide_light' ? 'logo_upload' : 'logo_upload_'.$slot;
    }

    /**
     * Which clients have a list of their own, which replaces this one for their records, and which have one that
     * reaches nobody, so they use this one.
     */
    private static function clientListsLine(): string
    {
        [$replacing, $unreached] = app(Tenancy::class)->tenant()->clients()->filter(fn (Organization $client) => $client->reminder_list !== null)
            ->partition(fn (Organization $client) => ! ReminderList::client($client)->reachesNobody());
        $names = fn ($clients) => $clients->pluck('name')->join(', ', ' and ');

        $line = match ($replacing->count()) {
            0 => 'Every client uses this list. A client can have its own instead, for its account team.',
            1 => $names($replacing).' has its own list, which replaces this one for its records.',
            default => $names($replacing).' have their own lists, which replace this one for their records.',
        };

        return $unreached->isEmpty() ? $line : $line.' '.$unreached->map(fn (Organization $client) => $client->name."'s")->join(', ', ' and ')
            .($unreached->count() === 1 ? ' own list reaches nobody, so it uses this one.' : ' own lists reach nobody, so they use this one.');
    }

    /** Sets one client's own Who is reminded list. Clearing it puts the client back on the company's. */
    public function clientReminderListAction(): Action
    {
        $people = fn () => User::whereNull('deactivated_at')->orderBy('name')->pluck('name', 'public_id');

        return Action::make('clientReminderList')->label('Set a client\'s list')->color('gray')
            ->visible(fn () => app(Tenancy::class)->tenant()->managesClients())
            ->modalHeading('Who is reminded for a client')
            ->modalDescription('Replaces the company\'s list for this client\'s services and licenses. Leave both empty to use the company\'s list again.')
            ->schema([
                Select::make('client')->label('Client')->required()->searchable()->live()
                    ->options(fn () => app(Tenancy::class)->tenant()->clients()->pluck('name', 'public_id'))
                    ->afterStateUpdated(function (?string $state, Set $set) {
                        $client = $state ? app(Tenancy::class)->tenant()->clients()->firstWhere('public_id', $state) : null;
                        $set('users', $client ? ReminderList::client($client)->users()->pluck('public_id')->all() : []);
                        $set('emails', $client ? ReminderList::client($client)->emails() : []);
                    }),
                Select::make('users')->label('Who is reminded')->multiple()->searchable()->options($people)
                    ->placeholder('Nobody by name'),
                TagsInput::make('emails')->label('Also email these addresses')->placeholder('it@example.com')
                    ->nestedRecursiveRules(['email', 'max:255'])
                    ->validationMessages(['*.email' => 'Enter a full email address, such as it@example.com.'])
                    ->helperText(fn () => MailSwitch::off()
                        ? 'A shared mailbox, such as the client\'s front office. Mail is off, so these addresses get nothing until it is turned on.'
                        : 'A shared mailbox, such as the client\'s front office. Press Enter after each one.'),
            ])
            ->modalSubmitActionLabel('Save list')
            ->action(function (array $data) {
                try {
                    $client = app(CompanySettings::class)->saveClientReminderList(auth()->user(), $data);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => ["mountedActions.0.data.{$k}" => $m])->all());
                }
                Notification::make()->title($client->reminder_list === null ? "{$client->name} uses the company's list" : "{$client->name}'s list saved")->success()->send();
            });
    }

    /** Whether the plan has services or licenses, the records the reminder list covers. */
    private static function remindsRecords(): bool
    {
        $tenant = app(Tenancy::class)->tenant();

        return $tenant->hasFeature(Feature::Services) || $tenant->hasFeature(Feature::Licenses);
    }

    /** Where renewal reminders reach people: their Inbox while mail is off. */
    private static function remindersIn(): string
    {
        return MailSwitch::off() ? 'Reminders in each person\'s Inbox' : 'Email reminders';
    }

    /**
     * A slot's logo on the background it is for (white, or the sidebar's dark gray): a wide one at the menu's logo row
     * size, a square one larger than its 40 px in the collapsed menu so the mark can be judged. A slot standing in with
     * its fallback shows it at full strength in a dashed box with a badge naming the slot it uses.
     */
    private function logoPreview(string $slot): HtmlString
    {
        $tenant = app(Tenancy::class)->tenant();
        $shown = CompanyLogo::resolve($tenant, $slot);
        $dark = str_ends_with($slot, '_dark');
        $standIn = $shown !== null && $shown !== $slot;
        $box = ($dark ? 'bg-gray-800 ' : 'bg-white ').($standIn ? 'border-2 border-dashed '.($dark ? 'border-gray-600' : 'border-gray-300') : 'ring-1 '.($dark ? 'ring-gray-700' : 'ring-gray-200'));
        $square = str_starts_with($slot, 'square');
        $image = $shown === null
            ? '<span class="text-sm '.($dark ? 'text-gray-400' : 'text-gray-500').'">No logo yet</span>'
            : '<img src="'.e((string) CompanyLogo::url($tenant, $slot)).'" alt="'.e(CompanyLogo::SLOTS[$slot]).'" class="'.($square ? 'h-20 w-20' : 'h-14 w-52 object-left').' object-contain">';
        $badge = $standIn ? '<span class="absolute left-2 top-2 rounded-md px-1.5 py-0.5 text-xs font-medium '.($dark ? 'bg-gray-700 text-gray-200' : 'bg-gray-100 text-gray-600').'">Using '.e(CompanyLogo::SLOTS[$shown]).'</span>' : '';
        $note = $square ? '<span class="absolute bottom-2 right-2 text-xs '.($dark ? 'text-gray-400' : 'text-gray-500').'">Shown at 40 px in the collapsed menu</span>' : '';

        return new HtmlString('<div class="relative flex h-32 w-full items-center justify-center rounded-lg px-4 '.$box.'" data-logo-preview="'.e($slot).'">'.$badge.$image.$note.'</div>');
    }

    /** The remove action for a slot: removeLogo for the wide light one, removeLogoWideDark and so on. */
    private static function removeLogoName(string $slot): string
    {
        return $slot === 'wide_light' ? 'removeLogo' : 'removeLogo'.str($slot)->studly();
    }

    public function removeLogoAction(): Action
    {
        return $this->removeLogo('wide_light');
    }

    public function removeLogoWideDarkAction(): Action
    {
        return $this->removeLogo('wide_dark');
    }

    public function removeLogoSquareLightAction(): Action
    {
        return $this->removeLogo('square_light');
    }

    public function removeLogoSquareDarkAction(): Action
    {
        return $this->removeLogo('square_dark');
    }

    /** Removes one logo at once, like an upload saves at once. */
    private function removeLogo(string $slot): Action
    {
        return Action::make(self::removeLogoName($slot))->label('Remove')->color('danger')->outlined()->size('sm')->requiresConfirmation()
            ->modalHeading('Remove the '.mb_strtolower(CompanyLogo::SLOTS[$slot]).' logo?')->modalSubmitActionLabel('Remove')
            ->visible(fn () => CompanyLogo::path(app(Tenancy::class)->tenant(), $slot) !== null)
            ->action(function () use ($slot) {
                try {
                    CompanyLogo::remove(auth()->user(), app(Tenancy::class)->tenant(), $slot);
                } catch (InvalidArgumentException $e) {
                    Notification::make()->title($e->getMessage())->warning()->send();

                    return;
                }
                $this->dispatch('logo-changed', logos: CompanyLogo::urls(app(Tenancy::class)->tenant()));
                Notification::make()->title('Logo removed')->success()->send();
            });
    }

    /** Stores an uploaded logo at once and clears the field. */
    private function saveLogo(mixed $upload, string $slot = 'wide_light'): void
    {
        $file = is_array($upload) ? collect($upload)->first() : $upload;
        if (! $file instanceof UploadedFile) {
            return;
        }
        try {
            CompanyLogo::store(auth()->user(), app(Tenancy::class)->tenant(), $file, $slot);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['data.'.self::logoField($slot) => $e->getMessage()]);
        }
        $this->data[self::logoField($slot)] = null;
        $this->dispatch('logo-changed', logos: CompanyLogo::urls(app(Tenancy::class)->tenant()));   // the sidebar swaps them in place
        Notification::make()->title('Logo saved')->success()->send();
    }

    /** The preview's address, carrying the tab's choices as they stand, saved or not. */
    private function qrPreviewUrl(): string
    {
        $data = $this->data ?? [];

        return route('settings.found-preview', array_filter([
            'reports' => (int) (bool) ($data['qr_found_reports'] ?? true),
            'public' => (int) (bool) ($data['qr_public_view'] ?? false),
            'fields' => array_values($data['qr_fields'] ?? QrCodeController::DEFAULT_FIELDS) ?: ['none'],
            'message' => $data['qr_message'] ?? null,
            'contact' => $data['qr_contact'] ?? null,
            'reward' => (int) (bool) ($data['qr_reward'] ?? false),
            'reward_text' => ($data['qr_reward'] ?? false) ? ($data['qr_reward_text'] ?? null) : null,
        ], fn ($v) => $v !== null && $v !== ''));
    }

    /** Set once an Admin confirms the reward statement in the modal, for the save that follows. */
    private bool $rewardConfirmed = false;

    /**
     * A reward statement is the company's own: turning it on or changing its wording asks an
     * Admin to confirm their team reviewed it, and the confirmation is kept in the activity log.
     */
    public function confirmRewardAction(): Action
    {
        return Action::make('confirmReward')
            ->modalHeading('Publish this reward statement?')
            ->modalDescription(fn () => new HtmlString('Anyone who scans your labels will see:<br><strong>'.e(str_replace('{device}', 'laptop', (string) ($this->data['qr_reward_text'] ?? ''))).'</strong><br><br>'
                .'The statement and any reward are your company\'s. TekStacks shows the wording you choose and does not review it or give legal advice. Have your legal team review it before you turn it on.'))
            ->schema([Checkbox::make('reviewed')->label('Our team has reviewed this statement, and we are responsible for any reward it offers.')->accepted()])
            ->modalSubmitActionLabel('Publish and save')
            ->action(function () {
                $this->rewardConfirmed = true;
                $this->save(app(CompanySettings::class));
            });
    }

    public function save(CompanySettings $settings): void
    {
        $data = $this->form->getState();
        $tenant = app(Tenancy::class)->tenant();

        if (CompanySettings::rewardChanged($tenant, $data) && ! $this->rewardConfirmed) {
            $this->mountAction('confirmReward');

            return;
        }

        foreach (array_keys(CompanyLogo::SLOTS) as $slot) {
            if (($upload = $data[self::logoField($slot)] ?? null) instanceof UploadedFile) {
                try {
                    CompanyLogo::store(auth()->user(), $tenant, $upload, $slot);
                } catch (InvalidArgumentException $e) {
                    throw ValidationException::withMessages(['data.'.self::logoField($slot) => $e->getMessage()]);
                }
            }
        }

        try {
            $turningClientsOn = $settings->save(auth()->user(), $data, $this->rewardConfirmed);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => ["data.{$k}" => $m])->all());
        }

        $this->dispatch('settings-saved');
        $this->dispatch('navigation-changed');

        if ($turningClientsOn) {
            Notification::make()->title('Clients are on')
                ->body('Add clients on the Clients page under For MSPs. Then choose one under Working in at the top left: equipment, employees, lists, documentation and files follow it.')
                ->success()->persistent()->send();

            return;
        }

        Notification::make()->title('Saved')->success()->send();
    }

    public function render(): View
    {
        return view('livewire.settings.tenant');
    }
}
