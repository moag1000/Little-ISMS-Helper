<?php

declare(strict_types=1);

namespace App\Twig;

use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;

/**
 * Prints a status or level word the way the user reads it: `in_progress` → "In Bearbeitung". One table
 * (translations/status_words.*), the same words as {@see StatusVocabulary}. A word that is not in the table
 * is made readable ("some_value" → "Some value"), never printed as the stored value.
 */
final class StatusLabelExtension
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    /**
     * $strict: only a word that is in the table is replaced, anything else (a name, a number, markup) is returned
     * unchanged. The pill and badge components use this, so a user's own tag "prod" stays "prod".
     */
    #[AsTwigFilter('status_label')]
    public function label(mixed $value, bool $strict = false): mixed
    {
        if ($value instanceof \BackedEnum) {
            $value = $value->value;
        }
        if (!\is_string($value) && !\is_int($value)) {
            return $strict ? $value : '';
        }
        $word = trim((string) $value);
        if ($word === '') {
            return $strict ? $value : '';
        }
        $key = 'status_word.' . strtolower($word);
        $label = $this->translator->trans($key, [], 'status_words');
        if ($label !== $key && $label !== '') {
            return $label;
        }

        return $strict ? $value : ucfirst(str_replace('_', ' ', $word));
    }

    /** Industry and profile names (translations/industries.*); a value that is not in the table is returned unchanged. */
    #[AsTwigFilter('industry_label')]
    public function industry(mixed $value): mixed
    {
        if (!\is_string($value) || $value === '') {
            return $value;
        }
        $key = 'industry.' . strtolower($value);
        $label = $this->translator->trans($key, [], 'industries');

        return $label !== $key && $label !== '' ? $label : $value;
    }
}
