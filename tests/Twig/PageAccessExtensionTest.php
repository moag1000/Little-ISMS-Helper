<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Entity\WorkflowInstance;
use App\EventSubscriber\ReadOnlyRoleSubscriber;
use App\Http\PageAccess;
use App\Security\Voter\WorkflowInstanceVoter;
use App\Twig\PageAccessExtension;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\RouterInterface;

/** #1829: a link to a record's page is offered only where the record's own rule lets the viewer in. */
final class PageAccessExtensionTest extends TestCase
{
    private function extension(?WorkflowInstance $instance, bool $granted, ?PageAccess $pages = null): PageAccessExtension
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('find')->willReturn($instance);
        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturnCallback(
            fn (mixed $attribute, mixed $subject = null): bool => $attribute === WorkflowInstanceVoter::VIEW && $subject === $instance && $granted,
        );

        return new PageAccessExtension(
            $pages ?? $this->createStub(PageAccess::class),
            $this->createStub(RouterInterface::class),
            $security,
            (new \ReflectionClass(ReadOnlyRoleSubscriber::class))->newInstanceWithoutConstructor(),
            $em,
        );
    }

    #[Test]
    public function aWorkflowRunLinksOnlyForWhomTheVoterNames(): void
    {
        $instance = new WorkflowInstance();

        self::assertTrue($this->extension($instance, true)->canOpenWorkflow(5));
        self::assertFalse($this->extension($instance, false)->canOpenWorkflow(5), 'a person without relation to the chain gets text, not a link to a 403');
        self::assertFalse($this->extension(null, true)->canOpenWorkflow(5), 'an unknown run is no link');
        self::assertFalse($this->extension($instance, true)->canOpenWorkflow('abc'));
    }

    #[Test]
    public function aRecordPageIsDecidedWithItsRecordAnAnonymousOneByRole(): void
    {
        $record = new \stdClass();
        $pages = $this->createMock(PageAccess::class);
        $pages->expects(self::once())->method('allows')->with('/de/x/1', $record)->willReturn(false);
        $pages->expects(self::once())->method('mayOffer')->with('/de/x/2')->willReturn(true);
        $extension = $this->extension(null, false, $pages);

        self::assertFalse($extension->urlAccessible('/de/x/1', $record));
        self::assertTrue($extension->urlAccessible('/de/x/2'));
    }
}
