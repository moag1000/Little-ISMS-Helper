<?php

declare(strict_types=1);

namespace App\Service\Setup;

use App\Service\FrameworkApplicabilityService;

/**
 * Setup wizard step 8: which compliance frameworks are "must / should / may" for the
 * organisation, what is pre-selected, and what the final selection contains.
 */
final class SetupFrameworkSelection
{
    public function __construct(private readonly FrameworkApplicabilityService $applicabilityService)
    {
    }

    /**
     * @param list<string> $industries
     * @return array{
     *   classification: array<string, array{bucket: string, reason_key: string}>,
     *   mandatory: list<string>,
     *   recommended: list<string>,
     *   optional: list<string>,
     *   preselected: list<string>
     * } preselected = mandatory + recommended (default of the form)
     */
    public function classify(array $industries, string $employeeCount, string $country): array
    {
        $classification = $this->applicabilityService->classifyAll($industries, $employeeCount, $country);
        $mandatory = $this->applicabilityService->codesForBucket($classification, FrameworkApplicabilityService::BUCKET_MANDATORY);
        $recommended = $this->applicabilityService->codesForBucket($classification, FrameworkApplicabilityService::BUCKET_RECOMMENDED);
        $optional = $this->applicabilityService->codesForBucket($classification, FrameworkApplicabilityService::BUCKET_OPTIONAL);

        return [
            'classification' => $classification,
            'mandatory' => $mandatory,
            'recommended' => $recommended,
            'optional' => $optional,
            'preselected' => array_values(array_unique(array_merge($mandatory, $recommended))),
        ];
    }

    /**
     * Server-side final selection: mandatory codes are always in (disabled inputs are not
     * posted, so a tampered DOM must not drop regulatory frameworks), and so is ISO27001.
     *
     * @param list<string> $selected
     * @param list<string> $mandatory
     * @return list<string>
     */
    public function finalize(array $selected, array $mandatory): array
    {
        foreach ($mandatory as $code) {
            if (!in_array($code, $selected, true)) {
                $selected[] = $code;
            }
        }
        if (!in_array('ISO27001', $selected, true)) {
            $selected[] = 'ISO27001';
        }

        return $selected;
    }
}
