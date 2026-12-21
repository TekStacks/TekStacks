<?php

namespace App\Livewire\Files;

use App\Features\Feature;
use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Files\StorageQuota;
use App\Models\File;
use App\Tenancy\Tenancy;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The current client's files and snippets. Needs files.view. */
#[Layout('layouts::tenant')]
#[Title('Files')]
class FileIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    private const DOCUMENT_ICON = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%239ca3af' stroke-width='1.5'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' d='M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z'/%3E%3C/svg%3E";

    public function table(Table $table): Table
    {
        $canManage = fn () => auth()->user()->can('files.manage') && ! app(Tenancy::class)->viewingAllOrganizations();

        return $table
            ->query(File::query()->with('updatedBy'))
            ->defaultSort('updated_at', 'desc')
            ->recordUrl(fn (File $file) => route('files.show', $file))
            ->description(fn () => $this->usage())
            ->columns([
                // An image's thumbnail, or a plain document icon (Heroicons document-text) so every row lines up.
                ImageColumn::make('preview')->label('')->state(fn (File $file) => $file->isImage() ? route('files.image', ['file' => $file, 'thumb' => 1]) : self::DOCUMENT_ICON)
                    ->imageSize(40)->square()->grow(false)->width('4rem')
                    ->extraImgAttributes(['class' => 'rounded bg-gray-100 object-contain p-0.5 dark:bg-gray-700', 'loading' => 'lazy']),
                TextColumn::make('name')->searchable()->sortable()->weight('medium')
                    ->description(fn (File $file) => $file->description ? str($file->description)->limit(80) : null),
                TextColumn::make('kind')->badge()->formatStateUsing(fn (string $state) => $state === File::SNIPPET ? 'Snippet' : 'Upload')
                    ->color(fn (string $state) => $state === File::SNIPPET ? 'info' : 'gray'),
                TextColumn::make('size')->sortable()->formatStateUsing(fn (int $state) => StorageQuota::human($state)),
                TextColumn::make('updated_at')->label('Updated')->since()->sortable()
                    ->description(fn (File $file) => $file->updatedBy?->name),
            ])
            ->filters([
                SelectFilter::make('show')->label('Show')->default('current')
                    ->options(['current' => 'Current', 'archived' => 'Archived', 'deleted' => 'Deleted'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? 'current') {
                        'archived' => $query->whereNotNull('archived_at')->whereNull('content_deleted_at'),
                        'deleted' => $query->whereNotNull('content_deleted_at'),
                        default => $query->whereNull('archived_at'),
                    }),
            ])
            ->headerActions([
                Action::make('snippet')->label('New snippet')->color('gray')->visible($canManage)->url(fn () => route('files.snippets.create')),
            ])
            ->emptyStateHeading('No files yet')
            ->emptyStateDescription('Upload scripts, configs and exports, or write a snippet to share.');
    }

    /** "1.2 GB of 10 GB used" for the plan's platform storage. */
    private function usage(): ?string
    {
        $tenant = app(Tenancy::class)->tenant();
        $quota = app(StorageQuota::class);
        $limit = $quota->limitBytes($tenant);

        return StorageQuota::human($quota->usedBytes($tenant)).($limit === null ? ' used' : ' of '.StorageQuota::human($limit).' used')
            .($tenant->hasFeature(Feature::OwnStorage) ? '. Files in your own storage do not count.' : '.');
    }

    public function render(): View
    {
        return view('livewire.files.index');
    }
}
