<?php

namespace App\Docs;

use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\ExtensionInterface;
use League\CommonMark\Node\Node;
use League\CommonMark\Node\StringContainerHelper;
use League\CommonMark\Normalizer\SlugNormalizer;
use League\CommonMark\Normalizer\UniqueSlugNormalizer;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;

/**
 * Gives each heading of one document an id made from its text and a link to itself, and keeps the list of them in
 * order. A repeated heading gets a number after its id. One instance renders one document.
 */
class HeadingLinks implements ExtensionInterface, NodeRendererInterface
{
    /** Keeps a heading's id apart from the ids the page around it uses. */
    private const PREFIX = 'section-';

    /** @var list<array{id: string, text: string, level: int}> */
    private array $headings = [];

    private UniqueSlugNormalizer $slugs;

    public function __construct()
    {
        $this->slugs = new UniqueSlugNormalizer(new SlugNormalizer);
    }

    public function register(EnvironmentBuilderInterface $environment): void
    {
        $environment->addRenderer(Heading::class, $this, 10);
    }

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): HtmlElement
    {
        Heading::assertInstanceOf($node);
        $heading = new HtmlElement('h'.$node->getLevel(), [], $childRenderer->renderNodes($node->children()));
        $text = trim(StringContainerHelper::getChildText($node));
        if ($text === '') {
            return $heading;
        }

        $id = self::PREFIX.$this->slugs->normalize($text);
        $this->headings[] = ['id' => $id, 'text' => $text, 'level' => $node->getLevel()];

        return new HtmlElement('div', ['id' => $id, 'class' => 'doc-heading'], [
            $heading,
            new HtmlElement('a', ['href' => '#'.$id, 'class' => 'doc-heading-link', 'aria-label' => 'Link to '.$text], ''),
        ]);
    }

    /** @return list<array{id: string, text: string, level: int}> the headings rendered so far, in order */
    public function headings(): array
    {
        return $this->headings;
    }
}
