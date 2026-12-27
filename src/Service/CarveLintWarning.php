<?php

declare(strict_types=1);

namespace MarkupCarve\Shopware\Service;

use MarkupCarve\Carve\Diagnostics\Diagnostic;

/**
 * One lint finding with a line and a character column, the shape the preview, commands and write guard report.
 */
final class CarveLintWarning
{
    public function __construct(
        public readonly int $line,
        public readonly int $column,
        public readonly string $rule,
        public readonly string $message,
        public readonly int $start,
        public readonly int $end,
        public readonly ?string $file = null,
    ) {
    }

    /**
     * @param \MarkupCarve\Carve\Diagnostics\Diagnostic $diagnostic
     * @param \MarkupCarve\Shopware\Service\CarveLineIndex|string $source The text the diagnostic's byte range points into; pass one index when locating several.
     * @param string|null $file
     */
    public static function fromDiagnostic(Diagnostic $diagnostic, CarveLineIndex|string $source, ?string $file = null): self
    {
        return self::at(
            $source,
            $diagnostic->range === null ? 0 : $diagnostic->range->startOffset,
            $diagnostic->range === null ? 0 : $diagnostic->range->endOffset,
            $diagnostic->code->value,
            $diagnostic->message,
            $file ?? $diagnostic->file,
        );
    }

    public static function at(CarveLineIndex|string $source, int $start, int $end, string $rule, string $message, ?string $file = null): self
    {
        [$start, $line, $column] = (is_string($source) ? new CarveLineIndex($source) : $source)->locate($start);

        return new self($line, $column, $rule, $message, $start, max($start, $end), $file);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $result = [
            'line' => $this->line,
            'column' => $this->column,
            'rule' => $this->rule,
            'message' => $this->message,
            'start' => $this->start,
            'end' => $this->end,
        ];
        if ($this->file !== null) {
            $result['file'] = $this->file;
        }

        return $result;
    }
}
