<?php

namespace App\Livewire\Settings;

use App\Filament\Action;
use App\Files\FileStorage;
use App\Files\OwnStorage;
use App\Files\StorageProviders;
use App\Models\FileVersion;
use App\Models\StorageConnection;
use App\Tenancy\Tenancy;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Connecting the company's own S3 compatible bucket for file uploads.
 * Saved only after TekStacks writes, reads and deletes a test file there. Needs settings.manage and
 * the OwnStorage plan feature.
 */
#[Layout('layouts::tenant')]
#[Title('Storage')]
class StorageSettings extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** The service whose setup page is open (StorageProviders); null shows the choice. */
    #[Url]
    public ?string $provider = null;

    public function mount(): void
    {
        $connection = $this->connection();
        if (! StorageProviders::exists($this->provider)) {
            $this->provider = $connection?->provider;
        }
        $this->fillForm();
    }

    public function choose(?string $provider): void
    {
        $this->provider = StorageProviders::exists($provider) ? $provider : null;
        $this->fillForm();
    }

    private function fillForm(): void
    {
        if (! $this->provider) {
            return;
        }

        $connection = $this->connection();
        $same = $connection && $connection->provider === $this->provider;
        $this->form->fill($same
            ? [...StorageProviders::inputFor($this->provider, (string) $connection->endpoint, (string) $connection->region, (bool) $connection->path_style), ...$connection->only(['bucket', 'prefix'])]
            : ['region' => $this->provider === StorageProviders::CUSTOM ? 'auto' : null, 'path_style' => false]);
    }

    private function connection(): ?StorageConnection
    {
        return app(FileStorage::class)->connection(app(Tenancy::class)->tenant());
    }

    public function form(Schema $schema): Schema
    {
        $existing = $this->connection()?->provider === $this->provider;
        $provider = $this->provider ?? StorageProviders::CUSTOM;
        $regions = StorageProviders::regions($provider);

        $where = match ($provider) {
            'aws' => [TextInput::make('bucket')->live(onBlur: true)->label('Bucket name')->required()->maxLength(255), Select::make('region')->label('Region')->options($regions)->required()->searchable()],
            'r2' => [TextInput::make('bucket')->live(onBlur: true)->label('Bucket name')->required()->maxLength(255),
                TextInput::make('account_id')->label('Account ID')->required()->regex('/^[a-f0-9]{32}$/i')->helperText('32 letters and numbers, on the R2 overview page.')],
            'b2' => [TextInput::make('bucket')->live(onBlur: true)->label('Bucket name')->required()->maxLength(255),
                TextInput::make('region')->label('Region')->required()->regex('/^[a-z]{2}-[a-z]+-\d{3}$/i')->placeholder('us-west-004')
                    ->helperText('The middle of the bucket\'s endpoint: s3.us-west-004.backblazeb2.com is us-west-004.')],
            'wasabi', 'spaces', 'hetzner', 'ovh' => [TextInput::make('bucket')->live(onBlur: true)->label($provider === 'spaces' ? 'Space name' : 'Bucket name')->required()->maxLength(255),
                Select::make('region')->label($provider === 'hetzner' ? 'Location' : 'Region')->options($regions)->required()],
            default => [TextInput::make('endpoint')->label('Endpoint')->required()->url()->maxLength(255)->placeholder('https://storage.example.com')->columnSpanFull(),
                TextInput::make('bucket')->live(onBlur: true)->label('Bucket name')->required()->maxLength(255), TextInput::make('region')->required()->maxLength(50)->helperText('auto if the service has no regions.'),
                Toggle::make('path_style')->label('Path style addresses')->helperText('Needed by MinIO and some others.')->columnSpanFull()],
        };

        [$keyLabel, $secretLabel] = match ($provider) {
            'b2' => ['keyID', 'applicationKey'],
            'spaces' => ['Access key', 'Secret key'],
            default => ['Access key ID', 'Secret access key'],
        };

        return $schema->statePath('data')->components([
            Section::make(StorageProviders::name($provider))->description('Copy these from your '.StorageProviders::name($provider).' account. Step by step help is under the form.')->schema([
                Grid::make(2)->schema([...$where,
                    TextInput::make('prefix')->label('Folder')->maxLength(255)->placeholder('Optional, such as tekstacks')->helperText('Keeps TekStacks files in one folder of the bucket.')]),
                Grid::make(2)->schema([
                    TextInput::make('access_key')->label($keyLabel)->required(! $existing)->password()->revealable()
                        ->placeholder($existing ? 'Unchanged' : null)->maxLength(255),
                    TextInput::make('secret_key')->label($secretLabel)->required(! $existing)->password()->revealable()
                        ->placeholder($existing ? 'Unchanged' : null)->maxLength(255),
                ]),
            ]),
        ]);
    }

    public function save(OwnStorage $own): void
    {
        abort_unless(auth()->user()->can('settings.manage') && StorageProviders::exists($this->provider), 403);
        $data = $this->form->getState();

        try {
            $own->connect(auth()->user(), $this->provider, $data);
        } catch (ValidationException $e) {
            $errors = $e->errors();
            if (isset($errors['keys']) || isset($errors['bucket'])) {
                Notification::make()->title('Not saved')->body($errors['keys'][0] ?? $errors['bucket'][0])->danger()->persistent(! isset($errors['keys']))->send();

                return;
            }
            throw ValidationException::withMessages(collect($errors)->mapWithKeys(fn ($m, $k) => ["data.{$k}" => $m])->all());
        }

        $this->fillForm();
        Notification::make()->title('Connected')->body('New uploads go to your bucket.')->success()->send();
    }

    public function toggle(OwnStorage $own): void
    {
        abort_unless(auth()->user()->can('settings.manage'), 403);
        $connection = $this->connection() ?? abort(404);
        $own->turn(auth()->user(), $connection, ! $connection->is_enabled);

        Notification::make()->title($connection->is_enabled ? 'New uploads go to your bucket' : 'New uploads go to TekStacks storage')->success()->send();
    }

    public function removeAction(): Action
    {
        return Action::make('remove')->label('Remove')->color('danger')->outlined()
            ->visible(fn () => auth()->user()->can('settings.manage') && $this->connection() !== null && $this->filesInBucket() === 0)
            ->requiresConfirmation()
            ->modalHeading('Remove this connection?')
            ->modalDescription('The keys are deleted from TekStacks. Nothing in the bucket is touched.')
            ->modalSubmitActionLabel('Remove')
            ->action(function (OwnStorage $own) {
                if ($connection = $this->connection()) {
                    $own->remove(auth()->user(), $connection);
                }
                $this->provider = null;
                Notification::make()->title('Removed')->success()->send();
            });
    }

    private function filesInBucket(): int
    {
        return FileVersion::where('storage', FileStorage::OWN)->count();
    }

    public function render(): View
    {
        return view('livewire.settings.storage', ['connection' => $this->connection(), 'inBucket' => $this->filesInBucket(), 'providers' => StorageProviders::all()]);
    }
}
