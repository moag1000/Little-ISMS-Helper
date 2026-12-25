<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\PublicUrlGenerator;
use App\Attribute\RequiresModule;
use App\Entity\SupplierQuestionnaire;
use App\Entity\User;
use App\Repository\SupplierQuestionnaireRepository;
use App\Repository\SupplierRepository;
use App\Service\SupplierQuestionnaireService;
use App\Service\TenantContext;
use App\Util\ListQuery;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Admin side of the outbound supplier questionnaire: list sent
 * questionnaires + their responses, and send a new one to a supplier.
 */
#[IsGranted('ROLE_MANAGER')]
#[RequiresModule('suppliers')]
final class SupplierQuestionnaireController extends AbstractController
{
    /** Default DORA/ISO supplier due-diligence question set. */
    private const DEFAULT_QUESTIONS = [
        ['id' => 'iso27001', 'text' => 'Are you certified to ISO/IEC 27001? If so, please state the certificate scope and validity.'],
        ['id' => 'subprocessors', 'text' => 'Do you use sub-processors / subcontractors for the service provided to us? Please list them.'],
        ['id' => 'data_location', 'text' => 'In which countries is our data stored or processed?'],
        ['id' => 'incident_sla', 'text' => 'What is your security-incident notification SLA towards customers?'],
        ['id' => 'bcm', 'text' => 'Do you maintain a tested business-continuity / disaster-recovery plan (RTO/RPO)?'],
        ['id' => 'exit', 'text' => 'How is data return and deletion handled on contract termination (DORA Art. 28(8))?'],
    ];

    public function __construct(
        private readonly SupplierQuestionnaireRepository $repository,
        private readonly SupplierRepository $supplierRepository,
        private readonly SupplierQuestionnaireService $service,
        private readonly TenantContext $tenantContext,
        // The supplier opens this link from outside: public address, not the Host header.
        private readonly PublicUrlGenerator $publicUrls,
    ) {
    }

    #[Route('/supplier-questionnaire', name: 'supplier_questionnaire_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if ($tenant === null) {
            throw $this->createNotFoundException('No tenant context.');
        }

        $list = ListQuery::of($this->repository->createQueryBuilder('q')->orderBy('q.createdAt', \SortDirection::Descending))
            ->with('q.supplier', 'qs')
            ->tenants([$tenant])
            ->search($request, ['q.title', 'qs.name']);

        return $this->render('supplier_questionnaire/index.html.twig', [
            'page'           => $list->page($request),
            // @bounded-load: dropdown of the organisation's own suppliers (a supplier register is dozens to low hundreds of rows)
            'suppliers'      => $this->supplierRepository->findBy(['tenant' => $tenant], ['name' => 'ASC']),
        ]);
    }

    #[Route('/supplier-questionnaire/create', name: 'supplier_questionnaire_create', methods: ['POST'])]
    #[IsCsrfTokenValid('supplier_questionnaire_create')]
    public function create(Request $request): Response
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if ($tenant === null) {
            throw $this->createNotFoundException('No tenant context.');
        }

        $supplierId = (int) $request->request->get('supplier_id');
        $supplier = $this->supplierRepository->find($supplierId);
        if ($supplier === null || $supplier->getTenant()?->getId() !== $tenant->getId()) {
            throw $this->createNotFoundException('Supplier not found.');
        }

        $title = trim((string) $request->request->get('title')) ?: 'Security questionnaire';
        $user = $this->getUser();
        ['token' => $token] = $this->service->createAndSend(
            $tenant,
            $supplier,
            $title,
            self::DEFAULT_QUESTIONS,
            $user instanceof User ? $user : null,
        );

        $link = $this->publicUrls->generate(
            'public_supplier_questionnaire_show',
            ['token' => $token],
        );
        $this->addFlash('success', $link);

        return $this->redirectToRoute('supplier_questionnaire_index', ['_locale' => $request->getLocale()]);
    }

    /** Wrong address or forwarded mail: the old link dies, a new one is shown once (Z-07). */
    #[Route('/supplier-questionnaire/{id}/reissue-link', name: 'supplier_questionnaire_reissue_link', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(new Expression('"supplier_questionnaire_reissue_" ~ args["questionnaire"].getId()'))]
    public function reissueLink(Request $request, SupplierQuestionnaire $questionnaire): Response
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if ($tenant === null || $questionnaire->getTenant()?->getId() !== $tenant->getId()) {
            throw $this->createNotFoundException('Questionnaire not found.');
        }

        $token = $this->service->reissueLink($questionnaire);
        if ($token === null) {
            throw $this->createNotFoundException('Only questionnaires waiting for answers have a link.');
        }
        $this->addFlash('success', $this->publicUrls->generate('public_supplier_questionnaire_show', ['token' => $token]));

        return $this->redirectToRoute('supplier_questionnaire_index', ['_locale' => $request->getLocale()]);
    }

    #[Route('/supplier-questionnaire/{id}/review', name: 'supplier_questionnaire_review', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(new Expression('"supplier_questionnaire_review_" ~ args["questionnaire"].getId()'))]
    public function review(Request $request, SupplierQuestionnaire $questionnaire): Response
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if ($tenant === null || $questionnaire->getTenant()?->getId() !== $tenant->getId()) {
            throw $this->createNotFoundException('Questionnaire not found.');
        }
        if ($questionnaire->getStatus() !== SupplierQuestionnaire::STATUS_COMPLETED) {
            throw $this->createNotFoundException('Only answered questionnaires can be reviewed.');
        }

        $user = $this->getUser();
        $this->service->review(
            $questionnaire,
            $request->request->getInt('score'),
            (string) $request->request->get('findings', ''),
            $user instanceof User ? $user : null,
        );
        $this->addFlash('success', 'supplier.questionnaire.flash.reviewed');

        return $this->redirectToRoute('supplier_questionnaire_index', ['_locale' => $request->getLocale()]);
    }
}
