<?php

declare(strict_types=1);

namespace MarkupCarve\Shopware\Service;

use Closure;
use InvalidArgumentException;
use MarkupCarve\Carve\Ast\BlockContent;
use MarkupCarve\Carve\Ast\Enum\BlockExtensionForm;
use MarkupCarve\Carve\Ast\Enum\InlineExtensionForm;
use MarkupCarve\Carve\Ast\Node as TypedNode;
use MarkupCarve\Carve\Ast\Node\BlockExtension;
use MarkupCarve\Carve\Ast\Node\Div;
use MarkupCarve\Carve\Ast\Node\Document;
use MarkupCarve\Carve\Ast\Node\InlineExtension;
use MarkupCarve\Carve\Ast\Value\BlockExtensionSource;
use MarkupCarve\Carve\Carve;
use MarkupCarve\Carve\Extension\Claim;
use MarkupCarve\Carve\Extension\DocumentTransform;
use MarkupCarve\Carve\Extension\ExtensionDefinition;
use MarkupCarve\Carve\Extension\Matcher;
use MarkupCarve\Carve\Extension\Output\OutputNode;
use MarkupCarve\Carve\Extension\Output\Raw;
use MarkupCarve\Carve\Extension\RenderHost;
use MarkupCarve\Carve\Include\IncludeResolver;
use MarkupCarve\Carve\Option\HeadingIds;
use MarkupCarve\Carve\Option\Includes;
use MarkupCarve\Carve\Option\OptionDefault;
use MarkupCarve\Carve\Option\RenderMode;
use MarkupCarve\Carve\Option\RenderProfile;
use MarkupCarve\Carve\Option\SoftBreak;
use MarkupCarve\Carve\Option\UrlPolicy;
use MarkupCarve\Carve\Options;
use MarkupCarve\Carve\RenderResult;

/**
 * One render configuration for carve-php 0.2: the option map, the host render hooks and document transforms.
 *
 * Takes the place of the 0.1 `CarveConverter`. A hook claims `:name[...]` (inline), `::: name` (div) or a
 * fence language; hooks on the same name run in registration order and the first non-null HTML wins, a
 * null from every hook keeps the core rendering.
 */
class CarveSetup
{
    /**
     * @var string
     */
    public const NAMESPACE = 'shopware';

    /**
     * @var array<string, array<string, array<\Closure(\MarkupCarve\Shopware\Service\CarveHookCall): (\MarkupCarve\Carve\Extension\Output\OutputNode|string|null)>>>
     */
    private array $hooks = ['inline' => [], 'div' => [], 'fence' => []];

    /**
     * @var array<\MarkupCarve\Carve\Extension\ExtensionDefinition>
     */
    private array $definitions = [];

    /**
     * @var array<\MarkupCarve\Carve\Extension\DocumentTransform>
     */
    private array $transforms = [];

    /**
     * @var array<\Closure(string): string>
     */
    private array $postProcessors = [];

    /**
     * @var array<\MarkupCarve\Carve\Extension\ExtensionDefinition>|null
     */
    private ?array $built = null;

    private ?Options $activeRenderOptions = null;

    /**
     * @param array<string, mixed> $options carve-php 0.2 options other than `extensions`.
     */
    public function __construct(private array $options = [])
    {
    }

    /**
     * @param string $form `inline`, `div` or `fence`.
     * @param string $name
     * @param \Closure(\MarkupCarve\Shopware\Service\CarveHookCall): (\MarkupCarve\Carve\Extension\Output\OutputNode|string|null) $hook
     */
    public function on(string $form, string $name, Closure $hook): void
    {
        $this->hooks[$form][$name][] = $hook;
        $this->built = null;
    }

    public function addExtension(ExtensionDefinition ...$definitions): void
    {
        array_push($this->definitions, ...$definitions);
        $this->built = null;
    }

    public function addTransform(DocumentTransform $transform): void
    {
        $this->transforms[] = $transform;
    }

    /**
     * @param \Closure(string): string $processor
     */
    public function addPostProcessor(Closure $processor): void
    {
        $this->postProcessors[] = $processor;
    }

    public function option(string $name): mixed
    {
        return $this->options[$name] ?? null;
    }

    public function setOption(string $name, mixed $value): void
    {
        $this->options[$name] = $value;
    }

    /**
     * @return array<\MarkupCarve\Carve\Extension\ExtensionDefinition>
     */
    public function extensions(): array
    {
        return $this->built ??= [...$this->definitions, ...$this->hookDefinitions()];
    }

