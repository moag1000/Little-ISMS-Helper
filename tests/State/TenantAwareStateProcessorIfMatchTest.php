<?php

declare(strict_types=1);

namespace App\Tests\State;

use ApiPlatform\Metadata\Patch;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Tag;
use App\Lifecycle\DeletionPolicy;
use App\Service\TenantContext;
use App\State\TenantAwareStateProcessor;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class TenantAwareStateProcessorIfMatchTest extends TestCase
{
    private function processor(): TenantAwareStateProcessor
    {
        $persist = $this->createStub(ProcessorInterface::class);
        $persist->method('process')->willReturnArgument(0);

        return new TenantAwareStateProcessor(
            $persist,
            $this->createStub(ProcessorInterface::class),
            $this->createStub(TenantContext::class),
            $this->createStub(Security::class),
            $this->createStub(DeletionPolicy::class),
        );
    }

    private function tag(int $version): Tag
    {
        $tag = new Tag();
        (new \ReflectionProperty(Tag::class, 'lockVersion'))->setValue($tag, $version);

        return $tag;
    }

    #[Test]
    public function stale_if_match_is_a_409(): void
    {
        $this->expectException(ConflictHttpException::class);
        $req = new Request();
        $req->headers->set('If-Match', '"3"');
        $this->processor()->process($this->tag(4), new Patch(), [], ['request' => $req]);
    }

    #[Test]
    public function current_or_missing_if_match_passes(): void
    {
        $tag = $this->tag(4);
        $req = new Request();
        $req->headers->set('If-Match', '"4"');
        self::assertSame($tag, $this->processor()->process($tag, new Patch(), [], ['request' => $req]));
        self::assertSame($tag, $this->processor()->process($tag, new Patch(), [], ['request' => new Request()]));
    }
}
