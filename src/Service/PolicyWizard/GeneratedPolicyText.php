<?php

declare(strict_types=1);

namespace App\Service\PolicyWizard;

use App\Entity\PolicyTemplate;

/**
 * What people see of a generated policy outside its full text: the name (the template's title, not the
 * synthetic file name) and the summary in lists and the acknowledgement inbox (plain text, no Markdown).
 */
final class GeneratedPolicyText
{
    /** The translated template title; the file name when the text is missing (it comes back as its key). */
    public static function name(string $title, PolicyTemplate $template, string $fallback): string
    {
        return $title !== '' && $title !== $template->getTitleTranslationKey() ? $title : $fallback;
    }

    /** The first prose paragraph as plain text: headings, the norm-anchor quote, lists and tables are skipped. */
    public static function summary(string $body): string
    {
        foreach (preg_split('/\R{2,}/u', trim($body)) ?: [] as $paragraph) {
            // Heading lines above the prose ("## 1. Zweck\nDiese Richtlinie ..."); a lone heading leaves nothing.
            $paragraph = trim((string) preg_replace('/^(#[^\n]*(\n|$))+/u', '', trim($paragraph)));
            if ($paragraph === '' || preg_match('/^(>|\||[-*+] |\d+\. )/u', $paragraph) === 1) {
                continue;
            }

            return trim((string) preg_replace(['/\*\*|__|`/u', '/\s+/u'], ['', ' '], $paragraph));
        }

        return '';
    }
}