    /**
     * @param array<string, mixed> $extra
     */
    public function options(array $extra = []): Options
    {
        $values = $extra + $this->options;
        $include = $values['includes'] ?? null;
        $urlPolicy = $values['urlPolicy'] ?? null;
        if (is_array($urlPolicy)) {
            $urlPolicy = new UrlPolicy($urlPolicy['allow'] ?? null, $urlPolicy['deny'] ?? null);
        }

        return new Options(
            extensions: array_values($this->extensions()),
            headingIds: HeadingIds::from((string)($values['headingIds'] ?? 'keep-case')),
            headingShift: (int)($values['headingShift'] ?? 0),
            profile: RenderProfile::from((string)($values['profile'] ?? 'full')),
            rawHtml: (bool)($values['rawHtml'] ?? false),
            mode: RenderMode::from((string)($values['mode'] ?? 'interactive')),
            sections: (bool)($values['sections'] ?? true),
            smartTypography: (bool)($values['smartTypography'] ?? true),
            softBreak: SoftBreak::from((string)($values['softBreak'] ?? 'newline')),
            sourceLines: (bool)($values['sourceLines'] ?? false),
            symbols: $values['symbols'] ?? [],
            urlPolicy: $urlPolicy ?? OptionDefault::Unset,
            xrefDisplay: (bool)($values['xrefDisplay'] ?? false),
            idPrefix: (string)($values['idPrefix'] ?? ''),
            includes: self::includeOption($include),
        );
    }

    /**
     * Options for a call that only parses (parse, lint, format): render options are refused there.
     *
     * @param array<string, mixed> $extra
     */
    public function parseOptions(array $extra = []): Options
    {
        $include = $extra['includes'] ?? null;
        $headingIds = $extra['headingIds'] ?? $this->options['headingIds'] ?? 'keep-case';

        return new Options(
            extensions: array_values($this->extensions()),
            headingIds: HeadingIds::from((string)$headingIds),
            includes: self::includeOption($include),
        );
    }

    /**
     * Parse options plus the configured lint rule states (`rules`), which only lint reads.
     *
     * @param array<string, mixed> $extra
     */
    public function lintOptions(array $extra = []): Options
    {
        $parse = $this->parseOptions($extra);
        $rules = $extra['rules'] ?? $this->options['rules'] ?? [];

        return new Options(
            extensions: $parse->extensions,
            headingIds: $parse->headingIds,
            includes: $parse->includes,
            rules: is_array($rules) ? $rules : [],
        );
    }

    /**
     * @param \MarkupCarve\Carve\Include\IncludeResolver|\Closure|\MarkupCarve\Carve\Option\Includes|array<string, \MarkupCarve\Carve\Include\IncludeResolver|\Closure|string|int>|null $value
     *
     * @throws \InvalidArgumentException
     */
    private static function includeOption(IncludeResolver|Closure|Includes|array|null $value): ?Includes
    {
        if ($value === null) {
            return null;
        }
        if ($value instanceof Includes) {
            return $value;
        }
        if ($value instanceof IncludeResolver || $value instanceof Closure) {
            return new Includes($value);
        }

        foreach (array_keys($value) as $key) {
            if (!in_array($key, ['resolver', 'file', 'depth', 'bytes', 'maxDiagnostics', 'count'], true)) {
                throw new InvalidArgumentException('Unknown include option: ' . $key);
            }
        }
        $resolver = $value['resolver'] ?? null;
        $file = $value['file'] ?? null;
        $depth = $value['depth'] ?? null;
        $bytes = $value['bytes'] ?? null;
        $maxDiagnostics = $value['maxDiagnostics'] ?? null;
        $count = $value['count'] ?? null;
        if (
            !($resolver instanceof IncludeResolver || $resolver instanceof Closure)
            || ($file !== null && !is_string($file)) || ($depth !== null && !is_int($depth))
            || ($bytes !== null && !is_int($bytes)) || ($maxDiagnostics !== null && !is_int($maxDiagnostics))
            || ($count !== null && !is_int($count))
        ) {
            throw new InvalidArgumentException('Malformed include options.');
        }

        return new Includes($resolver, $file, $depth, $bytes, $maxDiagnostics, $count);
    }

    /**
     * @param string $source
     * @param array<string, mixed> $extra
     */
    public function parse(string $source, array $extra = []): Document
    {
        return Carve::parse($source, $this->parseOptions($extra));
    }

