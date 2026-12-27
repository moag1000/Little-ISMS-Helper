<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\FourEyesApprovalRequest;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

/** #1698: the inbox printed "in_review → approved" instead of the status words of the interface. */
final class FourEyesInboxStatusWordsTest extends KernelTestCase
{
    #[Test]
    public function aWaitingTransitionIsShownInStatusWords(): void
    {
        self::bootKernel();
        $http = \Symfony\Component\HttpFoundation\Request::create('/de/four-eyes/inbox');
        $http->setLocale('de');
        $http->setSession(new \Symfony\Component\HttpFoundation\Session\Session(new \Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage()));
        self::getContainer()->get('request_stack')->push($http);
        $request = (new FourEyesApprovalRequest())->setActionType(FourEyesApprovalRequest::ACTION_LIFECYCLE_TRANSITION);
        $html = self::getContainer()->get(Environment::class)->render('four_eyes/inbox.html.twig', [
            'requests' => [],
            'own' => [['request' => $request, 'view' => ['process' => 'dpia', 'record' => 'DSFA A', 'link' => null, 'from' => 'in_review', 'to' => 'approved', 'reason' => null]]],
        ]);

        self::assertStringNotContainsString('in_review', $html);
        self::assertStringNotContainsString('approved', $html);
        self::assertStringContainsString('In Prüfung', $html);
    }
}
