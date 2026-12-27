<?php

declare(strict_types=1);

namespace MarkupCarve\Shopware\Service;

/**
 * The line starts of one source, so locating many diagnostics does not rescan it for each.
 */
final class CarveLineIndex
{
    /**
     * @var list<int>
     */
    private readonly array $starts;

    public function __construct(private readonly string $source)
    {
        $starts = [0];
        for ($at = strpos($source, "\n"); $at !== false; $at = strpos($source, "\n", $at + 1)) {
            $starts[] = $at + 1;
        }
        $this->starts = $starts;
    }

    /**
     * @return array{int, int, int} The offset held inside the source, its line and its character column.
     */
    public function locate(int $offset): array
    {
        $offset = max(0, min($offset, strlen($this->source)));
        $low = 0;
        $high = count($this->starts) - 1;
        while ($low < $high) {
            $middle = intdiv($low + $high + 1, 2);
            if ($this->starts[$middle] <= $offset) {
                $low = $middle;
            } else {
                $high = $middle - 1;
            }
        }
        $start = $this->starts[$low];

        return [$offset, $low + 1, mb_strlen(substr($this->source, $start, $offset - $start), 'UTF-8') + 1];
    }
}
