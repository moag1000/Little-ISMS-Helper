<?php

declare(strict_types=1);

namespace App\Service\PolicyWizard\SectionExtension;

/**
 * Where an added section goes in a generated policy body.
 *
 * Most policy texts end with a short closing note after a `---` rule (cross references, the
 * "appropriate to the purpose" line). A norm supplement belongs to the rules, not behind that
 * note, so it is inserted in front of it; a body without such a note gets it appended.
 */
final class PolicyBodyComposer
{
    /** A closing note is the text after the last `---` line, at most this long and without a heading. */
    private const int CLOSING_NOTE_MAX_LENGTH = 1500;

    public static function insertBeforeClosingNote(string $body, string $block): string
    {
        $body = rtrim($body);
        $block = trim($block);
        if ($block === '') {
            return $body . "\n";
        }

        $position = strrpos("\n" . $body, "\n---\n");
        if ($position !== false) {
            $note = substr($body, $position + 4);
            if (strlen($note) <= self::CLOSING_NOTE_MAX_LENGTH && preg_match('/^#/m', $note) !== 1) {
                return rtrim(substr($body, 0, $position)) . "\n\n" . $block . "\n\n---\n" . ltrim($note) . "\n";
            }
        }

        return $body . "\n\n" . $block . "\n";
    }
}
