<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Entity\Tenant;
use App\Tests\Instance\Support\WriteObserver;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** The counting pilot of the write guard (instance environment) counts a row the entity's rules would refuse, and changes nothing. */
final class WriteObserverTest extends KernelTestCase
{
    #[Test]
    public function itCountsAnInvalidRowPerPathAndLeavesTheWriteAlone(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);
        $file = sys_get_temp_dir() . '/write-observer-' . bin2hex(random_bytes(4)) . '.jsonl';
        $observer = new WriteObserver($container->get(ValidatorInterface::class), new RequestStack(), $file);
        $em->getEventManager()->addEventListener('onFlush', $observer);

        $id = bin2hex(random_bytes(4));
        $tenant = (new Tenant())->setName('')->setCode('wo_' . $id); // name: NotBlank on the entity
        $em->persist($tenant);
        try {
            $em->flush();
            self::assertNotNull($tenant->getId(), 'the observer must not refuse the write');
        } finally {
            $em->getEventManager()->removeEventListener('onFlush', $observer);
            $em->remove($tenant);
            $em->flush();
        }

        $lines = array_filter(explode("\n", (string) @file_get_contents($file)));
        @unlink($file);
        // the flush of the audit log entry that the write triggers is seen as well; the one about the tenant is ours
        $mine = [];
        foreach ($lines as $line) {
            $row = json_decode($line, true);
            foreach ($row['violating'] as $violation) {
                if ($violation['entity'] === Tenant::class) {
                    $mine[] = [$row, $violation];
                }
            }
        }
        self::assertCount(1, $mine);
        [$row, $violation] = $mine[0];
        self::assertGreaterThanOrEqual(1, $row['checked']);
        self::assertSame('insert', $violation['op']);
        self::assertContains('name', $violation['props']);
        self::assertStringStartsWith('cli', $row['path']);
    }
}
