<?php

declare(strict_types=1);

namespace App\Service\Privacy;

use App\Entity\ProcessingActivity;
use App\Entity\Tenant;
use App\Repository\ProcessingActivityRepository;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The one place that decides what the Art. 30 GDPR register prints.
 *
 * Every export of the register (VVT PDF, BfDI XLSX / CSV / PDF, the plain CSV and its async job)
 * takes its header block, its rows and its wording from here, so a mandatory item cannot be
 * missing in one format and present in another. `tests/Service/Privacy/Art30CompletenessTest`
 * lists the mandatory items per paragraph and checks every export variant against them.
 *
 * Wording follows the translator's locale: request locale in the UI, the dispatcher's locale in
 * jobs (`JobLocale`), the schedule's language in scheduled reports.
 *
 * Art. 30(1): controller, joint controller, representative, DPO (a), purposes (b), data subjects
 * and data categories (c), recipients (d), third countries and safeguards (e), erasure periods (f),
 * technical and organisational measures (g).
 * Art. 30(2): processor, each controller it acts for, categories of processing, transfers, measures.
 */
final class Art30Register
{
    /** Keys of the controller block (Art. 30(1)(a)), in print order. */
    public const HEADER_KEYS = [
        'controller', 'address', 'contact', 'legal_representative',
        'dpo', 'dpo_deputy', 'dpo_register', 'eu_representative',
    ];

    /** Keys of one processor-register row (Art. 30(2)), in print order. */
    public const PROCESSOR_KEYS = ['processor', 'client', 'categories', 'third_country', 'tom', 'subprocessors'];

    /** Fixed wording language; null follows the translator (request, job or schedule language). */
    private ?string $locale = null;

