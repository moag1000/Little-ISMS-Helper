<?php

declare(strict_types=1);

namespace App\Twig;

use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * The one way to print amounts and counts, in the language of the page:
 *
 *   {{ 25900|fa_money }}        → "25.900 €" (de)   "€25,900" (en)
 *   {{ 1500|fa_money(2) }}      → "1.500,00 €" (de)
 *   {{ 3.5|fa_number(1) }}      → "3,5" (de)        "3.5" (en)
 *   {{ x|fa_money(2, 'de') }}   → a report that is German whatever the reader's language (authority reports)
 *
 *   {{ 65.43|fa_percent }}      → "65,4 %" (de)     "65.4 %" (en); {{ 65|fa_percent }} → "65 %"
 *
 * `number_format(…, '.', ',')` in a template is always one language's separators: on a German page it printed "3.5" days.
 */
final class NumberFormatExtension extends AbstractExtension
{
    public function __construct(private readonly ?RequestStack $requestStack = null)
    {
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('fa_money', $this->money(...)),
            new TwigFilter('fa_number', $this->number(...)),
            new TwigFilter('fa_percent', $this->percent(...)),
        ];
    }

    public function money(mixed $value, int $decimals = 0, ?string $locale = null, string $currency = 'EUR'): string
    {
        if (!is_numeric($value)) {
            return '';
        }
        $formatter = new \NumberFormatter($this->locale($locale), \NumberFormatter::CURRENCY);
        $formatter->setAttribute(\NumberFormatter::FRACTION_DIGITS, $decimals);

        return (string) $formatter->formatCurrency((float) $value, $currency);
    }

    /** With $trim a whole value has no decimals at all ("0 Tage", not "0,0 Tage"); without it the decimals are fixed (tables, money). */
    public function number(mixed $value, int $decimals = 0, ?string $locale = null, bool $trim = false): string
    {
        if (!is_numeric($value)) {
            return '';
        }
        $formatter = new \NumberFormatter($this->locale($locale), \NumberFormatter::DECIMAL);
        $formatter->setAttribute(\NumberFormatter::MIN_FRACTION_DIGITS, $trim ? 0 : $decimals);
        $formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, $decimals);

        return (string) $formatter->format((float) $value);
    }

    /** A percentage in the notation of the page: "65,4 %" (de), "65.4%" (en); a whole value has no decimals ("65 %"). */
    public function percent(mixed $value, int $maxDecimals = 1, ?string $locale = null): string
    {
        if (!is_numeric($value)) {
            return '';
        }
        $formatter = new \NumberFormatter($this->locale($locale), \NumberFormatter::DECIMAL);
        $formatter->setAttribute(\NumberFormatter::MIN_FRACTION_DIGITS, 0);
        $formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, $maxDecimals);
        $locale = $this->locale($locale);

        return $formatter->format((float) $value) . (str_starts_with($locale, 'en') ? '%' : "\u{a0}%");
    }

    private function locale(?string $explicit): string
    {
        return $explicit ?? $this->requestStack?->getCurrentRequest()?->getLocale() ?? 'de';
    }
}
