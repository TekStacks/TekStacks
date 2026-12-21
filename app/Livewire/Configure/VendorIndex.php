<?php

namespace App\Livewire\Configure;

use App\Catalog\CustomValues;
use App\Catalog\Vendors;
use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Models\Vendor;
use App\Models\VendorContact;
use App\Support\RowActions;
use App\Tenancy\OrganizationScope;
use Closure;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Vendors and how to reach them: their contacts by type. Shared by every client of
 * the tenant. Needs catalog.manage.
 */
#[Layout('layouts::tenant')]
#[Title('Vendors')]
class VendorIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    /** @return list<\Filament\Schemas\Components\Component> */
    public static function fields(?Vendor $vendor = null): array
    {
        return [
            TextInput::make('name')->required()->maxLength(120)
                ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) use ($vendor) {
                    if (Vendor::where('name', trim((string) $value))->whereKeyNot($vendor?->getKey() ?? 0)->exists()) {
                        $fail('There is already a vendor with that name.');
                    }
                }),
            TextInput::make('provides')->label('What they provide')->maxLength(255)->placeholder('Equipment recycling with certificates of destruction'),
            TextInput::make('account_number')->label('Our account number')->maxLength(100),
            TextInput::make('website')->url()->maxLength(255),
            Textarea::make('address')->rows(3),
            Repeater::make('contacts')->label('Contacts')->addActionLabel('Add contact')->defaultItems(0)->collapsible()->reorderable()
                ->itemLabel(fn (array $state) => trim(implode(' · ', array_filter([
                    ($state['type'] ?? null) === 'other' ? ($state['label'] ?? 'Other') : (VendorContact::TYPES[$state['type'] ?? ''] ?? null),
                    $state['name'] ?? null,
                ]))) ?: 'New contact')
                ->schema([
                    Hidden::make('id'),
                    Grid::make(3)->schema([
                        Select::make('type')->options(VendorContact::TYPES)->required()->default('support')->selectablePlaceholder(false)->live(),
                        TextInput::make('label')->label('What they are')->maxLength(60)->placeholder('Escalations')
                            ->required(fn (Get $get) => $get('type') === 'other')->visible(fn (Get $get) => $get('type') === 'other'),
                        TextInput::make('name')->maxLength(255)->placeholder('Optional'),
                    ]),
                    Grid::make(2)->schema([
                        Repeater::make('phones')->label('Phone numbers')->addActionLabel('Add number')->defaultItems(0)->columns(5)
                            ->schema([
                                TextInput::make('label')->datalist(VendorContact::LABELS)->placeholder('Main')->maxLength(30)->columnSpan(2),
                                TextInput::make('number')->tel()->required()->maxLength(50)->columnSpan(3),
                            ])->maxItems(Vendors::MAX_ENTRIES),
                        Repeater::make('emails')->label('Email addresses')->addActionLabel('Add email')->defaultItems(0)->columns(5)
                            ->schema([
                                TextInput::make('label')->datalist(VendorContact::LABELS)->placeholder('Main')->maxLength(30)->columnSpan(2),
                                TextInput::make('address')->email()->required()->maxLength(255)->columnSpan(3),
                            ])->maxItems(Vendors::MAX_ENTRIES),
                    ]),
                    Textarea::make('notes')->rows(2),
                ])->maxItems(Vendors::MAX_CONTACTS),
            Textarea::make('notes')->rows(2),
            CustomValues::section('vendor'),
        ];
    }

    /** What the form fills on an edit: only the fields it edits, contacts by their public id. @return array<string, mixed> */
    public static function formData(Vendor $vendor): array
    {
        return [
            ...$vendor->only(['name', 'provides', 'account_number', 'website', 'address', 'notes']),
            'custom' => $vendor->custom ?? [],
            'contacts' => $vendor->contacts()->get()->map(fn (VendorContact $c) => [
                'id' => $c->public_id, 'type' => $c->type, 'label' => $c->label, 'name' => $c->name, 'notes' => $c->notes,
                'phones' => array_values($c->phones ?? []), 'emails' => array_values($c->emails ?? []),
            ])->all(),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Vendor::query()->with('contacts')->withCount(['assets' => fn ($q) => $q->withoutGlobalScope(OrganizationScope::class)]))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable(['name', 'provides', 'account_number'])->sortable()->description(fn (Vendor $v) => $v->provides ?? ($v->account_number ? "Account {$v->account_number}" : null)),
                TextColumn::make('contact')->label('Contact')
                    ->state(fn (Vendor $v) => ($c = $v->contacts->firstWhere('type', '!=', 'support')) ? trim($c->typeLabel().($c->name ? ': '.$c->name : '')) : null)
                    ->description(fn (Vendor $v) => ($c = $v->contacts->firstWhere('type', '!=', 'support')) ? ($c->mainPhone() ?? $c->mainEmail()) : null),
                TextColumn::make('support')->label('Support')
                    ->state(fn (Vendor $v) => $v->supportPhone())
                    ->description(fn (Vendor $v) => $v->contacts->where('type', 'support')->map(fn (VendorContact $c) => $c->mainEmail())->filter()->first()),
                TextColumn::make('assets_count')->label('Equipment')->sortable(),
            ])
            ->recordUrl(fn (Vendor $vendor) => route('vendors.show', $vendor))
            ->headerActions([
                Action::make('create')->label('Add vendor')->schema(self::fields())->modalWidth('4xl')
                    ->action(function (array $data) {
                        app(Vendors::class)->save(auth()->user(), null, $data);
                        Notification::make()->title(trim($data['name']).' added')->success()->send();
                    }),
            ])
            ->recordActions(RowActions::icons([
                Action::make('edit')->icon('heroicon-o-pencil-square')->modalWidth('4xl')
                    ->schema(fn (Vendor $vendor) => self::fields($vendor))
                    ->fillForm(fn (Vendor $vendor) => self::formData($vendor))
                    ->action(fn (Vendor $vendor, array $data) => app(Vendors::class)->save(auth()->user(), $vendor, $data)),
                Action::make('archive')->icon('heroicon-o-archive-box')->color('gray')
                    ->requiresConfirmation()->modalDescription('It stops being offered. Equipment already linked keeps it.')
                    ->visible(fn (Vendor $vendor) => $vendor->archived_at === null)
                    ->action(fn (Vendor $vendor) => app(Vendors::class)->archive(auth()->user(), $vendor)),
                Action::make('restore')->icon('heroicon-o-arrow-path')
                    ->visible(fn (Vendor $vendor) => $vendor->archived_at !== null)
                    ->action(fn (Vendor $vendor) => app(Vendors::class)->archive(auth()->user(), $vendor, false)),
            ]))
            ->emptyStateHeading('No vendors yet');
    }

    public function render(): View
    {
        return view('livewire.configure.vendors');
    }
}
