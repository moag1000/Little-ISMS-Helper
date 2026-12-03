<?php

declare(strict_types=1);

namespace App\Controller\GateFixture;

use App\Service\ModuleConfigurationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Gate 11 fixture (G51-G53, G60): how a module check inside the action must look. */
#[Route('/supplier-mut')]
final class SupplierMutationController extends AbstractController
{
    public function __construct(
        private readonly ModuleConfigurationService $modules,
        private readonly EntityManagerInterface $em,
        private readonly object $flags,
    ) {
    }

    /** G51: the ternary refuses when the module is ON — the page is served with the module off. */
    #[Route('/ternary-inverted', name: 'app_supplier_mut_ternary_inverted')]
    public function ternaryInverted(): Response // expect: gate11.route
    {
        return $this->modules->isModuleActive('suppliers')
            ? $this->redirectToRoute('app_dashboard') : new Response('page');
    }

    #[Route('/ternary-ok', name: 'app_supplier_mut_ternary_ok')]
    public function ternaryRight(): Response
    {
        return !$this->modules->isModuleActive('suppliers')
            ? $this->redirectToRoute('app_dashboard') : new Response('page');
    }

    /** G52: the abort branch returns a normal page. */
    #[Route('/serve-anyway', name: 'app_supplier_mut_serve')]
    public function serveAnyway(): Response // expect: gate11.route
    {
        if (!$this->modules->isModuleActive('suppliers')) {
            return new Response('serve anyway');
        }

        return new Response('page');
    }

    #[Route('/forbidden', name: 'app_supplier_mut_forbidden')]
    public function forbidden(): Response
    {
        if (!$this->modules->isModuleActive('suppliers')) {
            return new Response('off', Response::HTTP_FORBIDDEN);
        }

        return new Response('page');
    }

    /** G53: the write happens before the check. */
    #[Route('/write-first', name: 'app_supplier_mut_write_first')]
    public function writeFirst(): Response // expect: gate11.route
    {
        $this->em->flush();
        if (!$this->modules->isModuleActive('suppliers')) {
            throw $this->createNotFoundException();
        }

        return new Response('page');
    }

    #[Route('/check-first', name: 'app_supplier_mut_check_first')]
    public function checkFirst(): Response
    {
        if (!$this->modules->isModuleActive('suppliers')) {
            throw $this->createNotFoundException();
        }
        $this->em->flush();

        return new Response('page');
    }

    /** G60: a foreign object named isModuleActive decides nothing. */
    #[Route('/foreign', name: 'app_supplier_mut_foreign')]
    public function foreignReceiver(): Response // expect: gate11.route
    {
        if (!$this->flags->isModuleActive('suppliers')) {
            throw $this->createNotFoundException();
        }

        return new Response('page');
    }
}
