<?php

declare(strict_types=1);

namespace App\Service\Authority;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Turns the gaps of {@see DoraRoiCsvExporter} into the preflight list: what is missing, for which record,
 * and the page where it is maintained. A gap that names a record links to that record's edit page; the
 * organisation's own details go to its compliance settings; an empty template goes to the list that fills it.
 */
final class DoraRoiGapPresenter
{
    /** Where an entirely empty template is filled. */
    private const array TEMPLATE_LISTS = [
        'B_06.01' => 'app_business_process_index',
    ];

    public function __construct(private readonly UrlGeneratorInterface $urls)
    {
    }

    /**
     * @param list<array{template: string, column: string, reason: string, subject: string, ref: string}> $gaps
     * @return list<array{template: string, column: string, reason: string, subject: string, url: string}>
     */
    public function present(array $gaps): array
    {
        $rows = [];
        foreach ($gaps as $gap) {
            $rows[] = [
                'template' => $gap['template'],
                'column' => $gap['column'],
                'reason' => $gap['reason'],
                'subject' => $gap['subject'],
                'url' => $this->url($gap),
                'route' => $this->route($gap),
            ];
        }

        return $rows;
    }

    /** @param array{template: string, column: string, reason: string, subject: string, ref: string} $gap */
    private function url(array $gap): string
    {
        [$route, $params] = $this->target($gap);

        return $this->urls->generate($route, $params);
    }

    /**
     * The route behind the link, so the page can show the link only to people it opens for (#1669): the
     * organisation's own details are the administration's to maintain, a compliance manager sees who is responsible.
     *
     * @param array{template: string, column: string, reason: string, subject: string, ref: string} $gap
     */
    private function route(array $gap): string
    {
        return $this->target($gap)[0];
    }

    /**
     * @param array{template: string, column: string, reason: string, subject: string, ref: string} $gap
     * @return array{0: string, 1: array<string, int>}
     */
    private function target(array $gap): array
    {
        [$type, $id] = array_pad(explode(':', $gap['ref'], 2), 2, '');
        if ($id !== '' && ctype_digit($id)) {
            if ($type === 'supplier') {
                return ['app_supplier_edit', ['id' => (int) $id]];
            }
            if ($type === 'business_process') {
                return ['app_business_process_edit', ['id' => (int) $id]];
            }
        }
        if (str_starts_with($gap['template'], 'B_01.')) {
            return ['admin_tenant_compliance_settings_current', []];
        }

        return [self::TEMPLATE_LISTS[$gap['template']] ?? 'app_supplier_index', []];
    }
}
