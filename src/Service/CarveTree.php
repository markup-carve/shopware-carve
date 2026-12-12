<?php

declare(strict_types=1);

namespace MarkupCarve\Shopware\Service;

use Closure;
use MarkupCarve\Carve\Ast\Attributed;
use MarkupCarve\Carve\Ast\Node;
use MarkupCarve\Carve\Ast\Node\Abbreviation;
use MarkupCarve\Carve\Ast\Node\Code;
use MarkupCarve\Carve\Ast\Node\Image;
use MarkupCarve\Carve\Ast\Node\LiteralInline;
use MarkupCarve\Carve\Ast\Node\Mention;
use MarkupCarve\Carve\Ast\Node\NonBreakingSpace;
use MarkupCarve\Carve\Ast\Node\SmartPunctuation;
use MarkupCarve\Carve\Ast\Node\Tag;
use MarkupCarve\Carve\Ast\Node\Text;
use MarkupCarve\Carve\Ast\NodeWalker;

final class CarveTree
{
    /**
     * @param \MarkupCarve\Carve\Ast\Node $node
@param \Closure(\MarkupCarve\Carve\Ast\Node): void $visit
     */
    public static function walk(Node $node, Closure $visit): void
    {
        foreach ((new NodeWalker($node))->walk() as $item) {
            $visit($item);
        }
    }

    /**
     * @return list<\MarkupCarve\Carve\Ast\Node>
     */
    public static function kids(Node $node): array
    {
        return (new NodeWalker($node))->children($node);
    }

    public static function core(Node $node): Node
    {
        return CarveSetup::claimed($node) ?? $node;
    }

    public static function text(Node $node): string
    {
        if ($node instanceof Text || $node instanceof Code || $node instanceof LiteralInline) {
            return $node->value;
        }
        if ($node instanceof Image) {
            return $node->alt ?? '';
        }
        if ($node instanceof Abbreviation) {
            return $node->key;
        }
        if ($node instanceof Mention) {
            return '@' . $node->target;
        }
        if ($node instanceof Tag) {
            return '#' . $node->name;
        }
        if ($node instanceof NonBreakingSpace) {
            return "\u{00A0}";
        }
        if ($node instanceof SmartPunctuation) {
            return $node->glyph;
        }
        $text = '';
        foreach (self::kids($node) as $kid) {
            $text .= self::text($kid);
        }

        return $text;
    }

    public static function attribute(Node $node, string $name): ?string
    {
        $attrs = $node instanceof Attributed ? $node->attributes() : null;
        if ($attrs === null) {
            return null;
        }
        if ($name === 'id') {
            return $attrs->id;
        }
        $value = null;
        foreach ($attrs->keyValues ?? [] as [$key, $pairValue]) {
            if ($key === $name) {
                $value = (string)$pairValue;
            }
        }

        return $value;
    }

    public static function hasClass(Node $node, string $class): bool
    {
        return $node instanceof Attributed && in_array($class, $node->attributes()->classes ?? [], true);
    }

    public static function hasAttributes(Node $node): bool
    {
        $attrs = $node instanceof Attributed ? $node->attributes() : null;

        return $attrs !== null && ($attrs->id !== null || $attrs->classes !== null || $attrs->keyValues !== null);
    }
}
