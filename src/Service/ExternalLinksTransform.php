<?php

declare(strict_types=1);

namespace MarkupCarve\Shopware\Service;

use MarkupCarve\Carve\Ast\Node;
use MarkupCarve\Carve\Ast\Node\Autolink;
use MarkupCarve\Carve\Ast\Node\Document;
use MarkupCarve\Carve\Ast\Node\Link;
use MarkupCarve\Carve\Ast\Value\Attributes;
use MarkupCarve\Carve\Extension\View\ViewRewrite;
use MarkupCarve\Carve\Extension\ViewTransform;

final readonly class ExternalLinksTransform implements ViewTransform
{
    public function __construct(private string $rel, private string $target)
    {
    }

    public function transform(Document $view): Document
    {
        return ViewRewrite::document($view, $this->rewrite(...), true);
    }

    private function rewrite(Node $node): Link|Autolink|null
    {
        if ((!$node instanceof Link && !$node instanceof Autolink) || $node->href === null || preg_match('#^https?://[^/?\\#\\s]#i', $node->href) !== 1) {
            return null;
        }
        $attrs = $node->attrs;
        $pairs = $attrs === null ? [] : ($attrs->keyValues ?? []);
        $keys = array_column($pairs, 0);
        if ($this->rel !== '' && !in_array('rel', $keys, true)) {
            $pairs[] = ['rel', $this->rel];
        }
        if ($this->target !== '' && !in_array('target', $keys, true)) {
            $pairs[] = ['target', $this->target];
        }
        if ($pairs === ($attrs === null ? [] : ($attrs->keyValues ?? []))) {
            return null;
        }

        return $node->withAttrs(new Attributes($attrs?->id, $attrs?->classes, $pairs));
    }
}
