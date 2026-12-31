@php($canSeeEquipment = auth()->user()->can('assets.view'))
<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('network.circuits') }}" class="text-sm text-gray-600 hover:underline dark:text-gray-400">Circuits</a>
            <h1 class="mt-1 text-2xl md:text-3xl text-gray-800 dark:text-gray-100 font-bold">{{ $circuit->label() }}</h1>
            <p class="mt-2 flex flex-wrap items-center gap-2 text-sm text-gray-600 dark:text-gray-400">
                <x-filament::badge :color="$circuit->statusColor()">{{ $circuit->statusLabel() }}</x-filament::badge>
                <span>{{ $circuit->endName('a') }} to {{ $circuit->endName('z') }}</span>
                @if ($circuit->speed)<span>· {{ $circuit->speed }}</span>@endif
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            {{ $this->editAction }}
            {{ $this->deleteAction }}
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800 lg:col-span-2">
            <x-heading :level="2" :title="$circuit->kindLabel()" flush />
            @if ($explained = \App\Models\Circuit::EXPLAINED[$circuit->kind] ?? null)
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">{{ $explained }}</p>
            @endif
            <div class="mt-3 grid gap-6 sm:grid-cols-2">
                @foreach ($circuit->shownEnds() as $end => $title)
                    @php($asset = $end === 'a' ? $circuit->aAsset : $circuit->zAsset)
                    <div>
                        <p class="text-xs text-gray-500">{{ $title }}</p>
                        <p class="font-medium text-gray-800 dark:text-gray-100">{{ $circuit->endLocation($end)?->name ?? 'Not recorded' }}</p>
                        @if ($asset)
                            <p class="text-sm">Lands on
                                @if ($canSeeEquipment)
                                    <a href="{{ route('assets.show', $asset) }}" class="font-medium hover:underline">{{ trim($asset->asset_tag.' '.($asset->name ?: $asset->model)) }}</a>
                                @else
                                    {{ trim($asset->asset_tag.' '.($asset->name ?: $asset->model)) }}
                                @endif
                            </p>
                        @endif
                    </div>
                @endforeach
                @if ($circuit->privateNetwork)
                    <div>
                        <p class="text-xs text-gray-500">Private network</p>
                        <p class="font-medium text-gray-800 dark:text-gray-100"><a href="{{ route('network.private-networks', ['tableSearch' => $circuit->privateNetwork->name]) }}" class="hover:underline">{{ $circuit->privateNetwork->name }}</a></p>
                    </div>
                @endif
                @if ($circuit->kind === 'internet')
                    <div>
                        <p class="text-xs text-gray-500">Internet service</p>
                        <p class="font-medium text-gray-800 dark:text-gray-100">{{ $circuit->internetServiceLabel() ?? 'Not recorded' }}</p>
                    </div>
                @endif
            </div>
            @if ($circuit->upstream)
                <p class="mt-5 text-sm">Reaches the internet through <a href="{{ route('network.circuits.show', $circuit->upstream) }}" class="font-medium hover:underline">{{ $circuit->upstream->label() }}</a>@if ($location = $circuit->upstream->endLocation('a')) at {{ $location->name }}@endif.</p>
            @endif
            @if ($circuit->downstream->isNotEmpty())
                <p class="mt-5 text-sm">Carries the internet for
                    @foreach ($circuit->downstream as $other)
                        <a href="{{ route('network.circuits.show', $other) }}" class="font-medium hover:underline" wire:key="downstream-{{ $other->public_id }}">{{ $other->endLocation('a')?->name ?? $other->label() }}</a>{{ $loop->last ? '.' : ',' }}
                    @endforeach
                </p>
            @endif
            @if ($circuit->replaces)
                <p class="mt-5 text-sm">Replaces <a href="{{ route('network.circuits.show', $circuit->replaces) }}" class="font-medium hover:underline">{{ $circuit->replaces->label() }}</a> ({{ $circuit->replaces->statusInWords() }}).</p>
            @endif
            @if ($circuit->replacedBy->isNotEmpty())
                <p class="mt-5 text-sm">Replaced by
                    @foreach ($circuit->replacedBy as $other)
                        <a href="{{ route('network.circuits.show', $other) }}" class="font-medium hover:underline" wire:key="replaced-by-{{ $other->public_id }}">{{ $other->label() }}</a> ({{ $other->statusInWords() }}){{ $loop->last ? '.' : ',' }}
                    @endforeach
                </p>
            @endif
            @if (filled($circuit->notes))
                <p class="mt-5 whitespace-pre-line text-sm">{{ $circuit->notes }}</p>
            @endif
        </section>

        <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
            <x-heading :level="2" title="Provider" flush />
            <dl class="mt-3 space-y-3 text-sm">
                <div><dt class="text-xs text-gray-500">Provider</dt><dd class="text-gray-800 dark:text-gray-100">@if ($circuit->vendor && $canSeeEquipment)<a href="{{ route('vendors.show', $circuit->vendor) }}" class="hover:underline">{{ $circuit->vendor->name }}</a>@else{{ $circuit->providerName() ?? 'Not recorded' }}@endif</dd></div>
                @if ($circuit->kind !== 'cellular' || $circuit->circuit_id)
                    <div><dt class="text-xs text-gray-500">Circuit ID</dt><dd class="font-mono text-gray-800 dark:text-gray-100">{{ $circuit->circuit_id ?? 'Not recorded' }}</dd></div>
                @endif
                @if ($circuit->secondary_circuit_id)<div><dt class="text-xs text-gray-500">Secondary circuit ID</dt><dd class="font-mono text-gray-800 dark:text-gray-100">{{ $circuit->secondary_circuit_id }}</dd></div>@endif
                @if ($circuit->kind === 'cellular' || $circuit->line_number || $circuit->imei || $circuit->sim_iccid)
                    <div><dt class="text-xs text-gray-500">Line</dt><dd class="text-gray-800 dark:text-gray-100">{{ $circuit->line_number ?? 'Not recorded' }}</dd></div>
                    <div><dt class="text-xs text-gray-500">IMEI</dt><dd class="font-mono text-gray-800 dark:text-gray-100">{{ $circuit->imei ?? 'Not recorded' }}</dd></div>
                    <div><dt class="text-xs text-gray-500">SIM</dt><dd class="font-mono text-gray-800 dark:text-gray-100">{{ $circuit->sim_iccid ?? 'Not recorded' }}</dd></div>
                @endif
                @unless ($circuit->owned)
                    <div><dt class="text-xs text-gray-500">Support</dt><dd class="text-gray-800 dark:text-gray-100">
                        @if ($phone = $circuit->supportPhone())<a href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}" class="hover:underline">{{ $phone }}</a>@else Not recorded @endif
                    </dd></div>
                    <div><dt class="text-xs text-gray-500">Account number</dt><dd class="text-gray-800 dark:text-gray-100">{{ $circuit->account_number ?? $circuit->vendor?->account_number ?? 'Not recorded' }}</dd></div>
                    @if ($circuit->billing_account_number)<div><dt class="text-xs text-gray-500">Billing account number</dt><dd class="text-gray-800 dark:text-gray-100">{{ $circuit->billing_account_number }}</dd></div>@endif
                    @if ($circuit->internal_account_number)<div><dt class="text-xs text-gray-500">Internal account number</dt><dd class="text-gray-800 dark:text-gray-100">{{ $circuit->internal_account_number }}</dd></div>@endif
                    <div><dt class="text-xs text-gray-500">Monthly cost</dt><dd class="text-gray-800 dark:text-gray-100">{{ $circuit->monthly_cost !== null ? '$'.number_format((float) $circuit->monthly_cost, 2) : 'Not recorded' }}</dd></div>
                @endunless
                @if ($circuit->status === 'planned')
                    <div><dt class="text-xs text-gray-500">Planned install</dt><dd class="text-gray-800 dark:text-gray-100">{{ $circuit->planned_install_on?->toFormattedDateString() ?? 'Not recorded' }}</dd></div>
                @endif
                @if ($circuit->status !== 'planned' || $circuit->installed_on)
                    <div><dt class="text-xs text-gray-500">Installed</dt><dd class="text-gray-800 dark:text-gray-100">{{ $circuit->installed_on?->toFormattedDateString() ?? 'Not recorded' }}</dd></div>
                @endif
                @if ($circuit->status === 'disconnected')
                    <div><dt class="text-xs text-gray-500">Disconnected</dt><dd class="text-gray-800 dark:text-gray-100">{{ $circuit->disconnected_on?->toFormattedDateString() ?? 'Not recorded' }}</dd></div>
                @endif
            </dl>
        </section>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <section @class(['rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800', $circuit->owned ? 'lg:col-span-3' : 'lg:col-span-2'])>
            <x-heading :level="2" title="IP block" flush />
            @if ($subnet = $circuit->subnet)
                <p class="mt-3 text-sm">
                    <a href="{{ route('network.subnets.show', $subnet) }}" class="font-medium hover:underline"><span class="font-mono">{{ $subnet->network }}</span> {{ $subnet->name }}</a>
                    @if ($subnet->gateway)<span class="text-gray-600 dark:text-gray-400"> · gateway <span class="font-mono">{{ $subnet->gateway }}</span></span>@endif
                </p>
                @if ($subnet->addresses->isEmpty())
                    <p class="mt-2 text-sm text-gray-500">No addresses recorded in it yet.</p>
                @else
                    <ul class="mt-3 divide-y divide-gray-100 text-sm dark:divide-gray-700/60">
                        @foreach ($subnet->addresses as $ip)
                            <li class="flex flex-wrap items-baseline justify-between gap-2 py-2" wire:key="ip-{{ $ip->public_id }}">
                                <span class="font-mono text-gray-800 dark:text-gray-100">{{ $ip->address }}</span>
                                <span class="text-gray-600 dark:text-gray-400">
                                    @if ($ip->asset)
                                        @if ($canSeeEquipment)<a href="{{ route('assets.show', $ip->asset) }}" class="hover:underline">{{ $ip->asset->networkName() }}</a>@else{{ $ip->asset->networkName() }}@endif
                                    @elseif ($ip->virtualMachine)
                                        <a href="{{ route('network.vms.show', $ip->virtualMachine) }}" class="hover:underline">{{ $ip->virtualMachine->name }}</a>
                                    @else
                                        {{ $ip->holder ?? $ip->hostname ?? 'Not recorded' }}
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            @else
                <p class="mt-3 text-sm text-gray-500">No subnet named. Edit the circuit and pick the subnet that holds its public addresses to see the gateway and which address is on which equipment.</p>
            @endif
        </section>

        @unless ($circuit->owned)
            <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
                <x-heading :level="2" title="Provider contacts" flush />
                @if ($providerContacts->isEmpty())
                    <p class="mt-3 text-sm text-gray-500">No Support or Billing contact at {{ $circuit->vendor?->name ?? 'the provider' }}.@can('catalog.manage') Add them on the vendor.@endcan</p>
                @else
                    <ul class="mt-3 space-y-3 text-sm">
                        @foreach ($providerContacts as $contact)
                            <li wire:key="provider-contact-{{ $contact->public_id }}">
                                <p class="text-xs text-gray-500">{{ $contact->typeLabel() }}</p>
                                @if ($contact->name)<p class="font-medium text-gray-800 dark:text-gray-100">{{ $contact->name }}</p>@endif
                                @foreach ($contact->phones ?? [] as $phone)
                                    <p><a href="tel:{{ preg_replace('/[^0-9+]/', '', $phone['number']) }}" class="hover:underline">{{ $phone['number'] }}</a>@if (filled($phone['label'] ?? null)) <span class="text-gray-500">{{ strtolower($phone['label']) }}</span>@endif</p>
                                @endforeach
                                @foreach ($contact->emails ?? [] as $email)
                                    <p><a href="mailto:{{ $email['address'] }}" class="break-all hover:underline">{{ $email['address'] }}</a></p>
                                @endforeach
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endunless
    </div>

    <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <x-heading :level="2" title="Published services" flush />
            {{ $this->addServiceAction }}
        </div>
        @if ($circuit->publishedServices->isEmpty())
            <p class="mt-3 text-sm text-gray-500">Nothing recorded. Add what each public address fronts: the firewall itself, a NAT to an internal server, a VPN peer, with its ports.</p>
        @else
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-xs text-gray-500">
                        <tr>
                            <th class="py-2 pr-4 font-medium">Name</th>
                            <th class="py-2 pr-4 font-medium">External</th>
                            <th class="py-2 pr-4 font-medium">Type</th>
                            <th class="py-2 pr-4 font-medium">Ports</th>
                            <th class="py-2 pr-4 font-medium">Internal</th>
                            <th class="py-2"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                        @foreach ($circuit->publishedServices as $service)
                            <tr wire:key="service-{{ $service->public_id }}">
                                <td class="py-2 pr-4 text-gray-800 dark:text-gray-100">
                                    {{ $service->name }}
                                    @if (filled($service->notes))<p class="text-xs text-gray-500 whitespace-pre-line">{{ $service->notes }}</p>@endif
                                </td>
                                <td class="py-2 pr-4 font-mono text-gray-800 dark:text-gray-100">{{ $service->external_address ?? '' }}</td>
                                <td class="py-2 pr-4">{{ $service->kindLabel() }}</td>
                                <td class="py-2 pr-4">{{ $service->ports }}</td>
                                <td class="py-2 pr-4">
                                    <span class="font-mono">{{ $service->internal_address }}</span>
                                    @if ($service->asset)
                                        <span class="text-gray-600 dark:text-gray-400">@if ($canSeeEquipment)<a href="{{ route('assets.show', $service->asset) }}" class="hover:underline">{{ $service->asset->networkName() }}</a>@else{{ $service->asset->networkName() }}@endif</span>
                                    @endif
                                </td>
                                <td class="py-2 text-right whitespace-nowrap">
                                    {{ ($this->editServiceAction)(['service' => $service->public_id]) }}
                                    {{ ($this->deleteServiceAction)(['service' => $service->public_id]) }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @if ($files !== null)
        {{-- Taking a file off removes the row holding the focused button, so focus moves to the section. --}}
        <section aria-label="Files" tabindex="-1" class="rounded-xl bg-white p-6 shadow-xs focus:outline-none dark:bg-gray-800" x-data
            x-on:circuit-file-removed.window="setTimeout(() => $el.focus(), 100)">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <x-heading :level="2" title="Files" flush />
                @if ($canManageFiles)
                    <div class="flex flex-wrap items-center gap-2">
                        {{ $this->attachFileAction }}
                        <x-files.chunked-upload :circuit="$circuit" :primary="false" size="sm" />
                    </div>
                @endif
            </div>
            @if ($files->isEmpty())
                <p class="mt-3 text-sm text-gray-500">No files yet. A contract, an install order, a site sketch or a photo of the building entry can go here.</p>
            @else
                <ul class="mt-3 divide-y divide-gray-100 text-sm dark:divide-gray-700/60">
                    @foreach ($files as $file)
                        <li class="flex items-center gap-3 py-2" wire:key="file-{{ $file->public_id }}">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded bg-gray-100 dark:bg-gray-700">
                                @if ($file->isImage())
                                    <img src="{{ route('files.image', ['file' => $file, 'thumb' => 1]) }}" alt="" loading="lazy" class="h-full w-full object-cover">
                                @else
                                    <x-filament::icon icon="heroicon-o-document-text" class="h-6 w-6 text-gray-400" />
                                @endif
                            </span>
                            <div class="min-w-0 flex-1">
                                <a href="{{ route('files.show', $file) }}" class="font-medium break-words text-gray-800 hover:underline dark:text-gray-100">{{ $file->name }}</a>
                                <p class="text-xs text-gray-500">{{ \App\Files\StorageQuota::human($file->size) }} · updated {{ $file->updated_at->local()->toFormattedDateString() }}</p>
                            </div>
                            {{ ($this->removeFileAction)(['file' => $file->public_id]) }}
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    <livewire:vault.subject-secrets :subject="$circuit" :key="'secrets-'.$circuit->public_id" />
    <x-changes.touching :subject="$circuit" />

    <x-filament-actions::modals />
</div>
