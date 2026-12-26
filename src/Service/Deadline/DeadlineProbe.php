<?php

declare(strict_types=1);

namespace App\Service\Deadline;

use App\Entity\Tenant;
use DateTimeImmutable;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * One UNION ALL query that tells which deadline sources have at least one candidate record for the tenant
 * (W12). {@see ObligationInbox} hydrates only those. The query runs without Doctrine filters, so it can
 * only over-report (a "yes" the source later drops), never hide a record: the source's own query stays the
 * authority for what is shown.
 */
class DeadlineProbe
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * @param array<string, array{0: ExistenceProbe, 1: ?DateTimeImmutable}> $requests source slug => probe, horizon
     * @return array<string, true>|null slugs with a candidate; null = could not probe, run every source
     */
    public function candidates(Tenant $tenant, array $requests): ?array
    {
        $tenantId = $tenant->getId();
        if ($tenantId === null || $requests === []) {
            return null;
        }
        $connection = $this->entityManager->getConnection();
        $platform = $connection->getDatabasePlatform();
        $branches = [];
        $params = [];
        $types = [];
        $probed = [];
        foreach ($requests as $slug => [$probe, $horizon]) {
            $branch = $this->branch($slug, $probe, $horizon, $platform, $tenantId, $params, $types);
            if ($branch !== null) {
                $branches[] = $branch;
                $probed[] = $slug;
            }
        }
        if ($branches === []) {
            return null;
        }
        try {
            $hits = $connection->executeQuery(implode(' UNION ALL ', $branches), $params, $types)->fetchFirstColumn();
        } catch (\Throwable $e) {
            $this->logger->warning('Deadline probe failed, running every source', ['error' => $e->getMessage()]);

            return null;
        }
        $hit = array_fill_keys(array_map('strval', $hits), true);
        $result = [];
        foreach ($requests as $slug => $_) {
            // Sources that could not be probed count as candidates.
            if (!in_array($slug, $probed, true) || isset($hit[$slug])) {
                $result[$slug] = true;
            }
        }

        return $result;
    }

    /**
     * @param list<mixed> $params
     * @param list<ParameterType|string> $types
     */
    private function branch(string $slug, ExistenceProbe $probe, ?DateTimeImmutable $horizon, AbstractPlatform $platform, int $tenantId, array &$params, array &$types): ?string
    {
        if (preg_match('/^[A-Za-z0-9_.-]+$/', $slug) !== 1) {
            return null;
        }
        $metadata = $this->entityManager->getClassMetadata($probe->entityClass);
        if ($metadata->isInheritanceTypeJoined() || !$metadata->hasAssociation('tenant') || !$metadata->isSingleValuedAssociation('tenant')) {
            return null;
        }
        $table = $metadata->getTableName();
        $tenantColumn = $metadata->getSingleAssociationJoinColumnName('tenant');
        $sql = sprintf('SELECT \'%s\' AS s FROM %s WHERE %s = ?', $slug, $platform->quoteSingleIdentifier($table), $platform->quoteSingleIdentifier($tenantColumn));
        $branchParams = [$tenantId];
        $branchTypes = [ParameterType::INTEGER];
        if ($probe->dueField !== null && $horizon !== null) {
            if (!$metadata->hasField($probe->dueField)) {
                return null;
            }
            $column = $platform->quoteSingleIdentifier($metadata->getColumnName($probe->dueField));
            $type = $metadata->getTypeOfField($probe->dueField);
            $sql .= sprintf(' AND %1$s IS NOT NULL AND %1$s <= ?', $column);
            $branchParams[] = HorizonValue::forColumn($horizon, $type);
            $branchTypes[] = (string) ($type ?? 'datetime');
        }
        array_push($params, ...$branchParams);
        array_push($types, ...$branchTypes);

        return '(' . $sql . ' LIMIT 1)';
    }
}
