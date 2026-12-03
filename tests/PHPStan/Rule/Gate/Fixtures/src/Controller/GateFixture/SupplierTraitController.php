<?php

declare(strict_types=1);

namespace App\Controller\GateFixture;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Gate 11 fixture (G54): a supplier route moved into a trait is read in the context of the using class. */
trait SupplierRouteTrait
{
    #[Route('/supplier-trait', name: 'app_supplier_trait')]
    public function supplierPage(): Response // expect: gate11.route
    {
        return new Response('page');
    }
}

final class SupplierTraitController extends \Symfony\Bundle\FrameworkBundle\Controller\AbstractController
{
    use SupplierRouteTrait;
}
