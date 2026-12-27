<?php

declare(strict_types=1);

namespace MarkupCarve\Shopware\Tests\Resources;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Runs the storefront overrides against a stand-in parent, since the plugin's CI installs no Storefront.
 */
class StorefrontTemplatesTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function productTemplates(): array
    {
        return [
            'listing' => ['component/product/description.html.twig', 'component_product_description_content_text'],
            'detail' => ['page/product-detail/description.html.twig', 'page_product_detail_description'],
        ];
    }

    #[DataProvider('productTemplates')]
    public function testOnlyNonBlankCarveReplacesTheDescription(string $template, string $block): void
    {
        $render = fn (?string $source): string => $this->render($template, $block, 'replace', ['product' => ['customFields' => ['carve_body' => $source]]]);

        self::assertSame('Original', $render(null));
        self::assertSame('Original', $render(" \n "));
        self::assertStringContainsString('[0]', $render('0'));
        self::assertStringNotContainsString('Original', $render('0'));
    }

    public function testCategoryPlacementSkipsBlankCarve(): void
    {
        $render = fn (string $source): string => $this->render('page/content/index.html.twig', 'page_content_blocks', 'before', ['page' => ['category' => ['customFields' => ['carve_category_body' => $source]]]]);

        self::assertSame('Original', $render(" \n "));
        self::assertStringContainsString('[0]', $render('0'));
    }

    /**
     * @param string $template
     * @param string $block
     * @param string $placement
     * @param array<string, mixed> $variables
     */
    private function render(string $template, string $block, string $placement, array $variables): string
    {
        $source = (string)file_get_contents(__DIR__ . '/../../src/Resources/views/storefront/' . $template);
        $twig = new Environment(new ArrayLoader([
            'parent' => '{% block ' . $block . ' %}Original{% endblock %}',
            'child' => (string)preg_replace('/\{% sw_extends [^%]+%\}/', "{% extends 'parent' %}", $source),
        ]));
        $twig->addFunction(new TwigFunction('config', static fn (string $key): string => $placement));
        $twig->addFilter(new TwigFilter('carve_ctx', static fn (string $carve, mixed $context): string => '[' . $carve . ']'));

        return trim($twig->render('child', $variables + ['context' => null]));
    }
}