    public function __construct(
        private readonly ProcessingActivityRepository $processingActivityRepository,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * Same register with fixed wording, e.g. 'de' for the BfDI format addressed to the German authority.
     */
    public function inLocale(string $locale): static
    {
        $copy = clone $this;
        $copy->locale = $locale;

        return $copy;
    }

    /**
     * Published activities in the controller role (Art. 30(1)) — what an authority may be shown.
     * Drafts, activities in review and archived ones are not part of the register.
     *
     * @return list<ProcessingActivity>
     */
    public function controllerActivities(Tenant $tenant): array
    {
        return array_values(array_filter(
            $this->processingActivityRepository->findActiveByTenant($tenant),
            static fn (ProcessingActivity $a): bool => !$a->isProcessor(),
        ));
    }

    /**
     * Published activities carried out for another controller (Art. 30(2)).
     *
     * @return list<ProcessingActivity>
     */
    public function processorActivities(Tenant $tenant): array
    {
        return array_values(array_filter(
            $this->processingActivityRepository->findActiveByTenant($tenant),
            static fn (ProcessingActivity $a): bool => $a->isProcessor(),
        ));
    }

    /**
     * Controller block, Art. 30(1)(a): name, address, contact, legal representative, DPO,
     * EU representative. Missing data is null so a format can show the gap.
     *
     * @return array<string, string|null>
     */
    public function header(Tenant $tenant): array
    {
        $name = $this->filled($tenant->getLegalName()) ?? $this->filled($tenant->getName());
        $form = $this->filled($tenant->getLegalForm());
        if ($name !== null && $form !== null && !str_contains($name, $form)) {
            $name .= ' ' . $form;
        }

        $city = trim(($tenant->getAddressPostalCode() ?? '') . ' ' . ($tenant->getAddressCity() ?? ''));
        $dpo = $this->filled($tenant->getDpoContactName());
        if ($dpo !== null && $tenant->isDpoExternal()) {
            $dpo .= ' (' . $this->t('art30.external') . ')';
        }

        $appointed = $tenant->getDpoAppointmentDate();
        $notified = $tenant->getDpoAuthorityNotifiedAt();

        return [
            'controller' => $name,
            'address' => $this->join(', ', [$tenant->getAddressStreet(), $city, $tenant->getAddressCountry()]),
            'contact' => $this->join(' · ', [$tenant->getControllerEmail(), $tenant->getControllerPhone()]),
            'legal_representative' => $this->filled($tenant->getLegalRepresentative()),
            'dpo' => $this->join(' · ', [$dpo, $tenant->getDpoContactEmail()]),
            'dpo_deputy' => $this->filled($tenant->getDpoDeputyName()),
            'dpo_register' => $appointed === null && $notified === null ? null : implode(' / ', [
                $appointed?->format('d.m.Y') ?? '—',
                $notified?->format('d.m.Y') ?? '—',
            ]),
            'eu_representative' => $this->join(' / ', [$tenant->getRepresentativeName(), $tenant->getRepresentativeContact()]),
        ];
    }

    /**
     * The whole controller block as one text, one line per filled item.
     */
    public function headerText(Tenant $tenant, bool $withLabels = false): string
    {
        $lines = [];
        foreach ($this->header($tenant) as $key => $value) {
            if ($value === null) {
                continue;
            }
            $lines[] = $withLabels ? $this->t('art30.header.' . $key) . ': ' . $value : $value;
        }

        return implode("\n", $lines);
    }

    /** Art. 30(1)(a): "gegebenenfalls des gemeinsam mit ihm Verantwortlichen" (Art. 26). */
    public function jointControllers(ProcessingActivity $activity): string
    {
        if (!$activity->getIsJointController()) {
            return '';
        }

        $parts = [];
        foreach ($activity->getJointControllerDetails() ?? [] as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $line = (string) ($entry['name'] ?? '');
            if (!empty($entry['contact'])) {
                $line .= ' (' . $entry['contact'] . ')';
            }
            if (!empty($entry['arrangement_reference'])) {
                $line .= ' — ' . $this->t('art30.arrangement') . ': ' . $entry['arrangement_reference'];
            }
            if (trim($line) !== '') {
                $parts[] = trim($line);
            }
        }

        return implode('; ', $parts);
    }

    /** Art. 6(1) basis in words (the stored key when it is not a known one). */
    public function legalBasis(ProcessingActivity $activity): string
    {
        $key = (string) $activity->getLegalBasis();
        if ($key === '') {
            return '—';
        }
        $id = 'processing_activity.legal_basis.' . $key;
        $text = $this->translator->trans($id, [], 'privacy', $this->locale);

        return $text === $id ? $key : $text;
    }

    /** Art. 30(1)(e): countries and the safeguards of Art. 46 / 49(1)(2); a missing country list is said so. */
    public function thirdCountry(ProcessingActivity $activity): string
    {
        if (!$activity->getHasThirdCountryTransfer()) {
            return $this->t('art30.no');
        }

        $countries = $activity->getThirdCountries() ?? [];
        $text = $this->t('art30.yes') . ' — ' . ($countries === [] ? $this->t('art30.countries_missing') : implode(', ', $countries));
        $safeguards = $this->filled($activity->getTransferSafeguards());

        return $safeguards === null ? $text : $text . '; ' . $this->t('art30.safeguards') . ': ' . $safeguards;
    }

    /** Art. 30(1)(f): period, days, legal basis of the period, period per data category. */
    public function retention(ProcessingActivity $activity): string
    {
        $text = $this->filled($activity->getRetentionPeriod()) ?? '—';
        if ($activity->getRetentionPeriodDays() !== null) {
            $text .= ' (' . $this->t('art30.days', ['%d%' => $activity->getRetentionPeriodDays()]) . ')';
        }
        $basis = $this->filled($activity->getRetentionLegalBasis());
        if ($basis !== null) {
            $text .= '; ' . $this->t('art30.retention_basis') . ': ' . $basis;
        }
        foreach ($activity->getRetentionPerCategory() ?? [] as $category => $period) {
            $text .= "\n" . $category . ': ' . $period;
        }

        return $text;
    }

    /**
     * Art. 30(1)(g): the measures as text plus every mapped control by number and name.
     *
     * @return list<array{id: string, name: string}>
     */
    public function controls(ProcessingActivity $activity): array
    {
        $controls = [];
        foreach ($activity->getImplementedControls() as $control) {
            $controls[] = ['id' => $control->getControlId() ?? '—', 'name' => $control->getName() ?? '—'];
        }

        return $controls;
    }

    public function measures(ProcessingActivity $activity): string
    {
        $lines = [];
        $text = $this->filled($activity->getTechnicalOrganizationalMeasures());
        if ($text !== null) {
            $lines[] = $text;
        }
        foreach ($this->controls($activity) as $control) {
            $lines[] = $control['id'] . ' ' . $control['name'];
        }

        return $lines === [] ? '—' : implode("\n", $lines);
    }

    /** Recipients, Art. 30(1)(d): categories first, then the named ones. */
    public function recipients(ProcessingActivity $activity): string
    {
        return $this->join('; ', [
            implode('; ', $activity->getRecipientCategories() ?? []),
            $activity->getRecipientDetails(),
        ]) ?? '—';
    }

    // ─── BfDI layout (Art. 30(1)) ────────────────────────────────────────────

    /**
     * Column keys of the BfDI controller register, in order.
     *
     * @return list<string>
     */
    public function bfdiKeys(): array
    {
        return ['controller', 'dpo', 'purposes', 'subjects', 'data', 'recipients', 'third_country', 'retention', 'tom', 'legal_basis'];
    }

    /** @return list<string> */
    public function bfdiColumns(): array
    {
        return array_map(fn (string $key): string => $this->t('art30.col.' . $key), $this->bfdiKeys());
    }

    /**
     * One register row; the controller and DPO cells carry the whole block, so every row stands alone.
     *
     * @return list<string>
     */
    public function bfdiRow(ProcessingActivity $activity, Tenant $tenant): array
    {
        $header = $this->header($tenant);
        $controller = array_filter([
            $header['controller'],
            $header['address'],
            $header['contact'],
            $header['legal_representative'] === null ? null : $this->t('art30.header.legal_representative') . ': ' . $header['legal_representative'],
            $header['eu_representative'] === null ? null : $this->t('art30.header.eu_representative') . ': ' . $header['eu_representative'],
            $this->jointControllers($activity) === '' ? null : $this->t('art30.joint') . ': ' . $this->jointControllers($activity),
        ]);
        $dpo = array_filter([
            $header['dpo'],
            $header['dpo_deputy'] === null ? null : $this->t('art30.header.dpo_deputy') . ': ' . $header['dpo_deputy'],
        ]);

        return [
            $controller === [] ? '—' : implode("\n", $controller),
            $dpo === [] ? '—' : implode("\n", $dpo),
            implode('; ', $activity->getPurposes()),
            implode('; ', $activity->getDataSubjectCategories()),
            implode('; ', $activity->getPersonalDataCategories()),
            $this->recipients($activity),
            $this->thirdCountry($activity),
            $this->retention($activity),
            $this->measures($activity),
            $this->legalBasis($activity),
        ];
    }

    // ─── Processor register (Art. 30(2)) ─────────────────────────────────────

    /** @return array<string, string> key => translated column title */
    public function processorColumns(): array
    {
        $columns = [];
        foreach (self::PROCESSOR_KEYS as $key) {
            $columns[$key] = $this->t('art30.processor.' . $key);
        }

        return $columns;
    }

    /**
     * Art. 30(2): (a) processor and each controller it acts for (with its DPO, as the activity names it),
     * (b) categories of processing per controller, (c) transfers with safeguards, (d) measures;
     * plus the sub-processors the activity names.
     *
     * @return array<string, string> PROCESSOR_KEYS => text
     */
    public function processorRow(ProcessingActivity $activity, Tenant $tenant): array
    {
        $header = $this->header($tenant);
        $subs = [];
        foreach ($activity->getProcessorSuppliers() as $supplier) {
            $subs[] = (string) $supplier->getName();
        }
        foreach ($activity->getProcessors() ?? [] as $entry) {
            if (is_array($entry) && !empty($entry['name'])) {
                $subs[] = (string) $entry['name'];
            }
        }

        $processor = array_filter([
            $header['controller'], $header['address'], $header['contact'], $header['dpo'],
            $header['eu_representative'] === null ? null : $this->t('art30.header.eu_representative') . ': ' . $header['eu_representative'],
        ]);

        return [
            'processor' => $processor === [] ? '—' : implode("\n", $processor),
            'client' => $this->filled($activity->getProcessorClientController()) ?? '—',
            'categories' => $this->join(': ', [$activity->getName(), implode('; ', $activity->getPurposes())]) ?? '—',
            'third_country' => $this->thirdCountry($activity),
            'tom' => $this->measures($activity),
            'subprocessors' => $subs === [] ? '—' : implode('; ', array_unique($subs)),
        ];
    }

    // ─── Plain CSV (all published activities, one row each) ──────────────────

    /** @return list<string> */
    public function csvHeader(): array
    {
        return array_map(fn (string $key): string => $this->t('art30.csv.' . $key), [
            'id', 'name', 'description', 'role', 'purposes', 'subjects', 'data', 'special', 'recipients', 'joint',
            'third_country', 'retention', 'legal_basis', 'tom', 'status', 'risk', 'dpia_required', 'dpia_done', 'completeness',
        ]);
    }

    /**
     * Row for {@see \App\Service\ProcessingActivityService::generateVVTExport()} data.
     *
     * @param array<string, mixed> $pa
     * @return list<string>
     */
    public function csvRow(array $pa): array
    {
        $yes = fn (mixed $v): string => $v ? $this->t('art30.yes') : $this->t('art30.no');
        $list = static fn (mixed $v): string => implode(', ', (array) $v);

        return [
            (string) ($pa['id'] ?? ''),
            (string) $pa['name'],
            (string) ($pa['description'] ?? ''),
            $this->t($pa['is_processor'] ? 'art30.role.processor' : 'art30.role.controller'),
            $list($pa['purposes']),
            $list($pa['data_subject_categories']),
            $list($pa['personal_data_categories']),
            $yes($pa['processes_special_categories']),
            (string) $pa['recipients_text'],
            (string) $pa['joint_controllers_text'],
            (string) $pa['third_country_text'],
            (string) $pa['retention_text'],
            (string) $pa['legal_basis_text'],
            (string) $pa['measures_text'],
            (string) $pa['status'],
            (string) ($pa['risk_level'] ?? ''),
            $yes($pa['requires_dpia']),
            $yes($pa['dpia_completed']),
            $pa['completeness_percentage'] . '%',
        ];
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    /** @param array<string, scalar> $params */
    public function t(string $id, array $params = []): string
    {
        return $this->translator->trans($id, $params, 'privacy', $this->locale);
    }

    private function filled(?string $value): ?string
    {
        $value = $value === null ? '' : trim($value);

        return $value === '' ? null : $value;
    }

    /** @param list<string|null> $parts */
    private function join(string $glue, array $parts): ?string
    {
        $parts = array_values(array_filter(array_map(fn (?string $p): ?string => $this->filled($p), $parts)));

        return $parts === [] ? null : implode($glue, $parts);
    }
}
