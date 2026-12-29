<?php

namespace App\Livewire\Assets;

use App\Assets\AssetCondition;
use App\Assets\MacAddress;
use App\Assets\SaveAsset;
use App\Assets\TypeSpecs;
use App\Audit\Activity;
use App\Audit\Changes;
use App\Features\Feature;
use App\Filament\Action;
use App\Labels\PrintLabels;
use App\Labels\StatusTag;
use App\Livewire\Dashboard\Tasks;
use App\Models\Asset;
use App\Models\AssetField;
use App\Models\AssetMacAddress;
use App\Models\AssetTagSeries;
use App\Models\FieldOrigin;
use App\Models\Port;
use App\Models\Tenant;
use App\Network\PortPanel;
use App\Slots\Slot;
use App\Slots\SlotRegistry;
use App\Tasks\Tasks as TaskWrites;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use Carbon\CarbonInterface;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * One piece of equipment: what it is, who has it, and its history. Custody
 * and what each edit changed, old to new, are shown to anyone who can see the asset.
 */
#[Layout('layouts::tenant')]
class AssetShow extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public Asset $asset;

    public function assignAction(): Action
    {
        return AssetActions::assign()->icon(null)->record($this->asset)->after(fn () => $this->asset->refresh());
    }

    public function disposeAction(): Action
    {
        return AssetActions::dispose()->icon(null)->outlined()->record($this->asset)->after(fn () => $this->asset->refresh());
    }

    public function printLabelAction(): Action
    {
        return PrintLabels::oneAction(fn () => $this->asset);
    }

    public function printStatusTagAction(): Action
    {
        return StatusTag::oneAction(fn () => $this->asset);
    }

    public function markUnprintedAction(): Action
    {
        return Action::make('markUnprinted')->label('Print again later')->link()->size('sm')
            ->visible(fn () => $this->asset->label_printed_at !== null && PrintLabels::allowed())
            ->tooltip('Puts it back with the unprinted labels, for a damaged or lost label.')
            ->action(fn (PrintLabels $print) => $print->printAgainLater(auth()->user(), $this->asset));
    }

    /**
     * Gives the equipment the next tag from a numbered series, replacing the one it has, as the API and assistants can
     * (SaveAsset retags when given a series). Confirmed first: the old tag stops matching any label already printed.
     */
    public function retagAction(): Action
    {
        return Action::make('retag')->link()->size('sm')
            ->label(fn () => $this->asset->asset_tag ? 'New tag from a series' : 'Tag from a series')
            ->visible(fn () => auth()->user()->can('update', $this->asset) && ! $this->asset->isDisposed()
                && app(Tenancy::class)->tenant()->showsAssetField('asset_tag') && AssetTagSeries::active()->numbered()->exists())
            ->requiresConfirmation()
            ->modalIcon('heroicon-o-tag')
            ->modalHeading(fn () => $this->asset->asset_tag ? 'Give '.$this->asset->asset_tag.' a new tag?' : 'Tag it from a series?')
            ->modalDescription(fn () => $this->asset->asset_tag
                ? 'It takes the next tag from the series you pick. '.$this->asset->asset_tag.' stops matching any label already printed for it, so print the new label and replace the old one.'
                : 'It takes the next tag from the series you pick.')
            ->schema([
                Select::make('series')->label('Tag series')->required()->native(false)
                    ->options(fn () => AssetTagSeries::active()->numbered()->orderBy('name')->get()
                        ->mapWithKeys(fn (AssetTagSeries $series) => [$series->public_id => "{$series->name} (next {$series->preview()})"]))
                    ->default(fn () => AssetTagSeries::active()->numbered()->where('default_for_user_id', auth()->id())->value('public_id')),
            ])
            ->modalSubmitActionLabel('Retag')
            ->action(function (array $data, SaveAsset $save) {
                $series = AssetTagSeries::active()->numbered()->where('public_id', (string) ($data['series'] ?? ''))->first();
                if ($series === null) {
                    Notification::make()->title('Pick one of the listed series')->danger()->send();

                    return;
                }
                $old = $this->asset->asset_tag;
                $save(auth()->user(), $this->asset, [], $series);
                $this->asset->refresh();
                Notification::make()->title($old ? "{$old} is now {$this->asset->asset_tag}" : "Tagged {$this->asset->asset_tag}")
                    ->body('Print its new label.')->success()->send();
            });
    }

    public function addMacAddressAction(): Action
    {
        return Action::make('addMacAddress')->label('Add MAC address')->link()->size('sm')
            ->visible(fn () => auth()->user()->can('update', $this->asset))
            ->modalHeading('Add a MAC address')
            ->schema(fn () => AssetForm::macAddressFields($this->asset, $this->asset->organization_id))
            ->modalSubmitActionLabel('Add')
            ->action(fn (array $data) => $this->saveMacAddresses([...$this->heldMacAddresses(), $this->macRow(null, $data)], 'MAC address added'));
    }

    public function editMacAddressAction(): Action
    {
        return Action::make('editMacAddress')->label('Edit MAC address')->iconButton()->icon('heroicon-o-pencil-square')->tooltip('Edit')->color('gray')->size('sm')
            ->visible(fn () => auth()->user()->can('update', $this->asset))
            ->modalHeading('Change the MAC address')
            ->schema(fn () => AssetForm::macAddressFields($this->asset, $this->asset->organization_id))
            ->fillForm(fn (array $arguments) => ($mac = $this->macAddress($arguments)) ? ['address' => $mac->formatted(), 'label' => $mac->label, 'port' => $mac->port?->number] : [])
            ->modalSubmitActionLabel('Save')
            ->action(function (array $data, array $arguments) {
                if (($mac = $this->macAddress($arguments)) === null) {
                    return;
                }
                $this->saveMacAddresses(array_map(fn (array $row) => $row['id'] === $mac->public_id ? $this->macRow($mac->public_id, $data) : $row, $this->heldMacAddresses()), 'MAC address saved');
            });
    }

    public function removeMacAddressAction(): Action
    {
        return Action::make('removeMacAddress')->label('Remove MAC address')->iconButton()->icon('heroicon-o-trash')->tooltip('Remove')->color('danger')->outlined()->size('sm')
            ->visible(fn () => auth()->user()->can('update', $this->asset))
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments) => 'Remove '.($this->macAddress($arguments)?->formatted() ?? 'this MAC address').'?')
            ->modalDescription('Lookups and imports stop finding this equipment by it.')
            ->modalSubmitActionLabel('Remove')
            ->action(function (array $arguments) {
                if (($mac = $this->macAddress($arguments)) === null) {
                    return;
                }
                $this->saveMacAddresses(array_values(array_filter($this->heldMacAddresses(), fn (array $row) => $row['id'] !== $mac->public_id)), 'MAC address removed');
            });
    }

    /** The equipment's own MAC address an action names, or null for one it does not hold. */
    private function macAddress(array $arguments): ?AssetMacAddress
    {
        return $this->asset->macAddresses()->where('public_id', (string) ($arguments['mac'] ?? ''))->first();
    }

    /**
     * The equipment's MAC addresses as the write class takes them.
     *
     * @return list<array{id: ?string, address: string, label: ?string}>
     */
    private function heldMacAddresses(): array
    {
        return $this->asset->macAddresses()->get()
            ->map(fn (AssetMacAddress $mac) => ['id' => $mac->public_id, 'address' => $mac->address, 'label' => $mac->label])->all();
    }

    /** @return array{id: ?string, address: ?string, label: ?string, port?: mixed} the port only when the modal offered one */
    private function macRow(?string $id, array $data): array
    {
        return ['id' => $id, 'address' => $data['address'] ?? null, 'label' => $data['label'] ?? null, ...(array_key_exists('port', $data) ? ['port' => $data['port']] : [])];
    }

    /**
     * Saves the whole list through the write class. A refusal shows under the modal's field.
     *
     * @param  list<array{id: ?string, address: ?string, label: ?string}>  $rows
     */
    private function saveMacAddresses(array $rows, string $done): void
    {
        try {
            app(SaveAsset::class)(auth()->user(), $this->asset, ['mac_addresses' => $rows]);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())
                ->groupBy(fn (array $messages, string $key) => 'mountedActions.0.data.'.match (true) {
                    str_ends_with($key, '.label') => 'label', str_ends_with($key, '.port') => 'port', default => 'address'
                }, preserveKeys: true)
                ->map(fn (Collection $messages) => $messages->flatten()->unique()->values()->all())->all());
        }
        $this->asset->refresh();
        Notification::make()->title($done)->success()->send();
    }

    public function addTaskAction(): Action
    {
        return Action::make('addTask')->label('Add task')->color('gray')
            ->visible(fn () => auth()->user()->can('tasks.manage') && ! $this->asset->isDisposed())
            ->schema(Tasks::fields(about: false))
            ->action(function (array $data) {
                app(TaskWrites::class)->add(auth()->user(), $data, $this->asset);
                Notification::make()->title('Task added')->success()->send();
            });
    }

    public function checkInAction(): Action
    {
        return AssetActions::checkIn()->icon(null)->color('gray')->record($this->asset)->after(fn () => $this->asset->refresh());
    }

    /**
     * Custody changes and audit entries, newest first.
     *
     * @return Collection<int, array{at: CarbonInterface, kind: string, title: string, detail: ?string, by: ?string}>
     */
    private function timeline(): Collection
    {
        $custody = $this->asset->custody()->with('startedBy')->get()->map(fn ($holding) => [
            'at' => $holding->started_at,
            'kind' => 'custody',
            'title' => match (true) {
                $holding->holderName() !== null => 'Assigned to '.$holding->holderName(),
                default => $holding->asset_snapshot_start['status_name'] ?? $holding->statusLabel?->name ?? 'Status changed',
            }.(filled($holding->location_snapshot['location'] ?? null) ? ' at '.$holding->location_snapshot['location'].(filled($holding->location_snapshot['room'] ?? null) ? ', room '.$holding->location_snapshot['room'] : '') : ''),
            'detail' => collect([
                $holding->start_note,
                filled($holding->accessories) ? 'With '.implode(', ', $holding->accessories) : null,
                filled($holding->accessories_missing) ? 'Not returned: '.implode(', ', $holding->accessories_missing) : null,
            ])->filter()->join('. ') ?: null,
            'by' => $holding->startedBy?->name,
        ]);

        $audit = Activity::whereMorphedTo('subject', $this->asset)->where('event', 'updated')->with('causer')->get()
            ->map(fn (Activity $entry) => ['at' => $entry->created_at, 'kind' => 'audit', 'lines' => $this->changeLines($entry), 'by' => $entry->causer?->name])
            ->filter(fn (array $row) => $row['lines'] !== [])
            ->map(fn (array $row) => ['at' => $row['at'], 'kind' => 'audit', 'title' => 'Changed', 'detail' => null, 'lines' => $row['lines'], 'by' => $row['by']]);

        // Secrets and config backups on it; never a value.
        $vault = Activity::whereMorphedTo('subject', $this->asset)->whereIn('event', array_keys(self::VAULT_EVENTS))->with('causer')->get()
            ->map(fn (Activity $entry) => [
                'at' => $entry->created_at,
                'kind' => 'audit',
                'title' => $entry->event === 'config_saved'
                    ? 'Config backup saved'
                    : 'Secret ('.($entry->properties['kind'] ?? 'Secret').') - '.($entry->properties['secret'] ?? 'a secret').' '.self::VAULT_EVENTS[$entry->event],
                'detail' => null,
                'by' => $entry->causer?->name,
            ]);

        $disposal = $this->asset->isDisposed() ? collect([[
            'at' => $this->asset->disposed_at,
            'kind' => 'custody',
            'title' => 'Disposed: '.$this->asset->disposal_method?->label(),
            'detail' => $this->asset->custody()->first()?->end_note,
            'by' => $this->asset->custody()->first()?->endedBy?->name,
        ]]) : collect();

        return $custody->concat($audit)->concat($this->macHistory())->concat($vault)->concat($disposal)->sortByDesc('at')->values();
    }

    /**
     * Each MAC address added, changed or removed, as a line of its own.
     *
     * @return Collection<int, array{at: CarbonInterface, kind: string, title: string, detail: null, lines: list<string>, by: ?string}>
     */
    private function macHistory(): Collection
    {
        $type = (new AssetMacAddress)->getMorphClass();
        $ids = Activity::where('subject_type', $type)->where('event', 'created')->where('properties->attributes->asset_id', $this->asset->getKey())->pluck('subject_id');
        $addresses = [];
        $show = fn (?string $digits) => $digits === null ? 'empty' : MacAddress::format($digits);
        $ports = Port::where('asset_id', $this->asset->getKey())->get()->keyBy('id');
        $port = fn (mixed $id) => $id === null ? 'none' : (($p = $ports->get($id)) ? Port::numbered($p->number, $p->name) : 'a removed port');

        return Activity::where('subject_type', $type)->whereIn('subject_id', $ids)->with('causer')->orderBy('id')->get()
            ->map(function (Activity $entry) use (&$addresses, $show, $port) {
                $new = (array) ($entry->properties['attributes'] ?? []);
                $old = (array) ($entry->properties['old'] ?? []);
                $was = $addresses[$entry->subject_id] ?? $old['address'] ?? null;
                $now = $addresses[$entry->subject_id] = $new['address'] ?? $was;
                $lines = match ($entry->event) {
                    'created' => ['MAC address '.$show($now).' added'.(filled($new['label'] ?? null) ? ', '.$new['label'] : '').(filled($new['port_id'] ?? null) ? ', on '.$port($new['port_id']) : '')],
                    'deleted' => ['MAC address '.$show($was).' removed'],
                    default => array_values(array_filter([
                        array_key_exists('address', $new) ? 'MAC address '.$show($old['address'] ?? null).' changed to '.$show($now) : null,
                        array_key_exists('label', $new) ? 'MAC address '.$show($now).' label: '.($old['label'] ?? null ?: 'empty').' to '.($new['label'] ?: 'empty') : null,
                        array_key_exists('port_id', $new) ? 'MAC address '.$show($now).' port: '.$port($old['port_id'] ?? null).' to '.$port($new['port_id']) : null,
                    ])),
                };

                return ['at' => $entry->created_at, 'kind' => 'audit', 'title' => 'Changed', 'detail' => null, 'lines' => $lines, 'by' => $entry->causer?->name];
            })
            ->filter(fn (array $row) => $row['lines'] !== []);
    }

    /**
     * Each MAC address tied to a port, keyed by its public id: the port, and, when the network pages are open to the
     * person, the far end of the port's cable, linked to that equipment's ports.
     *
     * @param  Collection<int, AssetMacAddress>  $macs
     * @return array<string, HtmlString>
     */
    private function macPorts(Collection $macs): array
    {
        $tied = $macs->filter(fn (AssetMacAddress $mac) => $mac->port !== null);
        if ($tied->isEmpty()) {
            return [];
        }
        $network = app(Tenancy::class)->tenant()->hasFeature(Feature::Network) && auth()->user()->can('network.view');
        $ports = $network ? PortPanel::for($this->asset)['ports'] : [];

        return $tied->mapWithKeys(function (AssetMacAddress $mac) use ($ports) {
            $entry = $ports[$mac->port->number] ?? [];
            $far = match (true) {
                ($entry['far'] ?? null) !== null => '<a class="underline" href="'.e(route('network.ports', $entry['far'])).'">'.e($entry['label']).'</a>',
                filled($entry['label'] ?? null) => e($entry['label']),
                default => null,
            };

            return [$mac->public_id => new HtmlString(e(Port::numbered($mac->port->number, $mac->port->name)).($far === null ? '' : ', cabled to '.$far))];
        })->all();
    }

    /** The MAC address a source wrote to the equipment, as stored digits, for the page to say where it came from. */
    private function importedMac(): ?string
    {
        $fields = FieldOrigin::query()->withoutGlobalScope(OrganizationScope::class)->where('record_type', 'assets')->where('record_id', $this->asset->getKey())
            ->where('organization_id', $this->asset->organization_id)->value('fields');

        return MacAddress::digits($fields['mac_address']['value'] ?? null);
    }

    /**
     * What an edit changed, old to new, as anyone who can see the equipment reads it.
     * Status and location show as custody entries instead; a field the
     * company hides, and rooms for those who cannot see the network, stay out.
     *
     * @return list<string>
     */
    private function changeLines(Activity $entry): array
    {
        $tenant = app(Tenancy::class)->tenant();
        $skip = ['status', 'status_id', 'location_id', 'label_printed_at', 'disposed_at', 'disposal_method', 'data_sanitized_at', 'organization_id'];
        $fieldFor = ['status_id' => 'status', 'room_id' => 'room'];
        $new = (array) ($entry->properties['attributes'] ?? []);
        $old = (array) ($entry->properties['old'] ?? []);
        $lines = [];

        foreach ($new as $key => $value) {
            $field = $fieldFor[$key] ?? $key;
            if (in_array($key, $skip, true)
                || (array_key_exists($field, Tenant::CONFIGURABLE_ASSET_FIELDS) && ! $tenant->showsAssetField($field))
                || ($key === 'room_id' && ! auth()->user()->can('network.view'))) {
                continue;
            }
            if ($key === 'custom') {
                $fields = AssetField::for('equipment')->get()->keyBy('key');
                foreach ((array) $value + (array) ($old['custom'] ?? []) as $k => $_) {
                    [$was, $now] = [$old['custom'][$k] ?? null, $value[$k] ?? null];
                    if ($was !== $now && ($f = $fields->get($k))) {
                        $lines[] = $f->label.': '.($f->display($was) ?? 'empty').' to '.($f->display($now) ?? 'empty');
                    }
                }

                continue;
            }
            if (in_array($key, ['specs', 'identifiers'], true)) {
                foreach ((array) $value + (array) ($old[$key] ?? []) as $k => $_) {
                    [$was, $now] = [$old[$key][$k] ?? null, $value[$k] ?? null];
                    if ($was !== $now) {
                        // A spec reads as the form names it, a choice by its name ("Microsoft Hyper-V", not hyperv).
                        $show = fn (mixed $v) => $key === 'specs' && $v !== null && $v !== '' ? (string) TypeSpecs::display((string) $k, $v) : Changes::show((string) $k, $v);
                        $label = $key === 'specs' ? (TypeSpecs::for($this->asset->type?->key)[$k] ?? Changes::label((string) $k)) : Changes::label((string) $k);
                        $lines[] = $label.': '.$show($was).' to '.$show($now);
                    }
                }

                continue;
            }
            if ($key === 'condition') {
                $lines[] = 'Condition: '.(AssetCondition::tryFrom((string) ($old[$key] ?? ''))?->label() ?? 'empty').' to '.(AssetCondition::tryFrom((string) $value)?->label() ?? 'empty');

                continue;
            }
            $lines[] = Changes::label($key, self::LABELS).': '.Changes::show($key, $old[$key] ?? null).' to '.Changes::show($key, $value);
        }

        return $lines;
    }

    /** Vault events on equipment, as its history words them. */
    private const VAULT_EVENTS = [
        'secret_added' => 'added', 'secret_removed' => 'removed', 'secret_changed' => 'changed',
        'secret_restored' => 'put back to an earlier value', 'secret_deleted' => 'deleted from the Vault', 'config_saved' => 'saved',
    ];

    /** Field names as the equipment form shows them. */
    private const LABELS = Tenant::CONFIGURABLE_ASSET_FIELDS + [
        'asset_type_id' => 'Type', 'room_id' => 'Room', 'rack_units' => 'Rack units', 'rack_depth' => 'Rack depth',
        'is_loaner' => 'Loaner', 'end_of_life_on' => 'End of life',
    ];

    public function render(): View
    {
        $this->asset->loadMissing(['type', 'manufacturer', 'currentCustody.employee']);

        return view('livewire.assets.show', [
            'timeline' => $this->timeline(),
            'origins' => FieldOrigin::of('assets', $this->asset),
            'macs' => $macs = $this->asset->macAddresses()->with('port')->get(),
            'macPorts' => $this->macPorts($macs),
            'importedMac' => $this->importedMac(),
            'sections' => app(SlotRegistry::class)->sections([Slot::AssetPage], auth()->user(), app(Tenancy::class)->tenant()),
        ])
            ->title($this->asset->asset_tag ?: ($this->asset->model ?: 'Equipment'));
    }
}
