@php
    $holding = $asset->currentCustody;
    $fields = $asset->type?->specFields() ?? [];
    $tenant = app(\App\Tenancy\Tenancy::class)->tenant();
    // An imported field (named by its import key in $from) carries where it came from and when.
    $row = fn ($label, $value, ?string $field = null, ?string $from = null) => filled($value) && ($field === null || $tenant->showsAssetField($field))
        ? ['label' => $label, 'value' => $value, 'origin' => $from === null ? null : ($origins[$from] ?? null)] : null;
    $details = array_filter([
        $row('Type', $asset->type?->name, null, 'type'),
        $row('Make', $asset->manufacturer?->name, 'manufacturer_id', 'make'),
        $row('Model', $asset->model, 'model', 'model'),
        // A reference only: the equipment keeps its own details, and nothing about it reaches a shared library.
        $row(($shared = \Illuminate\Support\Facades\Route::has('library.devices')) ? 'Device library' : 'Device model', ($entry = $asset->device_model_id ? \App\Models\DeviceModel::find($asset->device_model_id) : null)
            ? new \Illuminate\Support\HtmlString(($shared ? '<a class="underline" href="'.e(route('library.devices', ['tableSearch' => $entry->model])).'">'.e($entry->label()).'</a> '.match (true) { ! $entry->isListed() => 'Yours', $entry->isVerified() => 'Verified', default => 'Community' } : e($entry->label()))
                .(($face = app(\App\Catalog\Library::class)->image($entry->id, 'front')) ? '<img src="'.e(route('library.image', $face)).'" alt="Front of '.e($entry->label()).'" class="mt-2 w-full max-w-sm rounded bg-gray-900">' : ''))
            : null),
        // Web links only, so a stored value cannot become a script link.
        $row('Datasheet', $entry && preg_match('#^https?://#i', (string) $entry->datasheet_url)
            ? new \Illuminate\Support\HtmlString('<a class="underline" href="'.e($entry->datasheet_url).'" target="_blank" rel="noopener noreferrer">From the maker</a>')
            : null),
        $row(\App\Assets\MakeIdentifiers::serialLabel($asset->manufacturer?->key), $asset->serial_number, 'serial_number', 'serial_number'),
        ...collect(\App\Assets\MakeIdentifiers::derived($asset->manufacturer?->key, $asset->serial_number))->map(fn ($value, $label) => $row($label, $value, 'serial_number'))->values()->all(),
        ...collect($asset->manufacturer?->identifierFields() ?? [])->map(fn ($label, $key) => $row($label, $asset->identifiers[$key] ?? null))->values()->all(),
        $row('Asset tag', $this->retagAction->isVisible()
            ? new \Illuminate\Support\HtmlString(e($asset->asset_tag ?? 'None').' '.$this->retagAction->toHtml())
            : $asset->asset_tag, 'asset_tag', 'asset_tag'),
        $row('Name or hostname', $asset->name, 'name', 'name'),
        $row('Condition', $asset->condition?->label(), 'condition'),
    ]);
    $where = array_filter([
        $row('Location', $asset->location ? new \Illuminate\Support\HtmlString('<a class="underline" href="'.e(route('locations.show', $asset->location)).'">'.e($asset->location->name).'</a>') : null, 'location_id', 'location'),
        $row('Room', $asset->room && $tenant->hasFeature(\App\Features\Feature::Network) && auth()->user()->can('network.view')
            ? new \Illuminate\Support\HtmlString('<a class="underline" href="'.e(route('network.rooms.show', $asset->room)).'">'.e($asset->room->name).'</a>')
            : $asset->room?->name, 'room'),
        $row('Label', $asset->asset_tag ? new \Illuminate\Support\HtmlString(e($asset->label_printed_at ? 'Printed '.$asset->label_printed_at->local()->toFormattedDateString() : 'Not printed yet').' '.$this->markUnprintedAction->toHtml()) : null),
        $row('Department', $asset->departmentName(), 'department_id', 'department'),
        $row('Loaner', $asset->is_loaner ? 'Yes, kept ready to lend' : null),
    ]);
    $purchase = array_filter([
        $row('Purchased', $asset->purchased_at?->toFormattedDateString(), 'purchased_at'),
        $row('Price', $asset->purchase_price ? '$'.number_format((float) $asset->purchase_price, 2) : null, 'purchase_price'),
        $row('Vendor', $asset->vendor ? new \Illuminate\Support\HtmlString('<a class="underline" href="'.e(route('vendors.show', $asset->vendor)).'">'.e($asset->vendor->name).'</a>') : null, 'vendor_id'),
        $row('Order number', $asset->order_number, 'order_number', 'order_number'),
        $row('Warranty expires', $asset->warranty_expires_at?->toFormattedDateString(), 'warranty_expires_at'),
        $row('End of life', app(\App\Assets\Lifecycle::class)->endOfLife($asset)?->toFormattedDateString()),
    ]);
    // A management address links out, http or https only, so a stored value cannot become a script link.
    $link = fn ($value) => is_string($value) && preg_match('#^https?://#i', $value)
        ? new \Illuminate\Support\HtmlString('<a class="underline" href="'.e($value).'" target="_blank" rel="noopener noreferrer">'.e($value).'</a>') : $value;
    $specs = array_filter(array_map(fn ($key, $label) => $row($label, in_array($key, \App\Assets\TypeSpecs::URLS, true) ? $link($asset->specs[$key] ?? null) : \App\Assets\TypeSpecs::display($key, $asset->specs[$key] ?? null)), array_keys($fields), $fields));
    // The one a source wrote says where it came from.
    $macRows = $macs->map(fn ($mac) => [...$row($mac->label ?: 'MAC address', $mac->formatted(), null, $mac->address === $importedMac ? 'mac_address' : null), 'detail' => $macPorts[$mac->public_id] ?? null,
        'actions' => $this->editMacAddressAction->isVisible() ? new \Illuminate\Support\HtmlString(($this->editMacAddressAction)(['mac' => $mac->public_id])->toHtml().($this->removeMacAddressAction)(['mac' => $mac->public_id])->toHtml()) : null])->all();
    $custom = \App\Models\AssetField::for('equipment')->orderBy('sort')->orderBy('label')->get()
        ->map(fn ($field) => $row($field->label.($field->archived_at ? ' (archived)' : ''), $field->display($asset->custom[$field->key] ?? null), null, 'custom.'.$field->key))
        ->filter()->values()->all();
