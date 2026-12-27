<?php

declare(strict_types=1);

namespace MarkupCarve\Shopware\Service;

use MarkupCarve\Carve\Ast\Node\CodeBlock;
use MarkupCarve\Carve\Ast\Node\ListItem;
use MarkupCarve\Carve\Ast\Node\ListNode;
use MarkupCarve\Carve\Ast\Node\Paragraph;
use MarkupCarve\Carve\Extension\DocumentTransform;
use MarkupCarve\Carve\Extension\Output\Attribute;
use MarkupCarve\Carve\Extension\Output\Element;
use MarkupCarve\Carve\Extension\Output\OutputNode;
use MarkupCarve\Carve\Extension\Output\Text;
use MarkupCarve\Carve\Extension\SmartQuotes;
use MarkupCarve\Carve\Extension\Tabs;

/**
 * The 0.1 bundled extensions this plugin enabled, rebuilt on carve-php 0.2 means until the engine's
 * extension catalog ships them: spoiler, details, code group, list table, diagram fences and external
 * link attributes. Tabs and locale quotes use the engine's `carve.tabs` and `carve.smartQuotes`.
 */
class CarveHostExtensions
{
    public function register(CarveSetup $setup): void
    {
        $setup->addExtension(...Tabs::bundle()->definitions());
        $setup->on('div', 'spoiler', fn (CarveHookCall $call): Element => $this->disclosure('spoiler', $call, 'Spoiler'));
        $setup->on('div', 'details', fn (CarveHookCall $call): Element => $this->disclosure('details', $call, 'Details'));
        $setup->on('inline', 'spoiler', static fn (CarveHookCall $call): Element => new Element(
            'span',
            [new Attribute('class', 'spoiler')],
            [$call->childrenOutput()],
        ));
        $setup->on('div', 'code-group', fn (CarveHookCall $call): ?string => $this->codeGroup($call));
        $setup->on('div', 'list-table', fn (CarveHookCall $call): ?Element => $this->listTable($call));
    }

    /**
     * Text-mode diagram fences (`mermaid`, `plantuml`, `puml`) and the JSON-mode `chart` fence, as 0.1
     * FencedRenderExtension wrote them for client-side hydration.
     */
    public function fenced(CarveSetup $setup, string $kind): void
    {
        $languages = $kind === 'plantuml' ? ['plantuml', 'puml'] : [$kind];
        foreach ($languages as $language) {
            $setup->on('fence', $language, static function (CarveHookCall $call) use ($kind): string {
                $body = $call->source['body'] ?? '';
                if ($kind === 'chart') {
                    return '<div class="chart" role="img" aria-label="chart"><script type="application/json">'
                        . str_replace('</', '<\/', $body) . '</script></div>';
                }

                return '<pre class="' . $kind . '" role="img" aria-label="' . $kind . '">'
                    . str_replace(['&', '<'], ['&amp;', '&lt;'], $body) . '</pre>';
            });
        }
    }

    /**
     * Adds `rel` and `target` to every absolute http(s) link, as 0.1 ExternalLinksExtension did.
     */
    public function externalLinks(CarveSetup $setup, string $rel, string $target): void
    {
        $setup->addTransform(new DocumentTransform('shopware.external-links', new ExternalLinksTransform($rel, $target)));
    }

    /**
     * Gives the quotes the engine set the quote style of a locale. Apostrophes and quote characters the
     * author typed keep their form.
     */
    public function smartQuotes(CarveSetup $setup, string $locale): void
    {
        $setup->addExtension(...SmartQuotes::bundle($locale)->definitions());
    }

    private function disclosure(string $class, CarveHookCall $call, string $default): Element
    {
        $title = $call->title();

        return new Element('details', [new Attribute('class', $class)], [
            new Element('summary', [], [$title !== '' ? $call->titleOutput() : new Text($default)]),
            $call->childrenOutput(),
        ]);
    }

    private function codeGroup(CarveHookCall $call): ?string
    {
        $items = [];
        foreach ($call->node->children ?? [] as $child) {
            if (!$child instanceof CodeBlock) {
                return null;
            }
            $label = $child->groupLabel ?? $child->syntax ?? 'Code';
            $items[] = [$label, $child];
        }
        if ($items === []) {
            return null;
        }
        $group = $call->nextId('code-group');
        $controls = '';
        $panels = '';
        foreach ($items as $index => [$label, $block]) {
            $id = $group . '-tab-' . ($index + 1);
            $escaped = htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $controls .= '<input type="radio" name="' . $group . '" id="' . $id . '" class="code-group-radio"'
                . ($index === 0 ? ' checked' : '') . ">\n"
                . '<label for="' . $id . '" class="code-group-label">' . $escaped . "</label>\n";
            $panels .= '<div class="code-group-panel" role="group" aria-label="' . $escaped . '">'
                . $call->blocksHtml([$block]) . "</div>\n";
        }

        return "<div class=\"code-group\">\n" . $controls . $panels . '</div>';
    }

    private function listTable(CarveHookCall $call): ?Element
    {
        $list = $call->node->children[0] ?? null;
        if (!$list instanceof ListNode || count($call->node->children ?? []) !== 1) {
            return null;
        }
        $rows = [];
        foreach ($list->children as $item) {
            if (!$item instanceof ListItem) {
                return null;
            }
            $cellList = $item->children[0] ?? null;
            if (!$cellList instanceof ListNode || count($item->children) !== 1) {
                return null;
            }
            $rows[] = $cellList->children;
        }
        $headerRows = min(count($rows), max(0, (int)($call->attribute('header-rows') ?? 0)));
        $head = [];
        $body = [];
        foreach ($rows as $index => $cells) {
            $row = $this->tableRow($call, $cells, $index < $headerRows);
            if ($row === null) {
                return null;
            }
            if ($index < $headerRows) {
                $head[] = $row;
            } else {
                $body[] = $row;
            }
        }
        $sections = [];
        if ($head !== []) {
            $sections[] = new Element('thead', [], $head);
        }
        if ($body !== []) {
            $sections[] = new Element('tbody', [], $body);
        }

        return new Element('table', [], $sections);
    }

    /**
     * @param \MarkupCarve\Shopware\Service\CarveHookCall $call
     * @param list<\MarkupCarve\Carve\Ast\Node> $cells
     * @param bool $header
     */
    private function tableRow(CarveHookCall $call, array $cells, bool $header): ?Element
    {
        $out = [];
        foreach ($cells as $cell) {
            if (!$cell instanceof ListItem) {
                return null;
            }
            $out[] = new Element(
                $header ? 'th' : 'td',
                $header ? [new Attribute('scope', 'col')] : [],
                [$this->cellOutput($call, $cell)],
            );
        }

        return new Element('tr', [], $out);
    }

    private function cellOutput(CarveHookCall $call, ListItem $cell): OutputNode
    {
        $children = $cell->children;
        if (count($children) === 1 && $children[0] instanceof Paragraph) {
            return $call->inlinesOutput($children[0]->children);
        }

        return $call->blocksOutput($children);
    }
}
