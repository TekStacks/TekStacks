<?php

namespace App\Docs;

use App\Models\DocFolder;
use App\Models\DocPage;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/**
 * Documentation search over the current client's page titles and bodies, used by the Documentation screen, the API and
 * the MCP server. The term is split into words and every word must appear in the title or the body. LIKE rather than a
 * FULLTEXT index, which misses rows written inside an open transaction and words under three letters such as `C:` and
 * `IP`.
 */
class Search
{
    /** The most results a search returns; `more` says when there were others. */
    public const LIMIT = 50;

    /** About how many characters of the body a result shows. */
    public const SNIPPET = 160;

    /**
     * $folder is This folder: only pages in it and in every folder below it. $scope narrows the pages further, as the
     * API's filters do. $offset skips that many results, for the API's pages; the order is total (rank, updated, id),
     * so pages never overlap.
     *
     * @return array{results: list<SearchResult>, more: bool}
     */
    public function __invoke(string $term, bool $withArchived = false, int $limit = self::LIMIT, ?DocFolder $folder = null, ?Closure $scope = null, int $offset = 0): array
    {
        $words = self::words($term);
        if ($words === []) {
            return ['results' => [], 'more' => false];
        }

        $likes = array_map(fn (string $word) => '%'.addcslashes($word, '%_\\').'%', $words);
        $query = DocPage::query()->with('folder:id,public_id,organization_id,parent_id,name')->when(! $withArchived, fn (Builder $q) => $q->active())
            ->when($folder !== null, fn (Builder $q) => $q->whereIn('folder_id', self::within($folder)))
            ->when($scope !== null, $scope);
        foreach ($likes as $like) {
            $query->where(fn (Builder $q) => $q->where('title', 'like', $like)->orWhere('body', 'like', $like));
        }

        // Title equals the term, then title holds every word, then the rest; most recently updated first within each.
        $titleHasEvery = implode(' AND ', array_fill(0, count($likes), 'LOWER(title) LIKE ?'));
        $query->orderByRaw("CASE WHEN LOWER(title) = ? THEN 0 WHEN {$titleHasEvery} THEN 1 ELSE 2 END", [implode(' ', $words), ...$likes])
            ->orderByDesc('updated_at')->orderByDesc('id');

        $pages = $query->offset($offset)->limit($limit + 1)->get();
        $paths = $pages->whereNotNull('folder_id')->isEmpty() ? [] : DocFolder::options();

        return [
            'results' => $pages->take($limit)->map(fn (DocPage $page) => new SearchResult(
                $page,
                $page->folder_id !== null ? ($paths[$page->folder?->public_id] ?? null) : null,
                self::snippet($page->body, $words),
                $page->archived_at !== null,
            ))->values()->all(),
            'more' => $pages->count() > $limit,
        ];
    }

    /**
     * The keys of $folder and every folder below it, in its client.
     *
     * @return list<int>
     */
    private static function within(DocFolder $folder): array
    {
        $byParent = DocFolder::query()->where('organization_id', $folder->organization_id)->whereNotNull('parent_id')
            ->get(['id', 'parent_id'])->groupBy('parent_id');
        $keys = [$folder->getKey() => true];
        for ($open = [$folder->getKey()]; $open !== [];) {
            foreach ($byParent[array_pop($open)] ?? [] as $child) {
                if (! isset($keys[$child->getKey()])) {
                    $keys[$child->getKey()] = true;
                    $open[] = $child->getKey();
                }
            }
        }

        return array_keys($keys);
    }

    /**
     * About SNIPPET characters of $body around the first place any word appears (its start when none does), whitespace
     * collapsed, cut at spaces with an ellipsis where it was cut. Built from escaped text: only the `<mark>` around
     * each matched word is markup.
     *
     * @param  list<string>  $words
     */
    public static function snippet(?string $body, array $words): HtmlString
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $body));
        $length = mb_strlen($text);

        $first = null;
        foreach ($words as $word) {
            $at = mb_stripos($text, $word);
            if ($at !== false && ($first === null || $at < $first)) {
                $first = $at;
            }
        }

        $start = max(0, ($first ?? 0) - 40);
        $cut = mb_substr($text, $start, self::SNIPPET);
        if ($start > 0 && ($space = mb_strpos($cut, ' ')) !== false && $space < 20) {
            $cut = mb_substr($cut, $space + 1);
        }
        if ($start + self::SNIPPET < $length && ($space = mb_strrpos($cut, ' ')) !== false && $space > self::SNIPPET - 30) {
            $cut = mb_substr($cut, 0, $space);
        }
        $cut = ($start > 0 ? '…' : '').$cut.($start + self::SNIPPET < $length ? '…' : '');

        usort($words, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));
        $pattern = '/('.implode('|', array_map(fn (string $w) => preg_quote($w, '/'), $words)).')/iu';
        $html = '';
        foreach (preg_split($pattern, $cut, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$cut] as $i => $part) {
            $html .= $i % 2 === 1 ? '<mark>'.e($part).'</mark>' : e($part);
        }

        return new HtmlString($html);
    }

    /** The longest term searched, and the most words taken from it; the rest is ignored. */
    public const MAX_TERM = 200;

    public const MAX_WORDS = 10;

    /**
     * The term's first MAX_WORDS words, lowercased and without repeats, from its first MAX_TERM characters.
     *
     * @return list<string>
     */
    public static function words(string $term): array
    {
        $words = preg_split('/\s+/u', mb_strtolower(mb_substr(trim($term), 0, self::MAX_TERM)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice(array_values(array_unique($words)), 0, self::MAX_WORDS);
    }
}
