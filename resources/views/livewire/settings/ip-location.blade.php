<div class="space-y-6">
    <x-heading title="IP location">
        <p>With your company's own MaxMind GeoLite2 account, IP lookup also shows roughly where an address is: its city, region, country and time zone. A GeoLite2 account is free from MaxMind. Enter its account ID and a license key made for it.</p>
        <p>The license key is stored encrypted and never shown again; leave it blank to keep it. Without a key, IP lookup works as before and shows no location.</p>
    </x-heading>

    <form wire:submit="save" x-on:submit="document.getElementById('form.account_id')?.focus()" class="space-y-6 rounded-xl bg-white p-5 shadow-xs dark:bg-gray-800">
        {{ $this->form }}
        <div class="flex flex-wrap justify-end gap-2">
            {{ $this->removeAction }}
            <x-filament::button type="submit" wire:loading.attr="disabled">Save</x-filament::button>
        </div>
    </form>

    <x-filament-actions::modals />
</div>
