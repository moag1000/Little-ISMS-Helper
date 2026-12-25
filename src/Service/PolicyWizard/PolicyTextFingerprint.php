<?php

declare(strict_types=1);

namespace App\Service\PolicyWizard;

use App\Entity\PolicyTemplate;
use App\Service\PolicyWizard\NormMap\WovenPolicyText;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Which wording of a policy template a generated document was made from: a hash of the template text in both
 * languages with the blocks of the adopted norms resolved (values not substituted, so a changed number is no text
 * change). Stored with the document as `_text_hash`; when the template is reworked later, the policy gets a revision
 * suggestion instead of silently keeping the old wording ({@see \App\Service\Suggestion\Kind\PolicyRevisionKind}).
 */
final class PolicyTextFingerprint
{
    private const array LOCALES = ['de', 'en'];

    /**
     * @param list<string> $adopted the norms of the run
     */
    public static function of(TranslatorInterface $translator, PolicyTemplate $template, array $adopted): string
    {
        $parts = [];
        foreach (self::LOCALES as $locale) {
            $text = PolicyTranslationDomains::translate(
                $translator,
                $template->getBodyTranslationKey() ?? '',
                $template->getStandard(),
                $locale,
            );
            $parts[] = WovenPolicyText::resolveBlocks((string) $text, $adopted);
        }

        return hash('sha256', implode("\n---\n", $parts));
    }
}
