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
     * @param array<string> $adopted
     * @return array<string, array<string, list<int>>> norm => reference => sections
     */
    public function rowsFor(string $topic, array $adopted): array
    {
        $norms = WovenPolicyText::withDerived($adopted); // a DORA entity's text has no NIS-2 rows
        $rows = array_filter(
            $this->all()[$topic] ?? [],
            static fn (string $norm): bool => $norm === 'iso27001' || \in_array($norm, $norms, true),
            ARRAY_FILTER_USE_KEY,
        );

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
