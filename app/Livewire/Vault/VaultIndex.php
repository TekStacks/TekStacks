<?php

namespace App\Livewire\Vault;

use App\Audit\Activity;
use App\Auth\StepUp;
use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Livewire\Vault\Concerns\RevealsSecrets;
use App\Livewire\Vault\Concerns\UsesVaultMode;
use App\Mail\MailSwitch;
use App\Models\Secret;
use App\Models\SecretVersion;
use App\Models\User;
use App\Support\RowActions;
use App\Tenancy\Tenancy;
use App\Vault\Holders;
use App\Vault\SecretForm;
use App\Vault\Vault;
use App\Vault\VaultExport;
use App\Vault\VaultPage;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Every secret in the current client's Vault: where each is used, who showed it last, its
 * earlier values. Secrets that belong to the company rather than one record are added here.
 */
#[Layout('layouts::tenant')]
#[Title('Vault')]
class VaultIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;
    use RevealsSecrets;
    use UsesVaultMode;

    /** The key of an export just made, shown once on this page. */
    public ?string $exportKey = null;

    /** Runs on every request, so a snapshot saved before the viewer lost access answers nothing. */
    public function boot(): void
    {
        abort_unless(auth()->user()->can('secrets.view') || auth()->user()->can('secrets.manage'), 403);
    }

    public function table(Table $table): Table
    {
        $canSee = auth()->user()->can('secrets.view');

        return $table
            ->query(Secret::query()->with(['links.linkable', 'updatedBy'])->withCount('versions')->when(! Vault::on(app(Tenancy::class)->tenant()), fn (Builder $query) => $query->whereRaw('1 = 0')))
            ->defaultSort('label')
            ->columns([
                TextColumn::make('label')->searchable()->sortable()->weight('medium')
                    ->description(fn (Secret $s) => $s->kindLabel().($canSee && $s->username ? ' · '.$s->username : '')),
                TextColumn::make('on')->label('Used on')->wrap()->placeholder('The company')
                    ->state(function (Secret $s) {
                        $names = $s->links->map(fn ($l) => $l->linkable ? Holders::shortName($l->linkable) : null)->filter()->values();

                        return match (true) {
                            $names->isEmpty() => null,
                            $names->count() <= 3 => $names->join(', '),
                            default => $names->take(2)->join(', ').' and '.($names->count() - 2).' more',
                        };
                    }),
                TextColumn::make('updated_at')->label('Changed')->since()->sortable()
                    ->description(fn (Secret $s) => $s->rotated_at ? 'Rotated '.$s->rotated_at->local()->toFormattedDateString() : null),
                TextColumn::make('shown')->label('Last shown')->placeholder('Never')
                    ->state(fn (Secret $s) => ($a = $this->lastShown($s)) ? $a->created_at->diffForHumans().' by '.($a->causer?->name ?? 'someone') : null),
            ])
            ->filters([
                SelectFilter::make('kind')->options(collect(Secret::KINDS)->map(fn ($k) => $k[0])->all()),
                // For changing what someone saw before they left.
                SelectFilter::make('shown_by')->label('Shown by, last 90 days')->searchable()
                    ->options(fn () => User::orderBy('name')->pluck('name', 'public_id')->all())
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null)
                        ? $query->whereIn('secrets.id', Vault::shownBy(User::where('public_id', $data['value'])->firstOrFail(), now()->subDays(90)))
                        : $query),
            ])
            ->recordActions(RowActions::icons([
                Action::make('open')->label('Open')->icon('heroicon-o-eye')->color('gray')->modalWidth('3xl')
                    ->modalHeading(fn (Secret $s) => $s->label)->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalContent(fn (Secret $s) => view('livewire.vault.details', ['secret' => $s, 'canSee' => auth()->user()->can('secrets.view'), 'canManage' => auth()->user()->can('secrets.manage')])),
                Action::make('edit')->label('Edit')->icon('heroicon-o-pencil-square')->color('gray')->modalWidth('3xl')
                    ->visible(fn () => auth()->user()->can('secrets.manage') && ! $this->sealsInBrowser())
                    ->fillForm(fn (Secret $s) => SecretForm::fill($s))->schema(SecretForm::schema(editing: true))
                    ->action(function (Secret $s, array $data) {
                        app(Vault::class)->save(auth()->user(), app(Tenancy::class)->tenant(), $s, SecretForm::attributes($data), SecretForm::parts($data), auth()->user());
                        Notification::make()->title('Saved')->success()->send();
                    }),
                // A mode that seals in the browser: its own form, opened by this event (VaultMode).
                Action::make('editSealed')->label('Edit')->icon('heroicon-o-pencil-square')->color('gray')
                    ->visible(fn () => auth()->user()->can('secrets.manage') && $this->sealsInBrowser())
                    ->alpineClickHandler(fn (Secret $s) => '$dispatch(\'vault-secret-form\', '.e(json_encode(['secret' => $s->public_id, 'fields' => SecretForm::fill($s)])).')'),
                Action::make('rotated')->label('Mark rotated')->icon('heroicon-o-arrow-path')->color('gray')
                    ->visible(fn () => auth()->user()->can('secrets.manage'))
                    ->requiresConfirmation()->modalHeading('Mark as rotated?')
                    ->modalDescription('Records that it was changed where it is used, such as after someone who saw it left. Edit it too if the value changed.')
                    ->action(fn (Secret $s) => app(Vault::class)->markRotated(auth()->user(), $s)),
                Action::make('delete')->label('Delete')->icon('heroicon-o-trash')->color('danger')
                    ->visible(fn () => auth()->user()->can('secrets.manage'))
                    ->requiresConfirmation()->modalHeading(fn (Secret $s) => 'Delete '.$s->label.'?')
                    ->modalDescription('It and its earlier values are gone from every record it is on. The activity log keeps that it existed, never its value.')
                    ->action(fn (Secret $s) => app(Vault::class)->delete(auth()->user(), $s)),
            ]))
            ->headerActions([
                Action::make('create')->label('Add a secret')->modalWidth('3xl')
                    ->visible(fn () => auth()->user()->can('secrets.manage') && ! $this->sealsInBrowser())
                    ->modalDescription(fn () => 'For a secret that belongs to the company, not one record. To put one on equipment, software, a service, a circuit'.(app(Tenancy::class)->tenant()->managesClients() ? ', a virtual machine or a client' : ' or a virtual machine').', add it on that page.')
                    ->schema(SecretForm::schema())
                    ->action(function (array $data) {
                        $secret = app(Vault::class)->save(auth()->user(), app(Tenancy::class)->tenant(), new Secret, SecretForm::attributes($data), SecretForm::parts($data), auth()->user());
                        Notification::make()->title($secret->label.' saved')->success()->send();
                    }),
                $this->exportAction(),
            ])
            ->emptyStateHeading('No secrets yet')
            ->emptyStateDescription(fn () => 'Add a secret on the equipment, software, service, circuit'.(app(Tenancy::class)->tenant()->managesClients() ? ', virtual machine or client' : ' or virtual machine').' it belongs to, or here for one that belongs to the company.');
    }

    private function exportAction(): Action
    {
        return Action::make('export')->label('Export')->color('gray')
            ->visible(fn () => auth()->user()->can('settings.manage') && app(Tenancy::class)->tenant()->vault_mode === Vault::TEKSTACKS)
            ->modalHeading('Export the Vault')
            ->modalDescription('Every secret, decrypted, in a spreadsheet inside a ZIP encrypted with a new key. The key is shown once, on this page, after the download starts: save it in your password manager. '.(MailSwitch::off() ? 'Every Admin is told in their Inbox.' : 'Every Admin is emailed.'))
            ->schema(fn () => auth()->user()->password !== null && ! StepUp::confirmedWithin('web', Vault::CONFIRM_SECONDS)
                ? [TextInput::make('confirmable_password')->label('Your password, to confirm it is you')->password()->required()]
                : [])
            ->modalSubmitActionLabel('Export')
            ->action(function (array $data): ?StreamedResponse {
                if (auth()->user()->password !== null && ! StepUp::confirmedWithin('web', Vault::CONFIRM_SECONDS)) {
                    StepUp::confirmPassword(auth()->user(), 'web', (string) ($data['confirmable_password'] ?? ''));
                }
                // No password: a passkey confirms it, the same way as showing a secret.
                if ($this->mustConfirm()) {
                    $this->js("Object.assign(Alpine.store('vaultConfirm'), { owner: \$wire.\$id, retry: null, open: true })");
                    Notification::make()->title('Confirm it is you, then export again')->warning()->send();

                    return null;
                }
                ['path' => $path, 'key' => $key, 'name' => $name] = app(VaultExport::class)->build(app(Tenancy::class)->tenant(), auth()->user());
                $this->exportKey = $key;

                return response()->streamDownload(function () use ($path) {
                    readfile($path);
                    @unlink($path);
                }, $name, ['Content-Type' => 'application/zip']);
            });
    }

    public function forgetExportKey(): void
    {
        $this->exportKey = null;
    }

    public function restoreVersion(string $secret, string $version): void
    {
        abort_unless(auth()->user()->can('secrets.manage'), 403);
        $found = Secret::where('public_id', $secret)->firstOrFail();
        app(Vault::class)->restore(auth()->user(), app(Tenancy::class)->tenant(), $found, SecretVersion::where('secret_id', $found->getKey())->where('public_id', $version)->firstOrFail(), auth()->user());
        Notification::make()->title('Earlier value put back')->body('The value it replaced is kept as an earlier version.')->success()->send();
    }

    private function lastShown(Secret $secret): ?Activity
    {
        return Activity::whereMorphedTo('subject', $secret)->whereIn('event', ['secret_shown', 'secret_copied'])->with('causer')->latest('id')->first();
    }

    protected function vaultPage(): VaultPage
    {
        $tenancy = app(Tenancy::class);

        return new VaultPage('index', null, (int) $tenancy->organization()->getKey(), fn () => $this->mustConfirm());
    }

    public function render(): View
    {
        return view('livewire.vault.index', ['on' => Vault::on(app(Tenancy::class)->tenant())]);
    }
}
