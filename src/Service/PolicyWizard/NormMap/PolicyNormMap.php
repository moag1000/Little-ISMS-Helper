<?php

declare(strict_types=1);

namespace App\Service\PolicyWizard\NormMap;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;

/**
 * Which requirement of which norm a policy topic covers, and in which section of its text
 * (`config/policy_norm_map.yaml`). A topic listed there is one text for every norm
 * ({@see WovenPolicyText}). It is the one answer to "which further norm does a policy cover": the generator weaves
 * from it, cross-coverage and the wizard's coverage checks count from it.
 */
final class PolicyNormMap
{
    /** References of the national NIS-2 reporting chain (rows of `nis2` that go with the `nis2_reporting` block). */
    public const array NIS2_REPORTING_REFERENCES = ['Art. 23', 'BSIG § 32'];

    /** @var array<string, array<string, array<string, list<int>>>>|null */
    private ?array $map = null;

    public function __construct(
        #[Autowire('%kernel.project_dir%/config/policy_norm_map.yaml')]
        private readonly string $file,
    ) {
    }

    public function covers(string $topic): bool
    {
        return isset($this->all()[$topic]);
    }

    /**
     * The rows of the adopted norms, in the order of the file (ISO first).
     *
     * @param list<string> $adopted
     * @return array<string, array<string, list<int>>> norm => reference => sections
     */
    public function rowsFor(string $topic, array $adopted): array
    {
        $rows = array_filter(
            $this->all()[$topic] ?? [],
            static fn (string $norm): bool => $norm === 'iso27001' || \in_array($norm, $adopted, true),
            ARRAY_FILTER_USE_KEY,
        );
        // The national NIS-2 reporting chain is not in a DORA entity's text ({@see WovenPolicyText::withDerived()}),
        // so its rows are not in the table either.
        if (isset($rows['nis2']) && !\in_array(WovenPolicyText::NIS2_REPORTING, WovenPolicyText::withDerived($adopted), true)) {
            $rows['nis2'] = array_diff_key($rows['nis2'], array_flip(self::NIS2_REPORTING_REFERENCES));
            if ($rows['nis2'] === []) {
                unset($rows['nis2']);
            }
        }

        return $rows;
    }

    /**
     * The topics whose text carries requirements of the norm.
     *
     * @return list<string>
     */
    public function topicsFor(string $norm): array
    {
        return array_keys(array_filter($this->all(), static fn (array $rows): bool => ($rows[$norm] ?? []) !== []));
    }

    /** @return array<string, array<string, array<string, list<int>>>> */
    public function all(): array
    {
        if ($this->map === null) {
            $parsed = Yaml::parseFile($this->file);
            $this->map = \is_array($parsed) ? $parsed : [];
        }

        return $this->map;
    }
}
