<?php

declare(strict_types=1);

namespace MarkupCarve\Shopware\Service;

use MarkupCarve\Carve\Option\LintRule;
use MarkupCarve\Carve\Option\RuleState;

/**
 * The `lintRules` setting: one `rule-id = on|off` line per rule.
 */
final readonly class CarveLintRules
{
    /**
     * @param array<string, \MarkupCarve\Carve\Option\RuleState> $states
     * @param list<string> $invalid Lines that name no lint rule or no on/off state; they are skipped.
     */
    public function __construct(public array $states = [], public array $invalid = [])
    {
    }

    public static function fromConfig(mixed $value): self
    {
        $states = [];
        $invalid = [];
        foreach (preg_split('/\R/', is_string($value) ? $value : '') ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $parts = array_map('trim', explode('=', $line, 2));
            $rule = LintRule::tryFrom($parts[0]);
            $state = RuleState::tryFrom(strtolower($parts[1] ?? ''));
            if ($rule === null || $state === null) {
                $invalid[] = $line;

                continue;
            }
            $states[$rule->value] = $state;
        }

        return new self($states, $invalid);
    }
}
