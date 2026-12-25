<?php

namespace App\Livewire\Settings;

use App\Filament\Action;
use App\Models\GeoLiteKey;
use App\Services\Checks\Ip\GeoLiteKeys;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Administration, IP location: the company's own MaxMind GeoLite2 account, which IP lookup uses to show where an
 * address is. The license key is never filled back into the page. Needs settings.manage.
 */
#[Layout('layouts::tenant')]
#[Title('IP location')]
class IpLocationSettings extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        $this->authorize('settings.manage');
        $this->fillForm();
    }

    private function key(): ?GeoLiteKey
    {
        return GeoLiteKey::query()->first();
    }

    private function fillForm(): void
    {
        $this->form->fill(['account_id' => $this->key()?->account_id, 'license_key' => null]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Grid::make(['default' => 1, 'md' => 2])->schema([
                TextInput::make('account_id')->label('Account ID')->required()->regex('/^\d{1,20}$/')->autocomplete('off')
                    ->validationMessages(['regex' => 'The account ID is the number MaxMind shows on your account page.']),
                TextInput::make('license_key')->label('License key')->password()->revealable()->maxLength(255)->autocomplete('new-password')
                    ->required(fn () => $this->key() === null)->placeholder(fn () => $this->key() === null ? null : 'Unchanged'),
            ]),
        ]);
    }

    public function save(GeoLiteKeys $keys): void
    {
        $data = $this->form->getState();

        try {
            $keys->save(auth()->user(), $data);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => ["data.{$k}" => $m])->all());
        }

        $this->fillForm();
        Notification::make()->title('Saved')->body('IP lookup now shows where an address is.')->success()->send();
    }

    public function removeAction(): Action
    {
        return Action::make('remove')->label('Remove')->color('danger')->outlined()
            ->visible(fn () => $this->key() !== null)
            ->requiresConfirmation()
            ->modalHeading('Remove the GeoLite2 key?')
            ->modalDescription('The account ID and license key are deleted from TekStacks, and IP lookup no longer shows a location.')
            ->modalSubmitActionLabel('Remove')
            ->action(function (GeoLiteKeys $keys) {
                $keys->remove(auth()->user());
                $this->fillForm();
                Notification::make()->title('Removed')->success()->send();
                $this->js("document.getElementById('form.account_id')?.focus()");
            });
    }

    public function render(): View
    {
        return view('livewire.settings.ip-location');
    }
}
