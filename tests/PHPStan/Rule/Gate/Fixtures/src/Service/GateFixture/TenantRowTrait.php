<?php

declare(strict_types=1);

namespace App\Service\GateFixture;

use App\Entity\Asset;
use Doctrine\ORM\EntityManagerInterface;

/** Gate 72 fixture: a `new` in a trait method is read in the context of the class that uses the trait. */
trait CreatesAssetsTrait
{
    public function make(EntityManagerInterface $em): void
    {
        $em->persist(new Asset()); // expect: gate72.newNoTenant
    }
}

final class AssetCreatorUsingTrait
{
    use CreatesAssetsTrait;
}
