<?php

namespace App\Forms\Components;

use App\Docs\RecordSearch;
use Filament\Forms\Components\Concerns\HasFileAttachments;
use Filament\Forms\Components\Concerns\HasPlaceholder;
use Filament\Forms\Components\Field;
use Filament\Support\Components\Attributes\ExposedLivewireMethod;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Renderless;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * TekStacks' Markdown editor: CodeMirror 6 with its own toolbar, a search that links a record with [[...]], a right
 * click menu, slash commands, and attachments through the form's own handler. The state stays Markdown, entangled with
 * the form but not live, so it can stand in for Filament's MarkdownEditor.
 */
class MarkdownField extends Field
{
    use HasFileAttachments;
    use HasPlaceholder;

    protected string $view = 'forms.components.markdown-field';

    /** Without a handler set by saveUploadedFileAttachmentUsing() the field has no attach button, drop or paste. */
    public function hasFileAttachmentsByDefault(): bool
    {
        return $this->saveUploadedFileAttachmentUsing !== null;
    }

    /**
     * Saves the file the browser just uploaded to componentFileAttachments.<statePath> through the form's handler and
     * says where it is, or why it was refused.
     *
     * @return array{url?: string, name?: string, image?: bool, error?: string}
     */
    #[ExposedLivewireMethod]
    #[Renderless]
    public function attachUploadedFile(): array
    {
        $file = data_get($this->getLivewire(), "componentFileAttachments.{$this->getStatePath()}");
        if (! $this->hasFileAttachments() || ! $file instanceof TemporaryUploadedFile) {
            return ['error' => 'The file did not arrive. Try again.'];
        }

        try {
            $maxSize = $this->getFileAttachmentsMaxSize();
            $types = $this->getFileAttachmentsAcceptedFileTypes();
            Validator::validate(['file' => $file], ['file' => ['file', ...($maxSize ? ["max:{$maxSize}"] : []), ...($types ? ['mimetypes:'.implode(',', $types)] : [])]], [
                'file.max' => 'Attachments here are up to '.$this->sizeLabel((int) $maxSize).'.',
                'file.mimetypes' => 'This kind of file cannot be attached here.',
            ]);
            $url = $this->getFileAttachmentUrl($this->saveUploadedFileAttachment($file));
        } catch (ValidationException $e) {
            return ['error' => collect($e->errors())->flatten()->first() ?? 'The file could not be attached.'];
        } finally {
            $livewire = $this->getLivewire();
            data_set($livewire, "componentFileAttachments.{$this->getStatePath()}", null);
        }

        return $url
            ? ['url' => $url, 'name' => $file->getClientOriginalName(), 'image' => str_starts_with((string) $file->getMimeType(), 'image/')]
            : ['error' => 'The file could not be attached.'];
    }

    /**
     * Records whose [[name]] links back to them, for the [[ list and the record dialog.
     *
     * @return list<array{id: string, kind: string, label: string, detail: ?string, insert: string}>
     */
    #[ExposedLivewireMethod]
    #[Renderless]
    public function searchRecords(string $term = ''): array
    {
        $user = auth()->user();

        return $user ? app(RecordSearch::class)->for($user, $term) : [];
    }

    private function sizeLabel(int $kb): string
    {
        return $kb >= 1024 ? round($kb / 1024, 1).' MB' : $kb.' KB';
    }
}
