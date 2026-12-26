<?php

declare(strict_types=1);

namespace App\Service\PolicyWizard\NormMap;

use App\Entity\PolicyTemplate;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * One policy text for every norm (Michel, 2026-12-04): the norm references stand in one table
 * at the start, and what a further norm adds sits in the sentence it sharpens, written in the
 * text as `{{#dora}} … {{/dora}}` and kept only when the organisation adopted that norm. The
 * running text names no norm; an ISO-only organisation sees neither the other norms' sentences
 * nor their rows.
 */
final readonly class WovenPolicyText
{
    /** Derived block key, see {@see withDerived()}. */
    public const string NIS2_REPORTING = 'nis2_reporting';

    private const string BLOCK = '\{\{#([a-z0-9_]+)\}\}(.*?)\{\{/\1\}\}';

    public function __construct(
        private PolicyNormMap $map,
        private TranslatorInterface $translator,
    ) {
    }

    public function covers(PolicyTemplate $template): bool
    {
        return $template->getStandard() === 'iso27001' && $this->map->covers((string) $template->getTopic());
    }

    /**
     * @param array<string> $adopted the norms of the run
     * @return array{body: string, applied: list<string>} applied = the further norms woven in (tags, approval routing)
     */
    public function apply(PolicyTemplate $template, string $body, array $adopted): array
    {
        $rows = $this->map->rowsFor((string) $template->getTopic(), $adopted);
        $body = $this->insertAfterTitle(self::resolveBlocks($body, $adopted), $this->table($rows));

        return ['body' => $body, 'applied' => array_values(array_diff(array_keys($rows), ['iso27001']))];
    }

    /**
     * Keeps the blocks of adopted norms (without their markers) and drops the others. A block
     * that is a whole line (a list item) goes with its line break.
     *
     * @param array<string> $adopted
     */
    public static function resolveBlocks(string $body, array $adopted): string
    {
        $adopted = self::withDerived($adopted);
        $keep = static fn (array $m): string => \in_array($m[1], $adopted, true) ? $m[2] : '';
        $body = (string) preg_replace_callback('~^' . self::BLOCK . '\R~mu', static fn (array $m): string => ($text = $keep($m)) === '' ? '' : $text . "\n", $body);

        return (string) preg_replace_callback('~' . self::BLOCK . '~su', $keep, $body);
    }

    /**
     * The norm sets that apply to the text. Financial undertakings under DORA are excluded from §§ 30, 31, 32, 35, 36,
     * 38 and 39 BSIG (§ 28 Abs. 6 Nr. 1 BSIG, read at gesetze-im-internet.de, Stand: BSIG v. 2.12.2025, zuletzt
     * geändert durch Art. 2 G v. 30.11.2026, BGBl. 2026 I Nr. 364); DORA is lex specialis to Directive (EU) 2022/2555
     * (recital 16 of Regulation (EU) 2022/2554, Art. 4(1) of the Directive), and implementing regulation (EU) 2024/2690
     * covers other kinds of entities only. So with DORA adopted the NIS-2 blocks and rows are not in the text at all:
     * stacking them would give a financial entity duties it does not have (two reporting chains, § 30 measures).
     * `nis2_reporting` is derived for the NIS-2 text that holds the national reporting chain.
     *
     * @param array<string> $adopted
     * @return list<string>
     */
    public static function withDerived(array $adopted): array
    {
        if (\in_array('dora', $adopted, true)) {
            $adopted = array_values(array_diff($adopted, ['nis2', self::NIS2_REPORTING]));
        }
        if (\in_array('nis2', $adopted, true)) {
            $adopted[] = self::NIS2_REPORTING;
        }

        return array_values($adopted);
    }

    /** @param array<string, array<string, list<int>>> $rows */
    private function table(array $rows): string
    {
        $lines = [
            '## ' . $this->translator->trans('policy_wizard.document.norm_table.heading', [], 'policy_wizard'),
            '',
            sprintf(
                '| %s | %s | %s |',
                $this->translator->trans('policy_wizard.document.norm_table.norm', [], 'policy_wizard'),
                $this->translator->trans('policy_wizard.document.norm_table.reference', [], 'policy_wizard'),
                $this->translator->trans('policy_wizard.document.norm_table.sections', [], 'policy_wizard'),
            ),
            '|---|---|---|',
        ];
        foreach ($rows as $norm => $references) {
            $name = $this->translator->trans('policy_wizard.document.norm_table.standard.' . $norm, [], 'policy_wizard');
            foreach ($references as $reference => $sections) {
                $lines[] = sprintf('| %s | %s | %s |', $name, $reference, implode(', ', $sections));
                $name = '';
            }
        }

        return implode("\n", $lines);
    }

    private function insertAfterTitle(string $body, string $block): string
    {
        $parts = preg_split('/^(# [^\n]*\n)/mu', ltrim($body), 2, PREG_SPLIT_DELIM_CAPTURE);
        if (!\is_array($parts) || \count($parts) !== 3) {
            return $block . "\n\n" . ltrim($body);
        }

        return $parts[1] . "\n" . $block . "\n\n" . ltrim($parts[2]);
    }
}
