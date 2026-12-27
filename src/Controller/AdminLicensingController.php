<?php

declare(strict_types=1);

namespace App\Controller;

use App\Controller\Trait\LocalizedFlashTrait;
use App\Security\Voter\TenantScopedAdminVoter;
use App\Service\LicenseReportService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

/**
 * Admin wrapper for License Management.
 *
 * Role-Scope:
 *  - Class-level {@see TenantScopedAdminVoter::ADMIN_OWN_TENANT} — any tenant
 *    admin may read the bundled NOTICE.md + license report / summary for
 *    their own tenant.
 *  - `admin_licensing_generate` regenerates the global license report file
 *    on disk and is upgraded to
 *    {@see TenantScopedAdminVoter::ADMIN_GLOBAL_OP} (SUPER_ADMIN only).
 */
#[IsGranted(TenantScopedAdminVoter::ADMIN_OWN_TENANT)]
class AdminLicensingController extends AbstractController
{
    use LocalizedFlashTrait;

    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    protected function getFlashDomain(): string
    {
        return 'admin';
    }

    protected function getTranslator(): TranslatorInterface
    {
        return $this->translator;
    }


    /**
     * License Overview - Third-Party Licenses
     */
    #[Route('/admin/licensing', name: 'admin_licensing_index', methods: ['GET'])]
    #[IsGranted('ADMIN_VIEW')]
    public function index(): Response
    {
        $noticeFile = \App\Util\Param::string($this->getParameter('kernel.project_dir')) . '/NOTICE.md';

        if (!file_exists($noticeFile)) {
            throw new NotFoundHttpException('NOTICE.md file not found');
        }

        $noticeContent = file_get_contents($noticeFile);

        // Parse composer.json for project info
        $composerFile = \App\Util\Param::string($this->getParameter('kernel.project_dir')) . '/composer.json';
        $composerData = json_decode(\App\Util\Stream::read($composerFile), true);

        return $this->render('admin/licensing/index.html.twig', [
            'notice_content' => $noticeContent,
            'project_name' => $composerData['description'] ?? 'Little ISMS Helper',
            'project_license' => $composerData['license'] ?? 'proprietary',
        ]);
    }
    /**
     * License Report - Detailed License Analysis
     */
    #[Route('/admin/licensing/report', name: 'admin_licensing_report', methods: ['GET'])]
    #[IsGranted('ADMIN_VIEW')]
    public function report(): Response
    {
        $reportFile = \App\Util\Param::string($this->getParameter('kernel.project_dir')) . '/docs/reports/license-report.md';

        if (!file_exists($reportFile)) {
            // Try to generate it
            $this->flashWarning('admin.licensing.warning.report_not_found');
            return $this->redirectToRoute('admin_licensing_index');
        }

        $reportContent = file_get_contents($reportFile);

        return $this->render('admin/licensing/report.html.twig', [
            'report_content' => $reportContent,
        ]);
    }
    /**
     * License Summary - Statistics Overview
     */
    #[Route('/admin/licensing/summary', name: 'admin_licensing_summary', methods: ['GET'])]
    #[IsGranted('ADMIN_VIEW')]
    public function summary(): Response
    {
        $reportFile = \App\Util\Param::string($this->getParameter('kernel.project_dir')) . '/docs/reports/license-report.md';

        $stats = [
            'total' => 0,
            'allowed' => 0,
            'restricted' => 0,
            'copyleft' => 0,
            'not_allowed' => 0,
            'unknown' => 0,
            'generated_at' => null,
        ];

        $licenseBreakdown = [];

        if (file_exists($reportFile)) {
            $content = \App\Util\Stream::read($reportFile);

            // Extract statistics from markdown report
            if (preg_match('/\*\*Generiert am:\*\* (.+)/', $content, $matches)) {
                $stats['generated_at'] = $matches[1];
            }

            // Extract package counts from the summary table
            if (preg_match('/\| \*\*Gesamt\*\* \| \| \*\*(\d+)\*\* \| \*\*(\d+)\*\* \| \*\*(\d+)\*\* \| \*\*(\d+)\*\* \|/', $content, $matches)) {
                $stats['total'] = (int)$matches[1] + (int)$matches[2] + (int)$matches[3];
            }

            // Extract status counts
            if (preg_match('/Erlaubt<\/span>.*?\| \*\*(\d+)\*\* \|/s', $content, $matches)) {
                $stats['allowed'] = (int)$matches[1];
            }
            if (preg_match('/Eingeschränkt<\/span>.*?\| \*\*(\d+)\*\* \|/s', $content, $matches)) {
                $stats['restricted'] = (int)$matches[1];
            }
            if (preg_match('/Copyleft<\/span>.*?\| \*\*(\d+)\*\* \|/s', $content, $matches)) {
                $stats['copyleft'] = (int)$matches[1];
            }
            if (preg_match('/Nicht erlaubt<\/span>.*?\| \*\*(\d+)\*\* \|/s', $content, $matches)) {
                $stats['not_allowed'] = (int)$matches[1];
            }
            if (preg_match('/Unbekannt<\/span>.*?\| \*\*(\d+)\*\* \|/s', $content, $matches)) {
                $stats['unknown'] = (int)$matches[1];
            }

            // Extract license breakdown
            if (preg_match_all('/\| ([A-Z\-0-9\.]+) \| (\d+) \|/i', $content, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    if ($match[1] !== '**Gesamt**' && !in_array($match[1], ['Erlaubt', 'Eingeschränkt', 'Copyleft', 'Nicht erlaubt', 'Unbekannt'])) {
                        $licenseBreakdown[$match[1]] = (int)$match[2];
                    }
                }
            }
        }

        return $this->render('admin/licensing/summary.html.twig', [
            'stats' => $stats,
            'license_breakdown' => $licenseBreakdown,
        ]);
    }
    /**
     * Generate License Report
     */
    #[Route('/admin/licensing/generate', name: 'admin_licensing_generate', methods: ['POST'])]
    #[IsGranted(TenantScopedAdminVoter::ADMIN_GLOBAL_OP)]
    #[IsCsrfTokenValid('report_regenerate', tokenKey: 'X-CSRF-Token', tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
    public function generate(LicenseReportService $licenseReportService): JsonResponse
    {
        try {
            $result = $licenseReportService->generateReport();

            if ($result['success']) {
                $this->flashSuccess('admin.licensing.success.report_generated');

                return $this->json([
                    'success' => true,
                    'message' => $this->translator->trans('json_response.license_report_ok', [], 'messages'),
                    'report' => $result['report'],
                ]);
            }
            $this->flashError('admin.licensing.error.report_generation_failed');
            return $this->json([
                'success' => false,
                'message' => $this->translator->trans('json_response.license_report_failed', [], 'messages'),
                'error' => $result['error_output'] ?: $result['output'],
            ], 500);
        } catch (Throwable $e) {
            return $this->json([
                'success' => false,
                'message' => $this->translator->trans('json_response.license_report_error', ['%error%' => $e->getMessage()], 'messages'),
            ], 500);
        }
    }
}
