<?php

namespace App\Livewire\Vault;

use App\Filament\Action;
use App\Livewire\Vault\Concerns\RevealsSecrets;
use App\Livewire\Vault\Concerns\UsesVaultMode;
use App\Models\Organization;
use App\Models\Secret;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Vault\SecretForm;
use App\Vault\Vault;
use App\Vault\VaultPage;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

/**
 * The secrets on a record's page: equipment, software, a service, a circuit, a
 * virtual machine or a client.
 * Anyone who can see the record sees that a secret is there and its label; See secrets shows the rest and lets them
 * show its parts; Add and edit secrets adds, links, edits and takes one off.
 */
class SubjectSecrets extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use RevealsSecrets;
    use UsesVaultMode;

    public Model $subject;

    private function organizationId(): int
    {
        return $this->subject instanceof Organization ? (int) $this->subject->getKey() : (int) $this->subject->getAttribute('organization_id');
    }

    private function canManage(): bool
    {
        return auth()->user()->can('secrets.manage');
    }

    private function find(array $arguments): Secret
    {
        return Secret::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $this->organizationId())
            ->where('public_id', (string) ($arguments['secret'] ?? ''))->firstOrFail();
    }

    public function addSecretAction(): Action
    {
        return Action::make('addSecret')->label('Add a secret')->color('gray')->size('sm')->modalWidth('3xl')
            ->visible(fn () => $this->canManage() && ! $this->sealsInBrowser())
            ->schema(SecretForm::schema())
            ->action(function (array $data) {
                $tenant = app(Tenancy::class)->tenant();
                $secret = new Secret;
                $secret->organization_id = $this->organizationId();
                $secret = app(Vault::class)->save(auth()->user(), $tenant, $secret, SecretForm::attributes($data), SecretForm::parts($data), auth()->user());
                app(Vault::class)->link(auth()->user(), $secret, $this->subject);
                Notification::make()->title($secret->label.' saved')->success()->send();
            });
    }

    public function linkSecretAction(): Action
    {
        return Action::make('linkSecret')->label('Use a saved secret')->color('gray')->size('sm')
            ->visible(fn () => $this->canManage())
            ->modalDescription('One secret can be on many records, such as a BIOS password shared by a batch of laptops. Changing it changes it everywhere.')
            ->schema([
                Select::make('secret')->label('Secret')->required()->searchable()
                    ->options(fn () => Secret::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $this->organizationId())
                        ->whereDoesntHave('links', fn ($q) => $q->where('linkable_type', $this->subject->getMorphClass())->where('linkable_id', $this->subject->getKey()))
                        ->orderBy('label')->get()->mapWithKeys(fn (Secret $s) => [$s->public_id => $s->label.' ('.$s->kindLabel().')'])),
            ])
            ->action(function (array $data) {
                app(Vault::class)->link(auth()->user(), $this->find($data), $this->subject);
                Notification::make()->title('Secret added here')->success()->send();
            });
    }

    public function editSecretAction(): Action
    {
        return Action::make('editSecret')->label('Edit')->link()->size('sm')->modalWidth('3xl')
            ->visible(fn () => $this->canManage() && ! $this->sealsInBrowser())
            ->modalHeading('Edit secret')
            ->fillForm(fn (array $arguments) => SecretForm::fill($this->find($arguments)))
            ->schema(SecretForm::schema(editing: true))
            ->action(function (array $data, array $arguments) {
                $secret = $this->find($arguments);
                app(Vault::class)->save(auth()->user(), app(Tenancy::class)->tenant(), $secret, SecretForm::attributes($data), SecretForm::parts($data), auth()->user());
                Notification::make()->title('Saved')->body($secret->links()->count() > 1 ? 'It changed on every record it is on.' : null)->success()->send();
            });
    }

    public function unlinkSecretAction(): Action
    {
        return Action::make('unlinkSecret')->label('Remove from here')->link()->color('danger')->size('sm')
            ->visible(fn () => $this->canManage())
            ->requiresConfirmation()->modalHeading('Take this secret off this record?')
            ->modalDescription('The secret stays in the Vault and on any other records it is on. Delete it from the Vault page.')
            ->action(fn (array $arguments) => app(Vault::class)->unlink(auth()->user(), $this->find($arguments), $this->subject));
    }

    protected function vaultPage(): VaultPage
    {
        return new VaultPage('subject', $this->subject, $this->organizationId(), fn () => $this->mustConfirm());
    }

    public function render(): View
    {
        $tenant = app(Tenancy::class)->tenant();

        return view('livewire.vault.subject', [
            'on' => Vault::on($tenant),
            'canSee' => auth()->user()->can('secrets.view'),
            'secrets' => Vault::on($tenant) ? Secret::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $this->organizationId())
                ->whereHas('links', fn ($q) => $q->where('linkable_type', $this->subject->getMorphClass())->where('linkable_id', $this->subject->getKey()))
                ->withCount('links')->orderBy('label')->get() : collect(),
        ]);
    }
}
