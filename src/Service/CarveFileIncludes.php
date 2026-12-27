<?php

declare(strict_types=1);

namespace MarkupCarve\Shopware\Service;

use MarkupCarve\Carve\Include\FileResolver;
use MarkupCarve\Carve\Include\IncludeFailure;
use MarkupCarve\Carve\Include\IncludeRequest;
use MarkupCarve\Carve\Include\IncludeResolver;
use MarkupCarve\Carve\Include\IncludeResponse;
use MarkupCarve\Carve\Option\Includes;

/**
 * Include options for a file named on the command line, the same for carve:render and carve:lint.
 */
final class CarveFileIncludes
{
    /**
     * @param string $root
     * @param string|null $source The canonical path of the file; null when the source has none.
     */
    public static function below(string $root, ?string $source): Includes
    {
        $prefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if ($source !== null && !str_starts_with($source, $prefix)) {
            // A relative directive resolves against the source's directory, which lies outside the root.
            return new Includes(new class implements IncludeResolver {
                public function resolve(IncludeRequest $request): IncludeResponse
                {
                    return new IncludeResponse(failure: IncludeFailure::OutsideRoot);
                }
            });
        }

        return new Includes(
            FileResolver::forRoot($root),
            $source === null ? null : str_replace(DIRECTORY_SEPARATOR, '/', substr($source, strlen($prefix))),
        );
    }
}
