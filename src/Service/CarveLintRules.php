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
     * @param list<string> $invalid Lines that name no lint rule, no on/off state, or turn a platform rule on; they are skipped.
     */
    public function __construct(public array $states = [], public array $invalid = [])
    {
    }

    public static function fromConfig(mixed $value): self
    {
        $states = [];
        $invalid = [];
        foreach (preg_split('/\r\n|\r|\n/', is_string($value) ? $value : '') ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $parts = array_map('trim', explode('=', $line, 2));
            $rule = LintRule::tryFrom($parts[0]);
            $state = RuleState::tryFrom(strtolower($parts[1] ?? ''));
            // Platform rules also need a `platforms` option that Shopware never sets, so `on` would do nothing.
            if ($rule === null || $state === null || ($state === RuleState::On && str_starts_with($rule->value, 'platform-'))) {
                $invalid[] = $line;

                continue;
            }
            $states[$rule->value] = $state;
        }

        return new self($states, $invalid);
    }
}
