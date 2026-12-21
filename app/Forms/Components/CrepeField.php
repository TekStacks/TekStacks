<?php

namespace App\Forms\Components;

/**
 * Documentation pages' editor: Milkdown's Crepe, where the page looks as it will while it is written, with the Markdown
 * field as its source view. The state stays Markdown, entangled with the form like the Markdown field's, and a block
 * nobody edited keeps its exact text, so an untouched page saves unchanged. The record search and attachments are the
 * Markdown field's, used by the source view.
 */
class CrepeField extends MarkdownField
{
    protected string $view = 'forms.components.crepe-field';
}
