<?php

namespace App\Livewire\Concerns;

use App\Admin\Packages as PackageWrites;
use App\Auth\PlatformStaff;
use App\Filament\Action;
use App\Models\PackageSetting;
use App\Models\User;
use App\Modules\Contracts\Module;
use App\Modules\ModuleRegistry;
use App\Modules\Setting;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

/**
 * The installed packages table, with Enable, Disable and a Settings form built from each package's manifest, for the
 * admin site's Packages page and a self-hosted company's Settings. A package that is always on has no Enable or Disable. Every write goes through App\Admin\Packages as the
 * page's actor. Rows are keyed by the package's key, never an integer. The rows are an array, which Filament caches for
 * the request once an action resolves its record, so Enable and Disable flush it to redraw the row they changed.
 */
trait ManagesPackages
{
    /** Who the writes are made as: the platform admin, or the company user. */
    abstract protected function actor(): PlatformStaff|User;

    /** What disabling a package stops, for its confirmation. */
    abstract protected function disableWarning(): string;

    /** Where a package's settings apply, under the Settings form's heading. */
    abstract protected function settingsReach(): string;

    /** The page's table(): a trait method named table() would collide with InteractsWithPublicIdTable's. */
    protected function packagesTable(Table $table): Table
    {
        return $table
            ->records(fn () => $this->packages())
            ->columns([
                TextColumn::make('label')->label('Package')->description(fn (array $record) => $record['key']),
                // Below md only the package, its status and the actions fit in 375 pixels.
                TextColumn::make('version')->placeholder('Unknown')->visibleFrom('md'),
                TextColumn::make('capabilities')->badge()->color('gray')->placeholder('None')->visibleFrom('md'),
                TextColumn::make('status')->badge()
                    ->color(fn (string $state) => $state === 'Disabled' ? 'gray' : 'success'),
            ])
            ->recordActions([
                Action::make('enable')->label('Enable')->icon('heroicon-o-check-circle')->iconButton()
                    ->hidden(fn (array $record) => $record['enabled'] || $record['always_on'])
                    ->action(function (array $record, PackageWrites $packages) {
                        $packages->enable($this->actor(), $record['key']);
                        $this->flushCachedTableRecords();
                        Notification::make()->title("{$record['label']} is enabled")->success()->send();
                    }),
                Action::make('disable')->label('Disable')->icon('heroicon-o-no-symbol')->iconButton()->color('danger')
                    ->visible(fn (array $record) => $record['enabled'] && ! $record['always_on'])
                    ->requiresConfirmation()
                    ->modalHeading(fn (array $record) => "Disable {$record['label']}?")
                    ->modalDescription(fn () => $this->disableWarning())
                    ->modalSubmitActionLabel('Disable')
                    ->action(function (array $record, PackageWrites $packages) {
                        $packages->disable($this->actor(), $record['key']);
                        $this->flushCachedTableRecords();
                        Notification::make()->title("{$record['label']} is disabled")->success()->send();
                    }),
                Action::make('settings')->label('Settings')->icon('heroicon-o-cog-6-tooth')->iconButton()->color('gray')
                    ->visible(fn (array $record) => $this->manifest($record['key']) !== [])
                    ->modalHeading(fn (array $record) => "{$record['label']} settings")
                    ->modalDescription(fn () => $this->settingsReach())
                    ->modalSubmitActionLabel('Save')
                    ->fillForm(fn (array $record) => $this->values($record['key']))
                    ->schema(fn (array $record) => $this->fields($record['key']))
                    ->action(function (array $record, array $data, PackageWrites $packages) {
                        try {
                            $packages->saveSettings($this->actor(), $record['key'], $data);
                        } catch (ValidationException $e) {
                            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn (array $messages, string $field) => ["mountedActions.0.data.{$field}" => $messages])->all());
                        }
                        Notification::make()->title('Saved')->success()->send();
                    }),
            ])
            ->emptyStateHeading('No packages installed');
    }

    /** @return array<string, array{key: string, label: string, version: string|null, capabilities: list<string>, enabled: bool, always_on: bool, status: string}> */
    private function packages(): array
    {
        $registry = app(ModuleRegistry::class);

        return collect($registry->all())->map(fn (Module $module, string $key) => [
            'key' => $key,
            'label' => $module->label(),
            'version' => $registry->version($key),
            'capabilities' => $module->capabilities(),
            'enabled' => $enabled = $registry->enabled($key),
            'always_on' => $alwaysOn = $registry->alwaysOn($key),
            'status' => $alwaysOn ? 'Always on' : ($enabled ? 'Enabled' : 'Disabled'),
        ])->all();
    }

    /** @return list<Setting> */
    private function manifest(string $key): array
    {
        return app(ModuleRegistry::class)->get($key)->settings();
    }

    /**
     * The saved values the form shows: a sensitive one never, so it is never in the page or the component's state.
     *
     * @return array<string, string|null>
     */
    private function values(string $key): array
    {
        return collect($this->manifest($key))->mapWithKeys(fn (Setting $setting) => [
            $setting->key => $setting->sensitive ? null : app(ModuleRegistry::class)->setting($key, $setting->key),
        ])->all();
    }

    /** @return list<TextInput> */
    private function fields(string $key): array
    {
        return array_map(function (Setting $setting) use ($key) {
            $field = TextInput::make($setting->key)->label($setting->label)->maxLength(2000);
            if (! $setting->sensitive) {
                return $field;
            }

            $saved = PackageSetting::where('package', $key)->where('key', $setting->key)->whereNotNull('value')->exists();

            return $field->password()->autocomplete('new-password')
                ->placeholder($saved ? '••••••••' : null)
                ->helperText($saved ? 'Saved and hidden. Leave blank to keep it.' : 'Stored encrypted and never shown again.');
        }, $this->manifest($key));
    }
}
