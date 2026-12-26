<?php

declare(strict_types=1);

namespace App\Controller;

use App\Controller\Trait\LocalizedFlashTrait;
use App\Service\FileUploadSecurityService;
use App\Service\TenantContext;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Share Target Controller
 *
 * Handles content shared to the PWA via the Web Share Target API.
 * Allows users to share text, URLs, and files directly to the ISMS Helper.
 *
 * The share target is invoked by the operating system's share sheet and
 * therefore cannot carry a CSRF token. It is kept free of server-side side
 * effects: shared files are validated by FileUploadSecurityService and only
 * listed (name, type, size) — none of the follow-up actions consumes them, so
 * they are not written to disk and no server path reaches the browser.
 */
class ShareController extends AbstractController
{
    use LocalizedFlashTrait;

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly LoggerInterface $logger,
        private readonly TranslatorInterface $translator,
        private readonly FileUploadSecurityService $fileUploadSecurityService,
    ) {
    }

    protected function getFlashDomain(): string
    {
        return 'messages';
    }

    protected function getTranslator(): TranslatorInterface
    {
        return $this->translator;
    }

    /**
     * Handle shared content from Web Share Target API
     */
    #[Route('/share', name: 'app_share_target', methods: ['GET', 'POST'])]
    #[IsGranted('IS_AUTHENTICATED_REMEMBERED')]
    public function handleShare(Request $request): Response
    {
        $title = (string) ($request->request->get('title') ?? $request->query->get('title', ''));
        $text = (string) ($request->request->get('text') ?? $request->query->get('text', ''));
        $url = self::webUrlOrEmpty($request->request->get('url') ?? $request->query->get('url', ''));

        // Handle uploaded files
        $uploadedFiles = [];
        $files = $request->files->get('files');

        if ($files) {
            $files = is_array($files) ? $files : [$files];
            foreach ($files as $file) {
                if (!$file instanceof UploadedFile) {
                    continue;
                }
                $validation = $this->fileUploadSecurityService->validateUpload($file);
                if (!$validation['valid']) {
                    $this->flashWarning('share.warning.file_rejected', ['%name%' => $file->getClientOriginalName()]);
                    continue;
                }
                $uploadedFiles[] = [
                    'name' => $file->getClientOriginalName(),
                    'type' => $file->getMimeType(),
                    'size' => $file->getSize(),
                ];
            }
        }

        $this->logger->info('Content shared to PWA', [
            'title' => $title,
            'text' => substr($text, 0, 100),
            'url' => $url,
            'files_count' => count($uploadedFiles),
        ]);

        // Determine the best action based on content
        $shareContext = $this->analyzeSharedContent($title, $text, $url, $uploadedFiles);

        return $this->render('share/index.html.twig', [
            'title' => $title,
            'text' => $text,
            'url' => $url,
            'files' => $uploadedFiles,
            'shareContext' => $shareContext,
        ]);
    }

    /**
     * Process the shared content into a specific entity
     */
    #[Route('/share/process', name: 'app_share_process', methods: ['POST'])]
    #[IsGranted('IS_AUTHENTICATED_REMEMBERED')]
    public function processShare(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('share_process', $request->request->getString('_token'))) {
            $this->flashError('common.csrf_error');
            return $this->redirectToRoute('app_share_target', ['_locale' => $request->getLocale()]);
        }

        $action = $request->request->get('action');
        $title = $request->request->get('title', '');
        $text = $request->request->get('text', '');
        $url = self::webUrlOrEmpty($request->request->get('url', ''));

        switch ($action) {
            case 'incident':
                return $this->redirectToRoute('app_incident_new', [
                    '_locale' => $request->getLocale(),
                    'prefill_title' => $title,
                    'prefill_description' => $text . ($url ? "\n\nSource: $url" : ''),
                ]);

            case 'risk':
                return $this->redirectToRoute('app_risk_new', [
                    '_locale' => $request->getLocale(),
                    'prefill_title' => $title,
                    'prefill_description' => $text . ($url ? "\n\nSource: $url" : ''),
                ]);

            case 'document':
                return $this->redirectToRoute('app_document_new', [
                    '_locale' => $request->getLocale(),
                    'prefill_title' => $title,
                    'prefill_content' => $text,
                    'prefill_url' => $url,
                ]);

            case 'note':
                // Store as a quick note (could be implemented as a simple entity)
                $this->flashSuccess('share.success.note_saved');
                return $this->redirectToRoute('app_dashboard', [
                    '_locale' => $request->getLocale(),
                ]);

            default:
                $this->flashWarning('share.warning.unknown_action');
                return $this->redirectToRoute('app_dashboard', [
                    '_locale' => $request->getLocale(),
                ]);
        }
    }

    /**
     * Analyze shared content to suggest appropriate actions
     */
    private function analyzeSharedContent(
        string $title,
        string $text,
        string $url,
        array $files
    ): array {
        $context = [
            'suggestedAction' => 'note',
            'actions' => [
                [
                    'id' => 'note',
                    'label' => 'share.action.save_note',
                    'icon' => 'nav-clipboard-check',
                    'description' => 'share.action.note_desc',
                ],
            ],
        ];

        // Check for incident-related keywords
        $incidentKeywords = ['incident', 'breach', 'attack', 'vulnerability', 'security', 'threat', 'alert', 'warning'];
        $fullText = strtolower($title . ' ' . $text);

        foreach ($incidentKeywords as $keyword) {
            if (str_contains($fullText, $keyword)) {
                $context['suggestedAction'] = 'incident';
                array_unshift($context['actions'], [
                    'id' => 'incident',
                    'label' => 'share.action.create_incident',
                    'icon' => 'status-warning',
                    'description' => 'share.action.incident_desc',
                    'highlight' => true,
                ]);
                break;
            }
        }

        // Check for risk-related keywords
        $riskKeywords = ['risk', 'threat', 'impact', 'likelihood', 'vulnerability', 'exposure'];
        foreach ($riskKeywords as $keyword) {
            if (str_contains($fullText, $keyword) && $context['suggestedAction'] !== 'incident') {
                $context['suggestedAction'] = 'risk';
                array_unshift($context['actions'], [
                    'id' => 'risk',
                    'label' => 'share.action.create_risk',
                    'icon' => 'nav-shield-alert',
                    'description' => 'share.action.risk_desc',
                    'highlight' => true,
                ]);
                break;
            }
        }

        // If files are shared, suggest document
        if (!empty($files)) {
            $context['actions'][] = [
                'id' => 'document',
                'label' => 'share.action.create_document',
                'icon' => 'nav-file-earmark-text',
                'description' => 'share.action.document_desc',
            ];
        }

        // If URL is shared, add document option
        if (!empty($url)) {
            $context['hasUrl'] = true;
            $context['actions'][] = [
                'id' => 'document',
                'label' => 'share.action.create_document',
                'icon' => 'nav-file-earmark-text',
                'description' => 'share.action.document_desc',
            ];
        }

        // Remove duplicates from actions
        $seen = [];
        $context['actions'] = array_filter($context['actions'], function ($action) use (&$seen) {
            if (in_array($action['id'], $seen)) {
                return false;
            }
            $seen[] = $action['id'];
            return true;
        });

        return $context;
    }

    /**
     * Shared URLs become a link on the page and text in new records: only http(s).
     * A shared `javascript:` or `data:` URL would run on click (S16).
     */
    public static function webUrlOrEmpty(mixed $url): string
    {
        $url = trim((string) $url);

        return preg_match('#^https?://[^\s]+$#i', $url) === 1 ? $url : '';
    }
}
