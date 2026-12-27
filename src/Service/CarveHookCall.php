<?php

declare(strict_types=1);

namespace MarkupCarve\Shopware\Service;

use MarkupCarve\Carve\Ast\BlockContent;
use MarkupCarve\Carve\Ast\Node as TypedNode;
use MarkupCarve\Carve\Ast\Node\Div;
use MarkupCarve\Carve\Ast\Node\Document;
use MarkupCarve\Carve\Ast\Node\InlineExtension;
use MarkupCarve\Carve\Ast\Node\Paragraph;
use MarkupCarve\Carve\Carve;
use MarkupCarve\Carve\Extension\Output\Attribute;
use MarkupCarve\Carve\Extension\Output\Element;
use MarkupCarve\Carve\Extension\Output\Fragment;
use MarkupCarve\Carve\Extension\Output\OutputNode;
use MarkupCarve\Carve\Extension\Output\Text;
use MarkupCarve\Carve\Extension\QuoteGlyphs;
use MarkupCarve\Carve\Extension\RenderHost;
use MarkupCarve\Carve\Options;

final class CarveHookCall
{
    public readonly TypedNode $node;

    /**
     * @var array{body: string, title: string}
     */
    public readonly array $source;

    public function __construct(
        public readonly string $form,
        public readonly string $name,
        TypedNode $extension,
        private readonly RenderHost $host,
        private readonly Options $options,
    ) {
        $this->node = CarveSetup::claimed($extension) ?? $extension;
        $source = $extension->source ?? null;
        $this->source = ['body' => $source->body ?? '', 'title' => $source->title ?? ''];
    }

    public function argument(): string
    {
        return trim($this->form === 'fence' ? $this->source['body'] : CarveTree::text($this->node, $this->quotes()));
    }

    /**
     * The argument without smart typography, for hooks that look it up or copy it.
     */
    public function literalArgument(): string
    {
        return trim($this->form === 'fence' ? $this->source['body'] : CarveTree::literal($this->node));
    }

    private function quotes(): ?QuoteGlyphs
    {
        foreach ($this->options->extensions as $extension) {
            if ($extension->quotes !== null) {
                return $extension->quotes;
            }
        }

        return null;
    }

    public function childrenHtml(): string
    {
        if ($this->node instanceof InlineExtension) {
            return $this->inlinesHtml($this->node->children);
        }

        return $this->blocksHtml($this->node->children ?? []);
    }

    public function childrenOutput(): OutputNode
    {
        return $this->node instanceof InlineExtension
            ? $this->inlinesOutput($this->node->children)
            : $this->blocksOutput($this->node->children ?? []);
    }

    /**
     * @param list<\MarkupCarve\Carve\Ast\InlineContent> $nodes
     */
    public function inlinesOutput(array $nodes): OutputNode
    {
        return $this->host->inlines($nodes);
    }

    /**
     * @param list<\MarkupCarve\Carve\Ast\BlockContent> $nodes
     */
    public function blocksOutput(array $nodes): OutputNode
    {
        return $this->host->blocks($nodes);
    }

    public function title(): string
    {
        return trim($this->source['title']);
    }

    public function titleHtml(): string
    {
        return $this->node instanceof Div && $this->node->title !== null
            ? trim($this->inlinesHtml($this->node->title))
            : htmlspecialchars($this->title(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public function titleOutput(): OutputNode
    {
        return $this->node instanceof Div && $this->node->title !== null
            ? $this->host->inlines($this->node->title) : new Text($this->title());
    }

    /**
     * @param list<\MarkupCarve\Carve\Ast\InlineContent> $nodes
     */
    public function inlinesHtml(array $nodes): string
    {
        $html = Carve::render(new Document([new Paragraph($nodes)]), $this->options);

        return preg_replace('~^<p>|</p>\n?$~', '', $html) ?? $html;
    }

    /**
     * @param list<\MarkupCarve\Carve\Ast\BlockContent> $nodes
     */
    public function blocksHtml(array $nodes): string
    {
        return Carve::render(new Document($nodes), $this->options);
    }

    public function attribute(string $name): ?string
    {
        return CarveTree::attribute($this->node, $name);
    }

    public function hasClass(string $class): bool
    {
        return CarveTree::hasClass($this->node, $class);
    }

    public function hasAttributes(): bool
    {
        return CarveTree::hasAttributes($this->node);
    }

    public function fallback(): OutputNode
    {
        if ($this->node instanceof InlineExtension) {
            $classes = ['ext-' . $this->name, ...$this->node->attrs->classes ?? []];
            $attrs = [new Attribute('class', implode(' ', $classes))];
            if ($this->node->attrs?->id !== null) {
                $attrs[] = new Attribute('id', $this->node->attrs->id);
            }
            foreach ($this->node->attrs->keyValues ?? [] as [$key, $value]) {
                $attrs[] = new Attribute($key, $value);
            }

            return new Element('span', $attrs, [$this->host->inlines($this->node->children)]);
        }

        return $this->node instanceof BlockContent ? $this->host->blocks([$this->node]) : new Fragment();
    }

    public function nextId(string $prefix): string
    {
        return $this->host->nextId($prefix);
    }
}
