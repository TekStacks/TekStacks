<?php

namespace App\Docs;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use League\CommonMark\Extension\CommonMark\Node\Block\IndentedCode;
use League\CommonMark\Node\Block\AbstractBlock;
use League\CommonMark\Parser\MarkdownParser;

/**
 * The image placeholders an assistant writes into a page where a document's image goes, `![what it shows](image:N)`, N
 * the Nth image of the document. N is 1 to 999999 with no leading zero, NUMBER, which Markdown's renderer uses too. One
 * inside code (a fenced or indented code block, or an inline code span) or a raw HTML block is text, as the renderer
 * shows it, and is neither counted nor replaced. Pure parsing: the request counts them and the fill replaces them.
 */
final class ImagePlaceholders
{
    /** The number rule, shared with Markdown::render so what is counted is what is shown as waiting. */
    public const NUMBER = '[1-9][0-9]{0,5}';

    public const PATTERN = '/!\[([^\]\n]*)\]\(image:('.self::NUMBER.')\)/';

    /** Inline code spans, matched once the code blocks are blanked out. */
    private const INLINE_CODE = '/(`+)(?!`).+?(?<!`)\1(?!`)/s';

    /** @return list<array{n: int, text: string}> every placeholder in the body, in order */
    public static function in(?string $body): array
    {
        return array_map(fn (array $m) => ['n' => $m['n'], 'text' => trim($m['text'])], self::matches($body));
    }

    public static function count(?string $body): int
    {
        return count(self::matches($body));
    }

    /**
     * The body with each placeholder outside code pointed at its upload, `![text](url)`, the text exactly as written.
     * A placeholder whose N is not in $urls is left as it is.
     *
     * @param  array<int, string>  $urls  keyed by N
     */
    public static function replace(?string $body, array $urls): ?string
    {
        if ($body === null) {
            return null;
        }
        foreach (array_reverse(self::matches($body)) as $m) {
            if (isset($urls[$m['n']])) {
                $body = substr_replace($body, '!['.$m['text'].']('.$urls[$m['n']].')', $m['offset'], $m['length']);
            }
        }

        return $body;
    }

    /** @return list<array{n: int, text: string, offset: int, length: int}> */
    private static function matches(?string $body): array
    {
        if ($body === null || $body === '') {
            return [];
        }
        preg_match_all(self::PATTERN, self::withoutCode($body), $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        return array_map(fn (array $m) => ['n' => (int) $m[2][0], 'text' => $m[1][0], 'offset' => $m[0][1], 'length' => strlen($m[0][0])], $found);
    }

    /**
     * The body with every character of code blanked to a space, newlines kept, so offsets still match the body. Code
     * blocks come from CommonMark's own parser, the one the renderer uses, so a block counts as code exactly when it
     * is shown as code (an indented line continuing a list item or a paragraph is not).
     */
    private static function withoutCode(string $body): string
    {
        $lines = preg_split('/(?<=\n)|(?<=\r)(?!\n)/', $body);
        $environment = new Environment;
        $environment->addExtension(new CommonMarkCoreExtension);
        $document = (new MarkdownParser($environment))->parse($body);

        foreach ($document->iterator() as $node) {
            if (($node instanceof FencedCode || $node instanceof IndentedCode || $node instanceof HtmlBlock) && $node instanceof AbstractBlock) {
                for ($line = (int) $node->getStartLine(); $line <= (int) ($node->getEndLine() ?? $node->getStartLine()); $line++) {
                    if (isset($lines[$line - 1])) {
                        $lines[$line - 1] = self::blank($lines[$line - 1]);
                    }
                }
            }
        }

        return (string) preg_replace_callback(self::INLINE_CODE, fn (array $m) => self::blank($m[0]), implode('', $lines));
    }

    private static function blank(string $text): string
    {
        return (string) preg_replace('/[^\r\n]/', ' ', $text);
    }
}
