<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\SupplierDoraContract;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SupplierDoraContract>
 */
class SupplierDoraContractRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SupplierDoraContract::class);
    }
}
