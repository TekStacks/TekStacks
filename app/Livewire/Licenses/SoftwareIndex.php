<?php

namespace App\Livewire\Licenses;

use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Licenses\LicenseForm;
use App\Licenses\Licenses;
use App\Models\Software;
use App\Tenancy\Tenancy;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The current client's software, with seats used and owned and the soonest renewal. */
#[Layout('layouts::tenant')]
#[Title('Software')]
class SoftwareIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    public function table(Table $table): Table
    {
        $active = fn ($q) => $q->where('status', 'active');

        return $table
            ->query(Software::query()
                ->withSum(['licenses as seats_owned' => $active], 'seats')
                ->withCount(['licenses as unlimited_licenses' => fn ($q) => $q->where('status', 'active')->whereNull('seats')])
                ->withCount(['seats as seats_used' => fn ($q) => $q->where('licenses.status', 'active')])
                ->withMin(['licenses as next_renewal' => fn ($q) => $q->where('status', 'active')->where('term', '!=', 'perpetual')], 'expires_on'))
            ->defaultSort('name')
            ->recordUrl(fn (Software $software) => route('software.show', $software))
            ->columns([
                TextColumn::make('name')->searchable(['name', 'publisher'])->sortable()->weight('medium')
                    ->description(fn (Software $software) => $software->publisher),
                TextColumn::make('category')->formatStateUsing(fn (Software $software) => $software->categoryLabel()),
                TextColumn::make('seats')->label('Seats used')
                    ->state(fn (Software $software) => $software->seats_used.' of '.($software->unlimited_licenses > 0 ? 'unlimited' : (int) $software->seats_owned))
                    ->color(fn (Software $software) => $software->unlimited_licenses === 0 && $software->seats_used > (int) $software->seats_owned ? 'danger' : null),
                TextColumn::make('next_renewal')->label('Next renewal')->placeholder('')
                    ->formatStateUsing(fn ($state) => $state ? Carbon::parse($state)->toFormattedDateString() : null),
            ])
            ->filters([
                SelectFilter::make('category')->options(Software::CATEGORIES),
            ])
            ->headerActions([
                Action::make('create')->label('Add software')
                    ->visible(fn () => auth()->user()->can('licenses.manage'))
                    ->schema(LicenseForm::software())
                    ->action(function (array $data) {
                        $software = app(Licenses::class)->addSoftware(auth()->user(), $data);
                        $this->redirectRoute('software.show', $software);
                    }),
            ])
            ->emptyStateHeading('No software yet')
            ->emptyStateDescription(fn () => 'Add each product '.(app(Tenancy::class)->tenant()->managesClients() ? 'this client uses' : 'your company uses').', then the licenses bought for it and who has a seat.');
    }

    public function render(): View
    {
        return view('livewire.licenses.index');
    }
}
