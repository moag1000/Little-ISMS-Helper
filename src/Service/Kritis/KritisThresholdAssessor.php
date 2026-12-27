<?php

declare(strict_types=1);

namespace App\Service\Kritis;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;

/**
 * Threshold check of the plant categories of the BSI-KritisV (annexes 1 to 5, part 3, columns B to D).
 *
 * "Reaches or exceeds" the threshold means value >= threshold; with several criteria in one category one is enough.
 * A threshold of 0 is a characteristic (for example black-start plant): the criterion holds as soon as a value above 0 is
 * entered for it. Without a value for every criterion the answer is "open", never "not reached". The result is a
 * proposal: whether an organisation operates a critical facility is decided by the responsible person, who also
 * determines the supply level for the past calendar year by 31 March (part 1 of the annex).
 *
 * Annexes 1 to 9 are in the catalogue. A criterion with `flag` is a characteristic without a number (yes = 1, no = 0).
 */
final class KritisThresholdAssessor
{
    /** @var array{sectors: array<string, int>, categories: list<array{id: string, annex: int, code: string, name: string, group: string, part?: int, criteria: list<array{text: string, threshold: int|float, flag?: bool}>}>}|null */
    private ?array $catalogue = null;

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /** @return array<string, int> sector key => annex number */
    public function sectors(): array
    {
        return $this->load()['sectors'];
    }

    /** @return list<array{id: string, annex: int, code: string, name: string, group: string, part?: int, criteria: list<array{text: string, threshold: int|float, flag?: bool}>}> */
    public function categories(): array
    {
        return $this->load()['categories'];
    }

    /** @return array{id: string, annex: int, code: string, name: string, group: string, part?: int, criteria: list<array{text: string, threshold: int|float, flag?: bool}>}|null */
    public function category(string $id): ?array
    {
        foreach ($this->categories() as $category) {
            if ($category['id'] === $id) {
                return $category;
            }
        }

        return null;
    }

    /** @param array<int, int|float|null> $values value per criterion index; null or missing = not stated */
    public function assess(string $categoryId, array $values): ?KritisThresholdResult
    {
        $category = $this->category($categoryId);
        if ($category === null) {
            return null;
        }

        $hits = [];
        $missing = [];
        foreach ($category['criteria'] as $index => $criterion) {
            $value = $values[$index] ?? null;
            if ($value === null || $value < 0) {
                $missing[] = $index;
            } elseif ($value >= $criterion['threshold'] && $value > 0) {
                $hits[] = $index;
            }
        }

        $status = match (true) {
            $hits !== [] => KritisThresholdResult::REACHED,
            $missing === [] => KritisThresholdResult::NOT_REACHED,
            default => KritisThresholdResult::OPEN,
        };

        return new KritisThresholdResult(
            $status,
            $hits,
            $missing,
            sprintf('Anhang %d Teil %d Nr. %s BSI-KritisV', $category['annex'], $category['part'] ?? 3, $category['code']),
        );
    }

    /** @return array{sectors: array<string, int>, categories: list<array{id: string, annex: int, code: string, name: string, group: string, part?: int, criteria: list<array{text: string, threshold: int|float, flag?: bool}>}>} */
    private function load(): array
    {
        if ($this->catalogue === null) {
            /** @var array{sectors: array<string, int>, categories: list<array{id: string, annex: int, code: string, name: string, group: string, criteria: list<array{text: string, threshold: int|float}>}>} $data */
            $data = Yaml::parseFile($this->projectDir . '/config/kritis_categories.yaml');
            $this->catalogue = $data;
        }

        return $this->catalogue;
    }
}
