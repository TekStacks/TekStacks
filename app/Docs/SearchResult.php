<?php

namespace App\Docs;

use App\Models\DocPage;
use Illuminate\Support\HtmlString;

/**
 * One page found by App\Docs\Search: its folder path ("Windows Procedures / Disks", null at the top level), whether it is
 * archived, and a snippet of escaped text with the matched words in `<mark>`.
 */
final readonly class SearchResult
{
    public function __construct(public DocPage $page, public ?string $folder, public HtmlString $snippet, public bool $archived) {}
}
