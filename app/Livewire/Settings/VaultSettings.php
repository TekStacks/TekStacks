<?php

namespace App\Livewire\Settings;

use App\Auth\StepUp;
use App\Features\Feature;
use App\Filament\Action;
use App\Livewire\Vault\Concerns\RevealsSecrets;
use App\Models\DeviceConfig;
use App\Tenancy\Tenancy;
use App\Vault\Vault;
use App\Vault\VaultCrypto;
use App\Vault\VaultModes;
use App\Vault\VaultPage;
use App\Vault\VaultWording;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Turning the Vault on: what it is and is not, how it is protected, and which key encrypts it
 * when a package adds a key beside the server's (VaultModes). The key can be changed until the first secret is
 * saved. Turning it off deletes every secret.
 * Needs settings.manage, so Admins only.
 */
#[Layout('layouts::tenant')]
#[Title('Vault settings')]
class VaultSettings extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use RevealsSecrets;

    public string $mode = Vault::TEKSTACKS;

    public bool $understood = false;

    /** Config copies kept per device. */
    public int $copies = DeviceConfig::DEFAULT_COPIES;

    public function mount(): void
    {
        $this->mode = app(Tenancy::class)->tenant()->vault_mode ?? Vault::TEKSTACKS;
        $this->copies = DeviceConfig::keptFor(app(Tenancy::class)->tenant());
    }

    public function turnOn(): void
    {
        $tenant = app(Tenancy::class)->tenant();
        abort_unless($tenant->hasFeature(Feature::Vault), 403);
        if (! $this->understood && $tenant->vault_mode === null) {
            throw ValidationException::withMessages(['understood' => 'Tick that you understand what the Vault is for.']);
        }
        if ($this->mode !== Vault::TEKSTACKS) {
            throw ValidationException::withMessages(['mode' => 'That key is made in your browser: use its own button.']);
        }
        app(Vault::class)->turnOn(auth()->user(), $tenant, auth()->user(), $this->mode);
        $this->dispatch('navigation-changed');
        Notification::make()->title('The Vault is on')->body('Add secrets on equipment, software, services and circuits, or on the Vault page.')->success()->send();
    }

    /**
     * Turns the Vault on with the chosen mode in the browser (VaultMode::view('settings')), which made the keys and
     * sends what the server keeps. Returns what the mode answers, or null when it may not. Renderless, so the page keeps
     * showing what the browser shows until the Admin is done.
     *
     * @param  list<mixed>  $arguments
     */
    #[Renderless]
    public function turnOnWith(array $arguments): mixed
    {
        $tenant = app(Tenancy::class)->tenant();
        $mode = app(VaultModes::class)->find($this->mode);
        abort_unless($tenant->hasFeature(Feature::Vault) && $mode !== null && $mode->view('settings') !== null, 403);
        if (! $this->understood && $tenant->vault_mode === null) {
            Notification::make()->title('Tick that you understand what the Vault is for')->warning()->send();

            return null;
        }
        $result = $mode->call($this->vaultPage(), 'turnOn', array_values($arguments));
        $this->dispatch('navigation-changed');

        return $result;
    }

    protected function vaultPage(): VaultPage
    {
        return new VaultPage('settings', null, null, fn () => $this->mustConfirm());
    }

    public function saveCopies(): void
    {
        $this->validate(['copies' => ['required', 'integer', 'min:1', 'max:100']]);
        app(Vault::class)->keepCopies(auth()->user(), $this->copies);
        Notification::make()->title('Saved')->body('Older copies beyond this are deleted the next time a copy is saved for that equipment.')->success()->send();
    }

    public function turnOffAction(): Action
    {
        return Action::make('turnOff')->label('Turn off and delete every secret')->color('danger')->outlined()
            ->visible(fn () => app(Tenancy::class)->tenant()->vault_mode !== null)
            ->modalHeading('Turn off the Vault?')
            ->modalDescription(fn () => app(VaultWording::class)->turnOff())
            ->schema(fn () => [
                TextInput::make('confirm')->label('Type DELETE to confirm')->required()->in(['DELETE'])->validationMessages(['in' => 'Type DELETE in capitals.']),
                ...(auth()->user()->password !== null && ! StepUp::confirmed('web') ? [TextInput::make('confirmable_password')->label('Your password')->password()->required()] : []),
            ])
            ->modalSubmitActionLabel('Delete every secret')
            ->action(function (array $data) {
                if (auth()->user()->password !== null && ! StepUp::confirmed('web')) {
                    StepUp::confirmPassword(auth()->user(), 'web', (string) ($data['confirmable_password'] ?? ''));
                }
                app(Vault::class)->turnOff(auth()->user(), app(Tenancy::class)->tenant());
                $this->dispatch('navigation-changed');
                $this->understood = false;
                Notification::make()->title('The Vault is off and its secrets are deleted')->success()->send();
            });
    }

    public function render(): View
    {
        $tenant = app(Tenancy::class)->tenant();

        return view('livewire.settings.vault', [
            'available' => $tenant->hasFeature(Feature::Vault),
            'on' => $tenant->vault_mode !== null,
            'locked' => Vault::locked($tenant),
            'keyReady' => app(VaultCrypto::class)->available(),
            'modes' => app(VaultModes::class)->all(),
            'chosen' => app(VaultModes::class)->find($this->mode),
            'tenant' => $tenant,
            'wording' => app(VaultWording::class),
        ]);
    }
}