@endphp

<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <a href="{{ route('assets.index') }}" class="text-sm text-gray-600 hover:underline dark:text-gray-400">Equipment</a>
            <h1 class="mt-1 text-2xl md:text-3xl text-gray-800 dark:text-gray-100 font-bold">
                {{ trim(($asset->manufacturer?->name ?? '').' '.($asset->model ?? '')) ?: ($asset->type?->name ?? 'Equipment') }}
                @if ($asset->asset_tag)
                    <span class="ml-2 text-base font-normal text-gray-500">{{ $asset->asset_tag }}</span>
                @endif
            </h1>
            <p class="mt-1 text-sm text-gray-700 dark:text-gray-300">
                @if ($tenant->showsAssetField('status') || $asset->isDisposed())
                    <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full" style="background-color: {{ $asset->statusLabel?->color }}"></span>{{ $asset->statusLabel?->name }}</span>
                @endif
                @if ($holding?->holderName())
                    · @if ($holding->employee && auth()->user()->can('view', $holding->employee))<a href="{{ route('employees.show', $holding->employee) }}" class="hover:underline">{{ $holding->holderName() }}</a>@else{{ $holding->holderName() }}@endif since {{ $holding->started_at->local()->toFormattedDateString() }}
                    @if ($holding->isLoan())
                        · <span @class(['font-medium text-red-600 dark:text-red-400' => $holding->isOverdue()])>{{ $holding->loanDescription() }}</span>
                    @endif
                    @if (filled($holding->accessories))
                        · with {{ implode(', ', $holding->accessories) }}
                    @endif
                @endif
            </p>
            @if ($headerOrigins = array_filter(['Status' => $origins['status'] ?? null, 'Holder' => $holding?->holderName() ? ($origins['assigned_to'] ?? null) : null]))
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ collect($headerOrigins)->map(fn ($origin, $label) => $label.' '.lcfirst($origin))->join(' · ') }}</p>
            @endif
        </div>
        <div class="flex flex-wrap items-center gap-2">
            {{ $this->assignAction }}
            {{ $this->checkInAction }}
            {{ $this->addTaskAction }}
            @can('update', $asset)
                <x-filament::button tag="a" href="{{ route('assets.edit', $asset) }}" color="gray">Edit</x-filament::button>
            @endcan
            {{ $this->printLabelAction }}
            {{ $this->printStatusTagAction }}
            {{ $this->disposeAction }}
        </div>
    </div>

    @php($contract = $tenant->showsAssetField('warranty_contract_id') ? $asset->warrantyContract : null)
    @php($vendor = $tenant->showsAssetField('vendor_id') ? $asset->vendor : null)
    @if ($contract || $vendor)
        <section class="grid gap-4 rounded-xl bg-white p-6 text-sm shadow-xs dark:bg-gray-800 sm:grid-cols-2">
            @if ($contract)
                <div>
                    <h2 class="text-base font-semibold text-gray-900 dark:text-gray-100">Warranty</h2>
                    <p class="mt-2 font-medium">{{ $contract->name }}
                        @if ($contract->isExpired())<span class="ml-1 rounded bg-red-100 px-1.5 py-0.5 text-xs text-red-800 dark:bg-red-900/40 dark:text-red-300">Expired</span>@endif
                    </p>
                    @if ($contract->coverage)<p>{{ $contract->coverage }}</p>@endif
                    @if ($contract->contract_number)<p>Contract {{ $contract->contract_number }}</p>@endif
                    @if ($contract->ends_at)<p>{{ $contract->starts_at?->toFormattedDateString() ?? 'Until' }}{{ $contract->starts_at ? ' to ' : ' ' }}{{ $contract->ends_at->toFormattedDateString() }}</p>@endif
                </div>
            @endif
            @if ($vendor)
                <div>
                    <h2 class="text-base font-semibold text-gray-900 dark:text-gray-100">Vendor</h2>
                    <p class="mt-2 font-medium">{{ $vendor->name }}@if ($vendor->account_number) <span class="font-normal text-gray-500">· account {{ $vendor->account_number }}</span>@endif</p>
                    @foreach ($vendor->contacts->whereIn('type', ['support', 'account_rep'])->take(2) as $contact)
                        <p>{{ $contact->typeLabel() }}:
                            {{ collect([$contact->name, $contact->mainPhone()])->filter()->join(' ') }}
                            @if ($email = $contact->mainEmail()) <a class="underline" href="mailto:{{ $email }}">{{ $email }}</a>@endif
                        </p>
                    @endforeach
                </div>
            @endif
        </section>
    @endif

    @if ($asset->isDisposed())
        <section class="rounded-lg border border-gray-200 bg-gray-50 p-4 text-sm dark:border-gray-800 dark:bg-gray-900/50">
            <p class="font-medium">{{ $asset->disposal_method?->label() }} on {{ $asset->disposed_at->local()->toFormattedDateString() }}</p>
            @if ($asset->disposalVendor)<p>Taken by <a href="{{ route('vendors.show', $asset->disposalVendor) }}" class="underline">{{ $asset->disposalVendor->name }}</a></p>@endif
            @if ($asset->disposal_reference)<p>Reference: {{ $asset->disposal_reference }}</p>@endif
            <p>
                Drive: {{ $asset->wipeLine() ?? 'no sanitization recorded' }}
            </p>
        </section>
    @elseif ($asset->data_sanitized_at)
        <section class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900/60 dark:bg-amber-900/20 dark:text-amber-200">
            <p class="font-medium">Drive {{ $asset->wipeLine() }}. Ready for disposal.</p>
        </section>
    @endif

    <x-docs.mentioned-in :names="[$asset->asset_tag]" />
    <x-changes.touching :subject="$asset" />
    <x-links.on-record :subject="$asset" />

    <div class="grid gap-6 lg:grid-cols-3 [&>*]:min-w-0">
        <div class="space-y-6 lg:col-span-2">
            <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
                <h2 class="text-base font-semibold text-gray-900 dark:text-gray-100">Details</h2>
                <div class="mt-2 divide-y divide-gray-100 dark:divide-gray-700/60">
                    @foreach (['What it is' => $details, 'Where it is' => $where, 'MAC addresses' => $macRows, 'Specifications' => $specs, 'Purchase and warranty' => $purchase, 'Your fields' => $custom] as $group => $items)
                        @php($addsMac = $group === 'MAC addresses' && $this->addMacAddressAction->isVisible())
                        @continue($items === [] && ! $addsMac)
                        <div class="py-4 first:pt-2 last:pb-0">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-400 dark:text-gray-500">{{ $group }}</h3>
                                @if ($addsMac)
                                    {{ $this->addMacAddressAction }}
                                @endif
                            </div>
                            @if ($items === [])
                                <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">None yet.</p>
                            @endif
                            <dl class="mt-3 grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
                                @foreach ($items as $item)
                                    <div class="min-w-0">
                                        <dt class="text-xs text-gray-500 dark:text-gray-400">{{ $item['label'] }}</dt>
                                        @if ($item['actions'] ?? null)
                                            <dd class="mt-0.5 flex items-center gap-1 text-[0.9375rem] font-medium text-gray-900 dark:text-gray-50"><span class="min-w-0 break-words">{{ $item['value'] }}</span>{{ $item['actions'] }}</dd>
                                        @else
                                            <dd class="mt-0.5 break-words text-[0.9375rem] font-medium text-gray-900 dark:text-gray-50">{{ $item['value'] }}</dd>
                                        @endif
                                        @if ($item['detail'] ?? null)
                                            <dd class="mt-0.5 break-words text-sm text-gray-600 dark:text-gray-300">{{ $item['detail'] }}</dd>
                                        @endif
                                        @if ($item['origin'])
                                            <dd class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ $item['origin'] }}</dd>
                                        @endif
                                    </div>
                                @endforeach
                            </dl>
                        </div>
                    @endforeach
                </div>
                @if ($asset->notes && $tenant->showsAssetField('notes'))
                    <p class="mt-4 whitespace-pre-line border-t border-gray-100 pt-4 text-sm dark:border-gray-800">{{ $asset->notes }}</p>
                    @if ($origins['notes'] ?? null)
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $origins['notes'] }}</p>
                    @endif
                @endif
            </section>

            @if ($tenant->hasFeature(\App\Features\Feature::Network) && auth()->user()->can('network.view'))
                <livewire:network.equipment-network :asset="$asset" :key="'network-'.$asset->public_id" />
            @endif

            @if ($asset->isHost() && auth()->user()->can('network.view'))
                <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <h2 class="text-base font-semibold text-gray-900 dark:text-gray-100">Virtual machines</h2>
                        <p class="text-sm text-gray-600 dark:text-gray-400">{{ \App\Assets\TypeSpecs::display('hypervisor', $asset->hypervisor()) }} ·
                            @if ($asset->cluster)<a href="{{ route('network.clusters.show', $asset->cluster) }}" class="hover:underline">{{ $asset->cluster->name }}</a>@else standalone host @endif
                        </p>
                    </div>
                    @include('livewire.network.partials.machine-list', [
                        'machines' => $asset->virtualMachines()->with(['addresses', 'host'])->orderByRaw("status = 'decommissioned'")->orderBy('name')->get(),
                        'empty' => $asset->cluster ? 'None of '.$asset->cluster->name.'\'s virtual machines runs on it now.' : 'No virtual machines on it yet.',
                        'showHost' => false,
                    ])
                </section>
            @endif

            <livewire:vault.subject-secrets :subject="$asset" :key="'secrets-'.$asset->public_id" />
            <livewire:vault.device-configs :asset="$asset" :key="'configs-'.$asset->public_id" />

            @if ($tenant->hasFeature(\App\Features\Feature::Licenses) && auth()->user()->can('licenses.view'))
                <livewire:licenses.subject-seats :subject="$asset" :key="'seats-'.$asset->public_id" />
            @endif

            @if ($tenant->hasFeature(\App\Features\Feature::Checklists) && auth()->user()->can('checklists.view'))
                <livewire:checklists.subject-checklists :subject="$asset" :key="'checklists-'.$asset->public_id" />
            @endif
            @foreach ($sections as $section)
                @livewire($section->component, ['subject' => $asset], key('section-'.$section->component.'-'.$asset->public_id))
            @endforeach
        </div>

        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800" data-shot="history">
            <h2 class="text-base font-semibold text-gray-900 dark:text-gray-100">History</h2>
            <ol class="mt-4 space-y-4">
                @foreach ($timeline as $event)
                    <li class="border-l-2 pl-3 {{ $event['kind'] === 'custody' ? 'border-blue-400' : 'border-gray-200 dark:border-gray-700' }}">
                        <p class="text-sm">{{ $event['title'] }}</p>
                        @if ($event['detail'])
                            <p class="text-sm text-gray-600 dark:text-gray-400">{{ $event['detail'] }}</p>
                        @endif
                        @foreach ($event['lines'] ?? [] as $line)
                            <p class="text-sm text-gray-600 dark:text-gray-400">{{ $line }}</p>
                        @endforeach
                        <p class="text-xs text-gray-500">{{ $event['at']->local()->toDayDateTimeString() }}@if ($event['by']) · {{ $event['by'] }}@endif</p>
                    </li>
                @endforeach
            </ol>
        </section>
    </div>

    <x-filament-actions::modals />
</div>
