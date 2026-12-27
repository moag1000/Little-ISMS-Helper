<?php

declare(strict_types=1);

namespace App\Controller;

use App\Attribute\RequiresModule;
use App\Service\Kritis\KritisThresholdAssessor;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Threshold check of the BSI-KritisV plant categories. Reads only (GET, nothing is stored): the answer is a proposal
 * for the person who decides in the NIS-2 registration profile whether a critical facility is operated.
 */
#[IsGranted('ROLE_MANAGER')]
#[RequiresModule('nis2_dora')]
class KritisThresholdController extends AbstractController
{
    public function __construct(private readonly KritisThresholdAssessor $assessor)
    {
    }

    #[Route('/kritis-schwellenpruefung', name: 'app_kritis_thresholds', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $category = $this->assessor->category((string) $request->query->get('category', ''));
        $values = [];
        $result = null;
        if ($category !== null) {
            $raw = $request->query->all('v');
            foreach (array_keys($category['criteria']) as $index) {
                $values[$index] = self::number($raw[$index] ?? null);
            }
            if (array_filter($values, static fn (?float $v): bool => $v !== null) !== []) {
                $result = $this->assessor->assess($category['id'], $values);
            }
        }

        return $this->render('kritis/thresholds.html.twig', [
            'sectors' => $this->assessor->sectors(),
            'categories' => $this->assessor->categories(),
            'category' => $category,
            'values' => $values,
            'result' => $result,
        ]);
    }

    private static function number(mixed $raw): ?float
    {
        if (!is_string($raw)) {
            return null;
        }
        $clean = str_replace([' ', "\u{a0}", '.'], '', trim($raw));
        $clean = str_replace(',', '.', $clean);

        return $clean !== '' && is_numeric($clean) && (float) $clean >= 0 ? (float) $clean : null;
    }
}
