<?php

namespace App\Livewire\Assets;

use App\Assets\AssetCondition;
use App\Assets\AssetStatus;
use App\Assets\Custody;
use App\Assets\DisposalMethod;
use App\Assets\DisposeAsset;
use App\Filament\Action;
use App\Models\Accessory;
use App\Models\Asset;
use App\Models\AssetCustody;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Vendor;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * The custody actions, shared by the equipment list and an asset's own page.
 * Each needs assets.assign through the policy.
 */
final class AssetActions
{
    public static function assign(): Action
    {
        return Action::make('assign')
            ->label(fn (Asset $asset) => match (true) {
                $asset->status === AssetStatus::Assigned => 'Reassign',
                $asset->is_loaner => 'Lend',
                default => 'Assign',
            })
            ->icon('heroicon-o-user-plus')
            ->visible(fn (Asset $asset) => auth()->user()->can('assign', $asset))
            ->schema([
                Select::make('employee_id')->label('Assign to')->required()->searchable()
                    ->getSearchResultsUsing(fn (string $search, Asset $asset) => Employee::current()
                        ->withoutGlobalScope(OrganizationScope::class)->where('organization_id', $asset->organization_id)
                        ->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                        ->with(['location', 'department'])->orderBy('name')->limit(20)->get()
                        ->mapWithKeys(fn (Employee $p) => [$p->public_id => $p->summary()]))
                    ->getOptionLabelUsing(fn ($value) => Employee::withoutGlobalScope(OrganizationScope::class)->where('public_id', $value)->first()?->summary())
                    ->publicIds(Employee::class),
                TagsInput::make('accessories')->label('Going with it')->placeholder('Charger, dock, mouse')
                    ->suggestions(fn (Asset $asset) => Accessory::withoutGlobalScope(OrganizationScope::class)
                        ->where('organization_id', $asset->organization_id)->active()->orderBy('name')->pluck('name')->all())
                    ->helperText('Checked off when it comes back.'),
                DatePicker::make('assigned_on')->label('Assigned on')->maxDate(fn () => AssetCustody::today())
                    ->validationMessages(['before_or_equal' => 'An assignment cannot start in the future.'])
                    ->helperText('Leave empty for now. Pick an earlier day for equipment assigned before it was recorded.'),
                DatePicker::make('due_back_on')->label('Due back')->minDate(fn () => AssetCustody::today())
                    ->helperText('Set a date to lend it: it shows as on loan and is flagged once overdue. Leave empty for a regular assignment.'),
                Textarea::make('note')->rows(2),
            ])
            ->fillForm(fn (Asset $asset) => ['due_back_on' => $asset->is_loaner ? now()->local()->addDays(3)->toDateString() : null])
            ->action(function (Asset $asset, array $data, Custody $custody) {
                $employee = Employee::withoutGlobalScope(OrganizationScope::class)->current()
                    ->where('organization_id', $asset->organization_id)->findOrFail($data['employee_id']);
                $dueBackOn = filled($data['due_back_on'] ?? null) ? Carbon::parse($data['due_back_on'])->toDateString() : null;
                $assignedOn = filled($data['assigned_on'] ?? null) ? Carbon::parse($data['assigned_on'])->toDateString() : null;
                try {
                    $custody->assign($asset, $employee, auth()->user(), $data['note'] ?? null, $data['accessories'] ?? [], $dueBackOn, $assignedOn);
                } catch (ValidationException $e) {
                    // The write's refusal of the day shows on the day's field.
                    throw ValidationException::withMessages(collect($e->errors())
                        ->mapWithKeys(fn ($messages, $key) => [$key === 'assigned_on' ? 'mountedActions.0.data.assigned_on' : $key => $messages])->all());
                }

                Notification::make()->title($dueBackOn
                    ? "Lent to {$employee->name} until ".Carbon::parse($dueBackOn)->format('M j')
                    : "Assigned to {$employee->name}")->success()->send();
            });
    }

