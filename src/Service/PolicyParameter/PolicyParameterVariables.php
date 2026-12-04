<?php

declare(strict_types=1);

namespace App\Service\PolicyParameter;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Turns resolved parameter values into a {interpolate-key => value} map for the
 * policy document renderer (enum values as their translated words). Only params whose catalog entry declares
 * `template_slot.interpolate` contribute. Missing values fall back to the
 * catalog default.
 */
final readonly class PolicyParameterVariables
{
    public function __construct(
        private PolicyParameterCatalog $catalog,
        // Enum values are words for the text ("alle Benutzerkonten"), not keys ("all").
        private ?TranslatorInterface $translator = null,
    ) {
    }

    /**
     * @param array<string, mixed> $resolvedValues param-key => effective value
     *
     * @return array<string, mixed> interpolate-key => value
     */
    public function build(array $resolvedValues): array
    {
        $out = [];
        foreach ($this->catalog->all() as $key => $def) {
            $interpolate = $def->templateSlot['interpolate'] ?? null;
            if ($interpolate === null) {
                continue;
            }
            $out[(string) $interpolate] = $this->words($key, $def->type, $resolvedValues[$key] ?? $def->default);
        }

        return $out;
    }

    private function words(string $key, string $type, mixed $value): mixed
    {
        if ($type !== 'enum' || $this->translator === null || !is_scalar($value)) {
            return $value;
        }
        $id = 'annex.value_label.' . $key . '.' . $value;
        $label = $this->translator->trans($id, [], 'policy_wizard');

        return $label === $id ? $value : $label;
    }
}
