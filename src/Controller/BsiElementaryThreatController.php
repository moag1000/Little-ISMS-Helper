<?php

declare(strict_types=1);

namespace App\Controller;

use App\Attribute\RequiresModule;
use App\Entity\Asset;
use App\Entity\Tenant;
use App\Repository\AssetRepository;
use App\Service\Bsi\ElementaryThreatCoverage;
use App\Service\TenantContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * BSI 200-3 threat overview: per asset the 47 elementary threats with the risks that assess them. Read-only;
 * assessments are made as ordinary risks (link "assess" opens the risk form prefilled).
 */
#[IsGranted('ROLE_MANAGER')]
#[RequiresModule('bsi_grundschutz')]
class BsiElementaryThreatController extends AbstractController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AssetRepository $assetRepository,
        private readonly ElementaryThreatCoverage $coverage,
    ) {
    }

    #[Route('/bsi-grundschutz-gefaehrdungen', name: 'app_bsi_grundschutz_threats', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant instanceof Tenant) {
            throw $this->createNotFoundException();
        }

        $assetId = $request->query->getInt('asset');
        if ($assetId > 0) {
            $asset = $this->assetRepository->find($assetId);
            if (!$asset instanceof Asset || $asset->getTenant() !== $tenant) {
                throw $this->createNotFoundException();
            }

            return $this->render('bsi_grundschutz_check/threats_asset.html.twig', [
                'asset' => $asset,
                'coverage' => $this->coverage->forAsset($asset),
            ]);
        }

        $assets = $this->assetRepository->findActiveAssets($tenant);

        return $this->render('bsi_grundschutz_check/threats_index.html.twig', [
            'assets' => $assets,
            'counts' => $this->coverage->assessedCounts($assets),
            'total' => $this->coverage->totalThreats(),
        ]);
    }
}
