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
     * @param list<string> $adopted the norms of the run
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
     * @param list<string> $adopted
     */
    public static function resolveBlocks(string $body, array $adopted): string
    {
        $keep = static fn (array $m): string => \in_array($m[1], $adopted, true) ? $m[2] : '';
        $body = (string) preg_replace_callback('~^' . self::BLOCK . '\R~mu', static fn (array $m): string => ($text = $keep($m)) === '' ? '' : $text . "\n", $body);

        return (string) preg_replace_callback('~' . self::BLOCK . '~su', $keep, $body);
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
