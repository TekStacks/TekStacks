<?php

namespace App\Docs;

use App\Models\DocPage;
use Illuminate\Support\HtmlString;

/**
 * One page found by App\Docs\Search: a snippet of escaped text with the matched words in `<mark>`, whether it is
 * archived, and its place: its space and the pages above it ("Printers / Supplies / Toner"), with the company's name
 * first when a client reads it from the company.
 */
final readonly class SearchResult
{
    public function __construct(public DocPage $page, public HtmlString $snippet, public bool $archived, public string $place) {}
}
