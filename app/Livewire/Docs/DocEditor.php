<?php

namespace App\Livewire\Docs;

use App\Docs\Attachments;
use App\Docs\Markdown;
use App\Docs\SavePage;
use App\Docs\Templates;
use App\Filament\Action;
use App\Files\StorageQuota;
use App\Forms\Components\CrepeField;
use App\Models\DocAttachment;
use App\Models\DocFolder;
use App\Models\DocPage;
use App\Models\Organization;
use App\Tenancy\Tenancy;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/** Writing a documentation page, new or existing. Every save is a revision. Needs docs.manage. */
#[Layout('layouts::tenant')]
class DocEditor extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public ?DocPage $page = null;

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** The page as it will show, drawn by preview(): its title, the pages above it and the body. Set only there. */
    #[Locked]
    public string $previewHtml = '';

    #[Locked]
    public string $previewTitle = '';

    /** @var list<string> */
    #[Locked]
    public array $previewPath = [];

    public function mount(?DocPage $page = null): void
    {
        $this->page = $page?->exists ? $page : null;

        if ($this->page === null && app(Tenancy::class)->viewingAllOrganizations()) {
            Notification::make()->title('Pick a client in the switcher first')->warning()->send();
            $this->redirectRoute('docs.index');

            return;
        }

        $parent = $this->page?->parent_id ?? DocPage::active()->where('public_id', (string) request()->query('parent'))->value('id');
        // A page started from a folder lands in it; a subpage is in its top page's folder.
        $folder = $this->page
            ? $this->page->folder_id
            : ($parent ? DocPage::whereKey($parent)->value('folder_id') : DocFolder::where('public_id', (string) request()->query('folder'))->value('id'));

        $this->form->fill([
            'title' => $this->page?->title,
            'folder_id' => $folder,
            'parent_id' => $parent,
            'pinned' => $this->page?->pinned ?? false,
            'sort' => $this->page?->sort ?? 0,
            'body' => $this->page?->body,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Select::make('template')->label('Start from')->placeholder('A blank page')
                ->options(Templates::options())->live()->dehydrated(false)
                ->visible(fn () => $this->page === null)
                ->afterStateUpdated(function (?string $state, ?string $old, Get $get, Set $set) {
                    // Text that is still a starter as it came, or nothing, gives way at once; anything written is
                    // replaced only after the person confirms, and the choice waits until then.
                    if (Templates::untouched($get('body'))) {
                        $this->useTemplate($state);

                        return;
                    }
                    $set('template', $old);
                    $this->mountAction('switchTemplate', ['template' => $state]);
                }),
            Grid::make(6)->schema([
                TextInput::make('title')->required()->maxLength(255)->columnSpan(2)->autofocus($this->page === null),
                Select::make('folder_id')->label('Folder')->placeholder('Top level')->searchable()
                    ->options(fn () => DocFolder::options())->publicIds(DocFolder::class)
                    ->disabled(fn (Get $get) => filled($get('parent_id')))
                    ->helperText(fn (Get $get) => filled($get('parent_id')) ? 'In the folder of the page it is under.' : null),
                Select::make('parent_id')->label('Under')->placeholder('Top level')->searchable()->live()
                    ->options(fn () => $this->parentOptions())->publicIds(DocPage::class),
                Toggle::make('pinned')->label('Pinned')->live()->inline(false)->helperText('In Pinned, above the folders, for everyone.'),
                TextInput::make('sort')->label('Pinned order')->numeric()->integer()->minValue(0)->helperText('Lower comes first.')
                    ->visible(fn (Get $get) => (bool) $get('pinned')),
            ]),
            CrepeField::make('body')->label('Page text')->hiddenLabel()
                ->fileAttachmentsDisk('attachments')
                ->fileAttachmentsAcceptedFileTypes(DocAttachment::TYPES)
                ->fileAttachmentsMaxSize(fn () => min(DocAttachment::MAX_KB, app(StorageQuota::class)->largestFileKb(app(Tenancy::class)->tenant()) ?? DocAttachment::MAX_KB))
                ->saveUploadedFileAttachmentUsing(fn (TemporaryUploadedFile $file) => $this->storeAttachment($file))
                ->getFileAttachmentUrlUsing(fn (?string $file) => $file ? route('docs.attachments.show', $file, absolute: false) : null)
                ->helperText('Type / for a heading, table, checklist, code block or diagram. [[IT-00042]], [[Jane Doe]], [[West Branch]] or [[Another page]] links to that equipment, person, place or page. In Markdown source, Ctrl Shift K finds a record.'),
        ]);
    }

    /** Every active page that can hold this one, shown with its path. @return array<string, string> */
    private function parentOptions(): array
    {
        return DocPage::active()->with('parent')->orderBy('title')->get()
            ->reject(fn (DocPage $candidate) => $this->page !== null && $this->page->containsPage($candidate))
            ->mapWithKeys(fn (DocPage $p) => [$p->public_id => collect([...$p->ancestors(), $p])->pluck('title')->join(' / ')])
            ->sort()->all();
    }

    /** Keeps an upload on the private disk, under its company, and returns its public id for the link. */
    private function storeAttachment(TemporaryUploadedFile $file): string
    {
        return app(Attachments::class)->store(auth()->user(), $this->page, $file, auth()->user(), 'data.body')->public_id;
    }

    /**
     * Where this browser keeps the unsaved page, per company, person and client, and
     * for an existing page the page too, so a closed tab or an expired session loses nothing and nobody else's draft is
     * offered. An existing page's key names the page's own client, whichever client the switcher shows.
     */
    public function draftKey(): string
    {
        $tenancy = app(Tenancy::class);
        $key = 'tekstacks:doc-draft:'.$tenancy->tenant()->public_id.':'.auth()->user()->public_id.':';

        return $this->page === null
            ? $key.$tenancy->organization()->public_id
            : $key.Organization::query()->whereKey($this->page->organization_id)->value('public_id').':'.$this->page->public_id;
    }

    /** When the page was last saved, as the draft records it when editing begins. Null for a new page. */
    public function savedStamp(): ?string
    {
        return $this->page?->updated_at?->format('Y-m-d\TH:i:s.uP');
    }

    /** What the browser draft needs to know about the page as it is saved now. @return array<string, mixed> */
    public function draftConfig(): array
    {
        return [
            'key' => $this->draftKey(),
            'base' => $this->savedStamp(),
            'timezone' => app(Tenancy::class)->tenant()->timezone ?: 'UTC',
        ];
    }

    /** The page as it is saved now, to compare a draft with. @return array{title: ?string, body: ?string} */
    public function savedPage(): array
    {
        $page = $this->page?->fresh();

        return ['title' => $page?->title, 'body' => $page?->body];
    }

    /**
     * Puts a draft this browser kept back in the form. Anything that is not a page's field is ignored. A draft of an
     * existing page goes back only while the page has not been saved since the draft began; otherwise it is refused, so
     * newer text is never replaced without the person seeing both.
     *
     * @param  array<string, mixed>  $draft
     */
    public function restoreDraft(array $draft): void
    {
        if ($this->page !== null && ($draft['base'] ?? null) !== $this->page->fresh()?->updated_at?->format('Y-m-d\TH:i:s.uP')) {
            Notification::make()->title('This page was saved since your draft began')->body('Compare the two, or discard the draft.')->warning()->send();

            return;
        }
        $text = fn (string $key, int $max) => is_string($draft[$key] ?? null) ? mb_substr($draft[$key], 0, $max) : null;
        $parent = is_string($draft['parent_id'] ?? null) ? DocPage::active()->where('public_id', $draft['parent_id'])->first() : null;
        if ($parent !== null && $this->page !== null && $this->page->containsPage($parent)) {
            $parent = null;
        }

        $this->form->fill([
            'title' => $text('title', 255),
            // The draft does not keep a folder or the pin: the ones on the form stay.
            'folder_id' => $this->data['folder_id'] ?? null,
            'pinned' => (bool) ($this->data['pinned'] ?? false),
            'parent_id' => $parent?->getKey(),
            'sort' => is_numeric($draft['sort'] ?? null) ? max(0, (int) $draft['sort']) : 0,
            'body' => $text('body', 1_000_000),
        ]);
    }

    /** Puts a starter, or a blank page, in the form; the title follows unless the person wrote their own. */
    private function useTemplate(?string $key): void
    {
        $template = Templates::all()[$key] ?? null;
        $title = $this->data['title'] ?? null;
        $this->data['template'] = $template ? $key : null;
        $this->data['body'] = $template['body'] ?? null;
        if (blank($title) || in_array($title, array_column(Templates::all(), 'label'), true)) {
            $this->data['title'] = $template['label'] ?? null;
        }
    }

    public function switchTemplateAction(): Action
    {
        return Action::make('switchTemplate')
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments) => 'Start from '.(Templates::all()[$arguments['template'] ?? '']['label'] ?? 'a blank page').'?')
            ->modalDescription(fn (array $arguments) => isset(Templates::all()[$arguments['template'] ?? ''])
                ? 'This replaces what you have written with the starter.'
                : 'This clears what you have written.')
            ->modalSubmitActionLabel('Replace')
            ->color('danger')
            ->action(fn (array $arguments) => $this->useTemplate($arguments['template'] ?? null));
    }

    /** Draws the page as it is now, through the same renderer as the saved page, for the Preview button. */
    public function preview(): void
    {
        $this->previewHtml = (string) Markdown::render($this->data['body'] ?? null, imagePlaceholders: true);
        $this->previewTitle = trim((string) ($this->data['title'] ?? ''));
        $parent = is_string($this->data['parent_id'] ?? null) ? DocPage::active()->where('public_id', $this->data['parent_id'])->first() : null;
        $this->previewPath = $parent ? collect([...$parent->ancestors(), $parent])->pluck('title')->all() : [];
    }

    public function save(SavePage $save)
    {
        $data = $this->form->getState();
        $parent = filled($data['parent_id'] ?? null) ? DocPage::active()->findOrFail($data['parent_id']) : null;
        $folder = filled($data['folder_id'] ?? null) ? DocFolder::findOrFail($data['folder_id']) : null;

        $page = $save(auth()->user(), $this->page ?? new DocPage, $data['title'], $data['body'] ?? null, $parent, auth()->user(), isset($data['sort']) ? (int) $data['sort'] : null, folder: $folder, pinned: (bool) ($data['pinned'] ?? false));

        Notification::make()->title('Saved')->success()->send();
        $this->dispatch('doc-draft-saved');

        return redirect()->route('docs.show', $page);
    }

    public function render(): View
    {
        return view('livewire.docs.editor')->title($this->page ? 'Edit '.$this->page->title : 'New page');
    }
}
