<?php

declare(strict_types=1);

namespace App\Translation;

use App\Twig\NumberFormatExtension;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\HttpKernel\CacheWarmer\WarmableInterface;
use Symfony\Component\Translation\MessageCatalogueInterface;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * One door for percentages in translated texts (#1831).
 *
 * A text like "%pct% %" or "%pct%%" (the percent sign written behind the placeholder) printed whatever the
 * caller passed: "65.4 %" on a German page. The number is now written in the notation of the page
 * ("65,4 %" / "65.4%") and the percent sign of the text is dropped, so no caller and no text has to
 * know the notation. Texts whose placeholder is not followed by a percent sign, plural texts ("a|b") and
 * ICU messages are passed on untouched.
 */
#[AsDecorator(decorates: 'translator')]
final class PercentPlaceholderTranslator implements TranslatorInterface, TranslatorBagInterface, LocaleAwareInterface, WarmableInterface
{
    /** "%key%" directly followed by an optional space and one or two percent signs that do not open another placeholder. */
    private const PERCENT_AFTER_PLACEHOLDER = '/(%\w+%) ?%{1,2}(?!\w+%)/';

    private readonly NumberFormatExtension $numbers;

    public function __construct(
        #[AutowireDecorated]
        private readonly TranslatorInterface&TranslatorBagInterface&LocaleAwareInterface $inner,
    ) {
        $this->numbers = new NumberFormatExtension();
    }

    public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
    {
        if ($parameters === []) {
            return $this->inner->trans($id, $parameters, $domain, $locale);
        }

        $message = $this->rawMessage($id, $domain ?? 'messages', $locale);
        if ($message === null || !str_contains($message, '%') || str_contains($message, '|') || str_contains($message, '{')) {
            return $this->inner->trans($id, $parameters, $domain, $locale);
        }

        $locale ??= $this->inner->getLocale();
        $changed = false;
        $message = (string) preg_replace_callback(
            self::PERCENT_AFTER_PLACEHOLDER,
            function (array $m) use (&$parameters, &$changed, $locale): string {
                $value = $parameters[$m[1]] ?? null;
                if (!\is_int($value) && !\is_float($value) && !(\is_string($value) && is_numeric($value))) {
                    return $m[0];
                }
                $parameters[$m[1]] = $this->numbers->percent($value, 1, $locale);
                $changed = true;

                return $m[1];
            },
            $message,
        );

        return $changed ? strtr($message, $parameters) : $this->inner->trans($id, $parameters, $domain, $locale);
    }

    public function getLocale(): string
    {
        return $this->inner->getLocale();
    }

    public function setLocale(string $locale): void
    {
        $this->inner->setLocale($locale);
    }

    public function getCatalogue(?string $locale = null): MessageCatalogueInterface
    {
        return $this->inner->getCatalogue($locale);
    }

    public function getCatalogues(): array
    {
        return $this->inner->getCatalogues();
    }

    public function warmUp(string $cacheDir, ?string $buildDir = null): array
    {
        return $this->inner instanceof WarmableInterface ? $this->inner->warmUp($cacheDir, $buildDir) : [];
    }

    private function rawMessage(string $id, string $domain, ?string $locale): ?string
    {
        $catalogue = $this->inner->getCatalogue($locale);
        if (!$catalogue->has($id, $domain)) {
            return null;
        }

        return $catalogue->get($id, $domain);
    }
}
