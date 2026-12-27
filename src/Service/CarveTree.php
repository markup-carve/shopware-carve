<?php

declare(strict_types=1);

namespace MarkupCarve\Shopware\Service;

use Closure;
use MarkupCarve\Carve\Ast\Attributed;
use MarkupCarve\Carve\Ast\Enum\SmartPunctuationKind;
use MarkupCarve\Carve\Ast\Node;
use MarkupCarve\Carve\Ast\Node\Abbreviation;
use MarkupCarve\Carve\Ast\Node\BlockExtension;
use MarkupCarve\Carve\Ast\Node\Code;
use MarkupCarve\Carve\Ast\Node\Comment;
use MarkupCarve\Carve\Ast\Node\CriticComment;
use MarkupCarve\Carve\Ast\Node\Div;
use MarkupCarve\Carve\Ast\Node\FootnoteRef;
use MarkupCarve\Carve\Ast\Node\HardBreak;
use MarkupCarve\Carve\Ast\Node\Image;
use MarkupCarve\Carve\Ast\Node\InlineExtension;
use MarkupCarve\Carve\Ast\Node\InlineFootnote;
use MarkupCarve\Carve\Ast\Node\LiteralInline;
use MarkupCarve\Carve\Ast\Node\Math;
use MarkupCarve\Carve\Ast\Node\Mention;
use MarkupCarve\Carve\Ast\Node\NonBreakingSpace;
use MarkupCarve\Carve\Ast\Node\RawInline;
use MarkupCarve\Carve\Ast\Node\SmartPunctuation;
use MarkupCarve\Carve\Ast\Node\SoftBreak;
use MarkupCarve\Carve\Ast\Node\Symbol;
use MarkupCarve\Carve\Ast\Node\Tag;
use MarkupCarve\Carve\Ast\Node\Text;
use MarkupCarve\Carve\Ast\Node\Xref;
use MarkupCarve\Carve\Ast\NodeWalker;
use MarkupCarve\Carve\Extension\QuoteGlyphs;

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

    public static function text(Node $node, ?QuoteGlyphs $quotes = null): string
    {
        return self::plain($node, false, $quotes);
    }

    /**
     * Like text(), but with `--`, `...` and quotes as typed: for SKUs, codes and other identifiers.
     */
    public static function literal(Node $node): string
    {
        return self::plain($node, true);
    }

    private static function plain(Node $node, bool $literal, ?QuoteGlyphs $quotes = null): string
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
            return $literal ? $node->source : self::glyph($node, $quotes);
        }
        if ($node instanceof Math) {
            return $node->value;
        }
        if ($node instanceof Symbol) {
            return ':' . $node->name . ':';
        }
        if ($node instanceof SoftBreak || $node instanceof HardBreak) {
            return ' ';
        }
        if (
            $node instanceof FootnoteRef || $node instanceof InlineFootnote || $node instanceof Xref
            || $node instanceof RawInline || $node instanceof Comment || $node instanceof CriticComment
        ) {
            return '';
        }
        $children = $node instanceof Div || $node instanceof InlineExtension || $node instanceof BlockExtension
            ? $node->children : self::kids($node);
        $text = '';
        foreach ($children as $kid) {
            if ($kid instanceof Node) {
                $text .= self::plain($kid, $literal, $quotes);
            }
        }

        return $text;
    }

    private static function glyph(SmartPunctuation $node, ?QuoteGlyphs $quotes): string
    {
        if ($quotes === null) {
            return $node->glyph;
        }

        return match ($node->kind) {
            SmartPunctuationKind::LeftDoubleQuote => $quotes->openDouble,
            SmartPunctuationKind::RightDoubleQuote => $quotes->closeDouble,
            SmartPunctuationKind::LeftSingleQuote => $quotes->openSingle,
            SmartPunctuationKind::RightSingleQuote => $quotes->closeSingle,
            default => $node->glyph,
        };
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
