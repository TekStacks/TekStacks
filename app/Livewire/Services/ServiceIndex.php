<?php

namespace App\Livewire\Services;

use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Models\Service;
use App\Services\ServiceForm;
use App\Services\Services;
use App\Tenancy\Tenancy;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The current client's domains, certificates, hosting and subscriptions, soonest expiry first. */
#[Layout('layouts::tenant')]
#[Title('Services')]
class ServiceIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    /** Filters can arrive in a link, such as from the home page. */
    #[Url(as: 'filters')]
    public ?array $tableFilters = null;

    public function table(Table $table): Table
    {
        return $table
            ->query(Service::query()->with('vendor'))
            ->defaultSort(fn (Builder $query) => $query->orderByRaw("status = 'cancelled'")->orderByRaw('expires_on is null')->orderBy('expires_on'))
            ->recordUrl(fn (Service $service) => route('services.show', $service))
            ->columns([
                TextColumn::make('name')->searchable(['name', 'hostnames', 'account_number', 'provider_id', 'reference'])->weight('medium')
                    ->description(fn (Service $service) => $service->kindLabel()),
                TextColumn::make('vendor.name')->label('Purchased from')->state(fn (Service $service) => $service->purchasedFrom())->placeholder('Not recorded')->description(fn (Service $service) => $service->provider_id ?? $service->account_number),
                TextColumn::make('expires_on')->label('Expires')->date()->sortable()->placeholder('No date')
                    ->description(fn (Service $service) => $service->expiryLine()),
                TextColumn::make('days')->label('')->badge()
                    ->state(fn (Service $service) => match (true) {
                        $service->status === 'cancelled' => 'Canceled',
                        $service->daysLeft() === null => null,
                        $service->daysLeft() < 0 => 'Expired',
                        default => trans_choice(':count day|:count days', $service->daysLeft()),
                    })
                    ->color(fn (Service $service) => $service->expiryColor()),
                TextColumn::make('cost')->label('Cost')->state(fn (Service $service) => $service->costLine())->placeholder(''),
            ])
            ->filters([
                SelectFilter::make('kind')->options(Service::KINDS),
                SelectFilter::make('status')->options(Service::STATUSES)->default('active'),
                Filter::make('expiring')->label('Expires within 30 days, or already expired')
                    ->query(fn (Builder $query) => $query->expiringBy(now()->addDays(30))),
            ])
            ->headerActions([
                Action::make('create')->label('Add service')->modalWidth('3xl')
                    ->visible(fn () => auth()->user()->can('services.manage') && ! app(Tenancy::class)->viewingAllOrganizations())
                    ->schema(ServiceForm::fields())
                    ->action(function (array $data) {
                        $service = app(Services::class)->add(auth()->user(), $data);
                        Notification::make()->title($service->name.' added')->success()->send();
                    }),
            ])
            ->emptyStateHeading('No services yet')
            ->emptyStateDescription('Record each domain, certificate, hosting plan and subscription: where it was bought, what it costs and when it expires.');
    }

    public function render(): View
    {
        return view('livewire.services.index');
    }
}
