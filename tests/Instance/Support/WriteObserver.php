<?php

declare(strict_types=1);

namespace App\Tests\Instance\Support;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Counting pilot of a write guard (instance environment only, see config/packages/instance/instance.yaml).
 *
 * Every write path ends in a flush. This listener looks at what a flush is about to write and asks the entity's own
 * rules (the validator constraints on the class) whether the row would be valid, and writes down the answer per path
 * (route of the request, or the console command). It rejects nothing and changes nothing: the question it answers is
 * "how many rows pass a path that the entity's rules would refuse", before anyone decides to make that a guard.
 *
 * One JSON line per flush with at least one violation; every flush adds to the count of checked rows. Summarised by
 * tests/Instance/bin/report.php.
 */
#[AsDoctrineListener(event: Events::onFlush)]
final class WriteObserver
{
    public function __construct(
        private readonly ValidatorInterface $validator,
        private readonly RequestStack $requestStack,
        #[Autowire('%kernel.project_dir%/var/instance/write-observer.jsonl')]
        private readonly string $file,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $uow = $args->getObjectManager()->getUnitOfWork();
        $rows = [];
        foreach ([...$uow->getScheduledEntityInsertions(), ...$uow->getScheduledEntityUpdates()] as $entity) {
            $inserted = $uow->isScheduledForInsert($entity);
            $rows[] = [$entity, $inserted ? 'insert' : 'update'];
        }
        if ($rows === []) {
            return;
        }
        $violating = [];
        foreach ($rows as [$entity, $operation]) {
            try {
                $violations = $this->validator->validate($entity);
            } catch (\Throwable $e) {
                $violating[] = ['entity' => $entity::class, 'op' => $operation, 'props' => ['(observer: ' . $e::class . ')'], 'codes' => []];
                continue;
            }
            if (count($violations) === 0) {
                continue;
            }
            $props = [];
            $codes = [];
            foreach ($violations as $violation) {
                $props[] = $violation->getPropertyPath();
                $codes[] = (string) ($violation->getCode() ?? 'none');
            }
            $violating[] = ['entity' => $entity::class, 'op' => $operation, 'props' => array_values(array_unique($props)), 'codes' => array_values(array_unique($codes))];
        }
        $request = $this->requestStack->getMainRequest();
        $path = $request !== null
            ? $request->getMethod() . ' ' . (string) $request->attributes->get('_route', '(no route)')
            : 'cli ' . (string) ($_SERVER['argv'][1] ?? '');
        @file_put_contents(
            $this->file,
            json_encode(['path' => $path, 'checked' => count($rows), 'violating' => $violating], JSON_UNESCAPED_SLASHES) . "\n",
            FILE_APPEND | LOCK_EX,
        );
    }
}
