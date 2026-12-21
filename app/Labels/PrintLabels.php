<?php

namespace App\Labels;

use App\Auth\Actor;
use App\Features\Feature;
use App\Filament\Action;
use App\Models\Asset;
use App\Models\LabelTemplate;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Component;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Printing labels: one file for one label or a batch, which marks each label printed. Equipment without a tag has no
 * label.
 */
final class PrintLabels
{
    public function __construct(private readonly LabelRenderer $renderer) {}

    /** Printing marks labels printed, so it is for people who add or hand out equipment. */
    public static function allowed(): bool
    {
        return auth()->user()?->can('assets.create') || auth()->user()?->can('assets.assign');
    }

    /** The check every write here makes. A null actor is the system. */
    private static function authorize(?Actor $actor): void
    {
        if ($actor !== null && ! $actor->can('assets.create') && ! $actor->can('assets.assign')) {
            throw new AuthorizationException('You do not have permission to do that.');
        }
    }

    /** Equipment with a tag whose label has never been printed. */
    public static function unprinted(): Builder
    {
        return Asset::query()->active()->whereNotNull('asset_tag')->where('asset_tag', '!=', '')->whereNull('label_printed_at');
    }

    /** @param  Collection<int, Asset>  $assets */
    public function download(?Actor $actor, Collection $assets, LabelTemplate $template, string $format): StreamedResponse
    {
        self::authorize($actor);
        $assets = EloquentCollection::make($assets->filter(fn (Asset $asset) => filled($asset->asset_tag))->sortBy('asset_tag')->values())->load(['type', 'manufacturer']);
        $zpl = $format === 'zpl';
        $body = $zpl ? $this->renderer->zpl($assets, $template) : $this->renderer->pdf($assets, $template);
        Asset::withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->whereKey($assets->modelKeys())->update(['label_printed_at' => now()]);

        $name = 'labels-'.($assets->count() === 1 ? $assets->first()->asset_tag : now()->local()->format('Y-m-d-His')).($zpl ? '.zpl' : '.pdf');

        return response()->streamDownload(fn () => print ($body), $name, ['Content-Type' => $zpl ? 'text/plain; charset=utf-8' : 'application/pdf']);
    }

    /** Puts one label back with the unprinted ones, for a damaged or lost label. Not audited, as printing is not. */
    public function printAgainLater(?Actor $actor, Asset $asset): void
    {
        self::authorize($actor);

        $asset->forceFill(['label_printed_at' => null])->saveQuietly();
    }

    /** @return list<Component> */
    public static function fields(): array
    {
        $templates = app(Tenancy::class)->tenant()->hasFeature(Feature::LabelTemplates) ? LabelTemplate::orderByDesc('is_default')->orderBy('name')->get() : collect();

        return array_values(array_filter([
            $templates->isNotEmpty() ? Select::make('template')->label('Template')->required()->selectablePlaceholder(false)
                ->options($templates->mapWithKeys(fn (LabelTemplate $t) => [$t->public_id => $t->name.' ('.$t->sizeLabel().')']))
                ->default($templates->first()->public_id) : null,
            Radio::make('format')->label('File')->required()->default('pdf')->options([
                'pdf' => 'PDF, for any printer: print at actual size',
                'zpl' => 'ZPL, for Zebra printers: send the file to the printer',
            ]),
        ]));
    }

    public static function template(?string $publicId): LabelTemplate
    {
        return $publicId && app(Tenancy::class)->tenant()->hasFeature(Feature::LabelTemplates)
            ? LabelTemplate::where('public_id', $publicId)->first() ?? LabelTemplate::default()
            : LabelTemplate::default();
    }

    /** Equipment list: every label not printed yet, in one file. */
    public static function unprintedAction(): Action
    {
        return Action::make('printUnprinted')->color('gray')
            ->label(fn () => 'Print unprinted labels ('.number_format(self::unprinted()->count()).')')
            ->visible(fn () => self::allowed() && self::unprinted()->exists())
            ->modalDescription('One file with a label for each piece of equipment whose label has not been printed. They are marked printed.')
            ->schema(fn () => self::fields())
            ->modalSubmitActionLabel('Print')
            ->action(fn (array $data, PrintLabels $print) => $print->download(auth()->user(), self::unprinted()->get(), self::template($data['template'] ?? null), $data['format']));
    }

    /** Equipment list: labels for the selected equipment. */
    public static function bulkAction(): BulkAction
    {
        return BulkAction::make('printLabels')->label('Print labels')->icon('heroicon-o-printer')
            ->visible(fn () => self::allowed())
            ->schema(fn () => self::fields())
            ->modalSubmitActionLabel('Print')
            ->action(fn (Collection $assets, array $data, PrintLabels $print) => $print->download(auth()->user(), $assets, self::template($data['template'] ?? null), $data['format']))
            ->deselectRecordsAfterCompletion();
    }

    /** An equipment page: its own label. */
    public static function oneAction(callable $asset): Action
    {
        return Action::make('printLabel')->label('Print label')->color('gray')
            ->visible(fn () => self::allowed() && filled($asset()->asset_tag))
            ->schema(fn () => self::fields())
            ->modalSubmitActionLabel('Print')
            ->action(fn (array $data, PrintLabels $print) => $print->download(auth()->user(), collect([$asset()]), self::template($data['template'] ?? null), $data['format']));
    }
}
