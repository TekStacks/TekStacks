<?php

namespace App\Livewire\Vault;

use App\Filament\Action;
use App\Livewire\Vault\Concerns\RevealsSecrets;
use App\Livewire\Vault\Concerns\UsesVaultMode;
use App\Models\Asset;
use App\Models\Change;
use App\Models\DeviceConfig;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Vault\Vault;
use App\Vault\VaultPage;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Config backups on a network device's page: save a copy before a change, compare
 * any two, download one. Not version control: only the company's number of copies is kept.
 */
class DeviceConfigs extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use RevealsSecrets;
    use UsesVaultMode;
    use WithFileUploads;

    public Asset $asset;

    /** @return array{value?: string, confirm?: bool, error?: string} */
    public function readCopy(string $copy): array
    {
        $tenant = app(Tenancy::class)->tenant();
        abort_unless(Vault::on($tenant) && auth()->user()->can('secrets.view'), 403);
        $config = DeviceConfig::withoutGlobalScope(OrganizationScope::class)->where('asset_id', $this->asset->getKey())->where('public_id', $copy)->firstOrFail();
        if ($this->mustConfirm()) {
            return ['confirm' => true];
        }
        try {
            return ['value' => app(Vault::class)->readConfig($tenant, $config, auth()->user())];
        } catch (ValidationException $e) {
            return ['error' => collect($e->errors())->flatten()->first()];
        }
    }

    public function saveCopyAction(): Action
    {
        return Action::make('saveCopy')->label('Save a copy')->color('gray')->size('sm')->modalWidth('4xl')
            ->visible(fn () => auth()->user()->can('secrets.manage') && ! $this->sealsInBrowser())
            ->modalDescription('Paste the running config, or upload its file. Take one before a change, and one after.')
            ->schema([
                Textarea::make('text')->label('Config')->rows(12)->maxLength(2_000_000)
                    ->extraInputAttributes(['class' => 'font-mono text-xs', 'spellcheck' => 'false', 'autocomplete' => 'off']),
                FileUpload::make('file')->label('Or upload the file')->storeFiles(false)->maxSize(2048)
                    ->acceptedFileTypes(['text/plain', 'application/octet-stream', '']),
                TextInput::make('note')->label('Note')->maxLength(255)->placeholder('Before the VLAN 40 change'),
                Select::make('change')->label('For a change')->placeholder('None')->live()
                    ->options(fn () => Change::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $this->asset->organization_id)
                        ->latest('id')->limit(50)->get()->mapWithKeys(fn (Change $c) => [$c->public_id => $c->title])->all()),
                Radio::make('role')->label('Taken')->options(['before' => 'Before the change', 'after' => 'After the change'])->default('before')->inline()
                    ->visible(fn (Get $get) => filled($get('change'))),
            ])
            ->action(function (array $data) {
                $text = $data['text'] ?? null;
                if (blank($text) && ($data['file'] ?? null) instanceof TemporaryUploadedFile) {
                    $text = (string) file_get_contents($data['file']->getRealPath());
                }
                if (blank($text) || str_contains($text, "\0")) {
                    throw ValidationException::withMessages(['mountedActions.0.data.text' => 'Paste the config or upload a text file.']);
                }
                $change = filled($data['change'] ?? null) ? Change::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $this->asset->organization_id)->where('public_id', $data['change'])->first() : null;
                app(Vault::class)->saveConfig(auth()->user(), app(Tenancy::class)->tenant(), $this->asset, $text, null, $data['note'] ?? null, $change, $data['role'] ?? null, auth()->user());
                Notification::make()->title('Config copy saved')->success()->send();
            });
    }

    protected function vaultPage(): VaultPage
    {
        return new VaultPage('configs', $this->asset, (int) $this->asset->organization_id, fn () => $this->mustConfirm());
    }

    public function render(): View
    {
        $tenant = app(Tenancy::class)->tenant();
        $shown = Vault::on($tenant) && in_array($this->asset->type?->key, DeviceConfig::TYPES, true)
            && (auth()->user()->can('secrets.view') || auth()->user()->can('secrets.manage'));

        return view('livewire.vault.device-configs', [
            'shown' => $shown,
            'copies' => $shown ? DeviceConfig::withoutGlobalScope(OrganizationScope::class)->where('asset_id', $this->asset->getKey())->with(['createdBy', 'change'])->orderByDesc('id')->get() : collect(),
            'kept' => DeviceConfig::keptFor($tenant),
            'canSee' => auth()->user()->can('secrets.view'),
            'changes' => $shown ? Change::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $this->asset->organization_id)->latest('id')->limit(50)->pluck('title', 'public_id')->all() : [],
        ]);
    }
}