    /**
     * @param \MarkupCarve\Carve\Ast\Node\Document|string $input
     * @param array<string, mixed> $extra
     */
    public function render(Document|string $input, array $extra = []): string
    {
        return $this->renderWithDiagnostics($input, $extra)->html;
    }

    /**
     * @param \MarkupCarve\Carve\Ast\Node\Document|string $input
     * @param array<string, mixed> $extra
     */
    public function renderWithDiagnostics(Document|string $input, array $extra = []): RenderResult
    {
        $options = $this->options($extra);
        $previousOptions = $this->activeRenderOptions;
        $this->activeRenderOptions = $options;
        try {
            $result = Carve::renderWithDocumentTransforms($input, $this->transforms, $options);
        } finally {
            $this->activeRenderOptions = $previousOptions;
        }
        $html = $result->html;
        foreach ($this->postProcessors as $processor) {
            $html = $processor($html);
        }

        return new RenderResult($html, $result->diagnostics, $result->suppressedDiagnostics);
    }

    /**
     * @throws \InvalidArgumentException
     *
     * @return array<\MarkupCarve\Carve\Extension\ExtensionDefinition>
     */
    private function hookDefinitions(): array
    {
        $definitions = [];
        foreach ($this->hooks as $form => $byName) {
            foreach ($byName as $name => $hooks) {
                $qualified = self::NAMESPACE . '.' . $form . '-' . $name;
                $kind = match ($form) {
                    'inline' => InlineExtensionForm::Inline,
                    'div' => BlockExtensionForm::Div,
                    'fence' => BlockExtensionForm::Fence,
                    default => throw new InvalidArgumentException('Unknown hook form: ' . $form),
                };
                $definitions[] = new ExtensionDefinition(
                    $qualified,
                    '1',
                    [],
                    matcher: new Matcher($kind, $name),
                    transform: static fn (Claim $claim): TypedNode => self::transformHook($claim, $qualified),
                    renderer: fn (TypedNode $node, RenderHost $host): OutputNode => $this->renderHook($node, $host, $form, $name, $hooks),
                    trustedRaw: true,
                );
            }
        }

        return $definitions;
    }

    private static function transformHook(Claim $claim, string $qualified): TypedNode
    {
        $core = $claim->typedNode();
        if ($core instanceof InlineExtension) {
            return new InlineExtension(
                $core->children,
                $qualified,
                '1',
                fallback: $claim->fallbackInlines(),
                attrs: $core->attrs,
                source: $core->source,
            );
        }
        if ($core instanceof Div && $claim->source instanceof BlockExtensionSource) {
            return new BlockExtension(
                $core->children,
                $qualified,
                [$core],
                '1',
                attrs: $core->attrs,
                source: $claim->source,
            );
        }
        if ($core instanceof BlockContent && $claim->source instanceof BlockExtensionSource) {
            return new BlockExtension([], $qualified, [$core], '1', source: $claim->source);
        }

        throw new InvalidArgumentException('A Shopware hook requires inline, div or fence content.');
    }

    /**
     * @param \MarkupCarve\Carve\Ast\Node $node
     * @param \MarkupCarve\Carve\Extension\RenderHost $host
     * @param string $form
     * @param string $name
     * @param array<\Closure(\MarkupCarve\Shopware\Service\CarveHookCall): (\MarkupCarve\Carve\Extension\Output\OutputNode|string|null)> $hooks
     */
    private function renderHook(TypedNode $node, RenderHost $host, string $form, string $name, array $hooks): OutputNode
    {
        $call = new CarveHookCall($form, $name, $node, $host, $this->activeRenderOptions ?? $this->options());
        foreach ($hooks as $hook) {
            $html = $hook($call);
            if ($html !== null) {
                return $html instanceof OutputNode ? $html : new Raw($html);
            }
        }

        return $call->fallback();
    }

    /**
     * The core node a hook claimed, rebuilt from its extension node; null for any other node.
     */
    public static function claimed(TypedNode $node): ?TypedNode
    {
        if (!$node instanceof InlineExtension && !$node instanceof BlockExtension) {
            return null;
        }
        if (!str_starts_with($node->name, self::NAMESPACE . '.')) {
            return null;
        }
        if ($node instanceof BlockExtension) {
            $core = $node->fallback[0] ?? null;

            return $core instanceof Div ? $core->withChildren($node->children) : ($core instanceof TypedNode ? $core : null);
        }

        return new InlineExtension($node->children, $node->source->name ?? $node->name, attrs: $node->attrs, source: $node->source);
    }
}
