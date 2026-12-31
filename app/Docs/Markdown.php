<?php

namespace App\Docs;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use League\CommonMark\Extension\ExtensionInterface;

/**
 * A page body as HTML: [[references]] linked (References), Markdown with raw HTML escaped and unsafe links dropped,
 * fenced `mermaid` blocks turned into diagram placeholders that resources/js/app.js renders in the browser with
 * Mermaid's strict security level, and images only from this site. With $imagePlaceholders on (documentation pages),
 * `![text](image:N)` becomes a box saying image N is waiting for upload. The knowledge base passes its own $reference
 * resolver, so a reader's page never looks up the app's records.
 */
class Markdown
{
    /**
     * @param  (callable(string): ?string)|null  $reference  the address a [[reference]] links to, instead of References'
     *                                                       own lookup
     */
    public static function render(?string $body, bool $imagePlaceholders = false, ?callable $reference = null): HtmlString
    {
        return self::html($body, $imagePlaceholders, $reference);
    }

    /**
     * A documentation page's body with an id and a link on every heading, and the list of those headings.
     *
     * @param  (callable(string): ?string)|null  $reference  as for render()
     * @return array{html: HtmlString, headings: list<array{id: string, text: string, level: int}>}
     */
    public static function page(?string $body, ?callable $reference = null): array
    {
        $links = new HeadingLinks;
        $html = self::html($body, imagePlaceholders: true, reference: $reference, extensions: [$links]);

        return ['html' => $html, 'headings' => $links->headings()];
    }

    /**
     * @param  (callable(string): ?string)|null  $reference
     * @param  list<ExtensionInterface>  $extensions
     */
    private static function html(?string $body, bool $imagePlaceholders, ?callable $reference = null, array $extensions = []): HtmlString
    {
        $html = Str::markdown(References::link((string) $body, $reference), ['html_input' => 'escape', 'allow_unsafe_links' => false], $extensions);

        // The diagram text stays HTML escaped; Mermaid reads it back as plain text.
        $html = preg_replace('#<pre><code class="language-mermaid">(.*?)</code></pre>#s', '<pre class="mermaid not-prose">$1</pre>', $html);

        // A fenced block that names its language is highlighted in the browser, as files and snippets are.
        $html = preg_replace('#<pre><code class="language-([A-Za-z0-9_+.-]{1,30})">#', '<pre><code data-highlight class="language-$1">', (string) $html);

        // Images load only from this site (attachments are relative links). One from anywhere else becomes a plain
        // link, so a page cannot track its readers or make their browsers call internal addresses.
        $html = preg_replace_callback('#<img\b[^>]*>#i', function (array $m) use ($imagePlaceholders) {
            preg_match('#\ssrc="([^"]*)"#i', $m[0], $src);
            $url = html_entity_decode($src[1] ?? '');
            // An image an assistant could not carry, marked to be uploaded later. The alt is used as CommonMark escaped
            // it.
            if ($imagePlaceholders && preg_match('#^image:('.ImagePlaceholders::NUMBER.')$#D', $url, $number)) {
                preg_match('#\salt="([^"]*)"#i', $m[0], $alt);
                $text = 'Image '.$number[1].' waiting for upload'.(($alt[1] ?? '') !== '' ? ': '.$alt[1] : '');

                return '<span class="doc-image-waiting not-prose" data-image-placeholder="'.$number[1].'">'.$text.'</span>';
            }
            if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
                return $m[0];
            }
            preg_match('#\salt="([^"]*)"#i', $m[0], $alt);

            return '<a href="'.e($url).'" rel="noopener nofollow">'.(($alt[1] ?? '') !== '' ? $alt[1] : e($url)).'</a>';
        }, (string) $html);

        return new HtmlString($html);
    }
}
