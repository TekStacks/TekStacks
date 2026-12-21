<div class="space-y-6">
    <x-heading title="Packages">
        <p>The packages installed with TekStacks. Enabling one turns its features on; disabling it turns them off and keeps its settings for when it is enabled again.</p>
        <p>A package's settings come from the package itself. Secrets such as API keys are stored encrypted and never shown again.</p>
    </x-heading>

    {{ $this->table }}

    <x-filament-actions::modals />
</div>