    public static function dispose(): Action
    {
        return Action::make('dispose')
            ->label('Dispose')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->visible(fn (Asset $asset) => auth()->user()->can('dispose', $asset))
            ->modalHeading('Dispose of this equipment')
            ->modalDescription('This is final. It closes its custody, unlinks the employee and location, and it can never be made active again. Its history is kept.')
            ->fillForm(fn (Asset $asset) => ['sanitized_at' => $asset->data_sanitized_at?->local()->toDateString(), 'sanitization_method' => $asset->data_sanitization_method])
            ->schema([
                Select::make('method')->required()
                    ->options(collect(DisposalMethod::cases())->mapWithKeys(fn (DisposalMethod $m) => [$m->value => $m->label()])),
                Select::make('vendor_id')->label('Taken by')->searchable()->placeholder('Nobody recorded')
                    ->options(fn () => Vendor::active()->orderBy('name')->pluck('name', 'public_id'))->publicIds(Vendor::class)
                    ->helperText('The recycler or buyer, from Vendors.'),
                TextInput::make('reference')->maxLength(255)->placeholder('Certificate of destruction, sale receipt'),
                DatePicker::make('sanitized_at')->label('Drive wiped or destroyed on')->maxDate(now()),
                TextInput::make('sanitization_method')->label('How')->maxLength(255)->placeholder('NIST 800-88 purge, shredded'),
                Textarea::make('note')->rows(2),
                Checkbox::make('confirm')->label('I understand this cannot be undone')->accepted(),
            ])
            ->action(function (Asset $asset, array $data, DisposeAsset $dispose) {
                $dispose(
                    $asset,
                    DisposalMethod::from($data['method']),
                    auth()->user(),
                    $data['reference'] ?? null,
                    // A picked date is a day in the company's time zone, stored as UTC.
                    filled($data['sanitized_at'] ?? null) ? Carbon::parse($data['sanitized_at'], app(Tenancy::class)->tenant()->timezone ?: 'UTC')->startOfDay()->utc() : null,
                    $data['sanitization_method'] ?? null,
                    $data['note'] ?? null,
                    $data['vendor_id'] ?? null,
                );

                Notification::make()->title('Disposed')->success()->send();
            });
    }

    public static function checkIn(): Action
    {
        return Action::make('checkIn')
            ->label('Check in')
            ->icon('heroicon-o-arrow-uturn-left')
            ->visible(fn (Asset $asset) => $asset->status === AssetStatus::Assigned && auth()->user()->can('assign', $asset))
            ->schema([
                CheckboxList::make('returned')->label('Came back with it')
                    ->options(fn (Asset $asset) => collect($asset->currentCustody?->accessories ?? [])->mapWithKeys(fn ($a) => [$a => $a])->all())
                    ->visible(fn (Asset $asset) => filled($asset->currentCustody?->accessories))
                    ->helperText('Untick anything that did not come back. It is recorded as missing.')
                    ->columns(3),
                Select::make('condition')
                    ->options(collect(AssetCondition::cases())->mapWithKeys(fn (AssetCondition $c) => [$c->value => $c->label()])),
                Select::make('location_id')->label('Location')->searchable()->placeholder('Where it is going back to')
                    ->options(fn (Asset $asset) => Location::withoutGlobalScope(OrganizationScope::class)
                        ->where('organization_id', $asset->organization_id)->active()->orderBy('name')->pluck('name', 'public_id'))
                    ->publicIds(Location::class),
                Textarea::make('note')->rows(2),
            ])
            ->fillForm(fn (Asset $asset) => [
                'condition' => $asset->condition?->value,
                'location_id' => $asset->location_id,
                'returned' => $asset->currentCustody?->accessories ?? [],
            ])
            ->action(function (Asset $asset, array $data, Custody $custody) {
                $custody->checkIn(
                    $asset,
                    auth()->user(),
                    $data['note'] ?? null,
                    filled($data['condition'] ?? null) ? AssetCondition::from($data['condition']) : null,
                    filled($data['location_id'] ?? null) ? Location::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $asset->organization_id)->find($data['location_id']) : null,
                    filled($asset->currentCustody?->accessories) ? ($data['returned'] ?? []) : null,
                );

                $missing = AssetCustody::where('asset_id', $asset->id)->whereNotNull('ended_at')->latest('id')->first()?->accessories_missing ?? [];
                Notification::make()->title('Checked in')
                    ->body($missing ? 'Missing: '.implode(', ', $missing) : null)
                    ->{$missing ? 'warning' : 'success'}()->send();
            });
    }
}
