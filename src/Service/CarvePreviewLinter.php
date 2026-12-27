<?php

declare(strict_types=1);

namespace MarkupCarve\Shopware\Service;

use DOMDocument;
use DOMElement;
use DOMXPath;
use MarkupCarve\Carve\Ast\Node\Link;
use MarkupCarve\Carve\Ast\NodeWalker;
use MarkupCarve\Carve\Carve;
use MarkupCarve\Carve\Option\RuleState;

class CarvePreviewLinter
{
    /**
     * Rules whose findings an included file can answer, so they are dropped when reference checks are off.
     *
     * @var array<string>
     */
    private const REFERENCE_RULES = [
        'broken-crossref', 'duplicate-footnote-definition', 'duplicate-heading-id', 'empty-reference-definition',
        'footnote-labels-differ-only-in-whitespace', 'unresolved-footnote', 'unresolved-reference-link',
        'unused-footnote-definition', 'unused-link-reference-definition',
    ];

    /**
     * @return list<\MarkupCarve\Shopware\Service\CarveLintWarning>
     */
    public function lint(string $source, CarveSetup $setup, string $html, bool $referenceChecks = true): array
    {
        $lines = new CarveLineIndex($source);
        $warnings = [];
        foreach (Carve::lint($source, $setup->lintOptions()) as $diagnostic) {
            // The preview checks fragments against its own rendered ids below.
            if ($diagnostic->code->value === 'broken-fragment-link' || (!$referenceChecks && in_array($diagnostic->code->value, self::REFERENCE_RULES, true))) {
                continue;
            }
            $warnings[] = CarveLintWarning::fromDiagnostic($diagnostic, $lines);
        }
        $rules = $setup->option('rules');
        if (!is_array($rules) || ($rules['broken-fragment-link'] ?? null) !== RuleState::Off) {
            array_push($warnings, ...$this->fragmentWarnings($source, $lines, $setup, $html));
        }
        usort($warnings, static fn (CarveLintWarning $a, CarveLintWarning $b): int => [$a->line, $a->column] <=> [$b->line, $b->column]);

        return $warnings;
    }

    /**
     * @return list<\MarkupCarve\Shopware\Service\CarveLintWarning>
     */
    private function fragmentWarnings(string $source, CarveLineIndex $lines, CarveSetup $setup, string $html): array
    {
        if (!str_contains($source, '#')) {
            return [];
        }
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>', LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $xpath = new DOMXPath($document);
        $ids = [];
        foreach ($xpath->query('//*[@id][not(ancestor::template)] | //a[@name][not(ancestor::template)]') ?: [] as $element) {
            if ($element instanceof DOMElement) {
                foreach (strtolower($element->tagName) === 'a' ? ['id', 'name'] : ['id'] as $attribute) {
                    if ($element->hasAttribute($attribute)) {
                        $ids[$element->getAttribute($attribute)] = true;
                    }
                }
            }
        }
        $hrefs = [];
        foreach ($xpath->query('//a[@href][not(ancestor::template)]') ?: [] as $element) {
            if ($element instanceof DOMElement) {
                $hrefs[$element->getAttribute('href')] = true;
            }
        }
        $warnings = [];
        $seen = [];
        foreach ((new NodeWalker($setup->parse($source)))->walk() as $node) {
            if (!$node instanceof Link || $node->href === null || !str_starts_with($node->href, '#') || !isset($hrefs[$node->href]) || $node->pos === null) {
                continue;
            }
            $href = $node->href;
            $location = $node->pos->startOffset . ':' . $node->pos->endOffset . ':' . $href;
            if (isset($seen[$location])) {
                continue;
            }
            $seen[$location] = true;
            $fragment = explode(':~:', substr($href, 1), 2)[0];
            $decoded = rawurldecode($fragment);
            if ($fragment === '' || strtolower($decoded) === 'top' || isset($ids[$fragment]) || isset($ids[$decoded])) {
                continue;
            }
            $warnings[] = CarveLintWarning::at(
                $lines,
                $node->pos->startOffset,
                $node->pos->endOffset,
                'broken-fragment-link',
                'Link to "' . $href . '" matches no id in this preview.',
            );
        }

        return $warnings;
    }
}
