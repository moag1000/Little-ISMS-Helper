<?php

declare(strict_types=1);

namespace App\Tests\Service\Suggestion;

use App\Entity\Suggestion;
use App\Entity\Tenant;
use App\Enum\SuggestionOrigin;
use App\Repository\SuggestionRepository;
use App\Service\Suggestion\AbstractSuggestionKind;
use App\Service\Suggestion\SuggestionDraft;
use App\Service\Suggestion\SuggestionGenerator;
use App\Service\Suggestion\SuggestionQueue;
use App\Service\Suggestion\TargetAccess;
use App\Service\TenantContext;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The nightly run writes drafts in batches: every flush runs all flush listeners (audit log, guards) and made one kind
 * take minutes on the full instance (test instance, runtime probe). Dropping the batching turns these tests red.
 */
final class SuggestionGeneratorBatchTest extends TestCase
{
    #[Test]
    public function manyDraftsAreWrittenInBatchesNotOneFlushEach(): void
    {
        $drafts = [];
        for ($i = 1; $i <= 250; ++$i) {
            $drafts[] = new SuggestionDraft(self::subject($i), 'T', 'R', dedupKey: 'k' . $i);
        }
        [$flushes, $offers] = $this->generate($drafts);

        self::assertSame(250, $offers, 'every draft is offered');
        self::assertSame(3, $flushes, '250 drafts = batches of 100, 100 and 50, not 250 flushes');
    }

    #[Test]
    public function aSecondDraftForTheSameRecordFlushesTheFirstBeforeItSupersedesIt(): void
    {
        $subject = self::subject(7);
        [$flushes] = $this->generate([
            new SuggestionDraft($subject, 'T', 'R', dedupKey: 'first'),
            new SuggestionDraft($subject, 'T2', 'R2', dedupKey: 'second'),
        ]);

        self::assertSame(2, $flushes, 'the queue finds the first draft in the database before it replaces it');
    }

    #[Test]
    public function theSameDedupKeyIsOfferedOncePerRun(): void
    {
        [, $offers] = $this->generate([
            new SuggestionDraft(self::subject(1), 'T', 'R', dedupKey: 'same'),
            new SuggestionDraft(self::subject(2), 'T', 'R', dedupKey: 'same'),
        ]);

        self::assertSame(1, $offers);
    }

    /**
     * @param list<SuggestionDraft> $drafts
     * @return array{int, int} flushes, offers
     */
    private function generate(array $drafts): array
    {
        $tenant = new Tenant();
        $kind = new class ($drafts) extends AbstractSuggestionKind {
            /** @param list<SuggestionDraft> $drafts */
            public function __construct(private readonly array $drafts)
            {
            }

            public function key(): string
            {
                return 'test.kind';
            }

            public function origin(): SuggestionOrigin
            {
                return SuggestionOrigin::Rule;
            }

            public function targetAccess(): TargetAccess
            {
                return TargetAccess::role('ROLE_USER', 'test kind');
            }

            public function decisionRoles(): array
            {
                return ['ROLE_MANAGER'];
            }

            public function generate(Tenant $tenant): iterable
            {
                yield from $this->drafts;
            }

            public function apply(Suggestion $suggestion, \App\Entity\User $by, ?string $editedText): object
            {
                return $suggestion;
            }
        };
        $flushes = 0;
        $offers = 0;
        $queue = $this->createMock(SuggestionQueue::class);
        $queue->method('kinds')->willReturn(['test.kind' => $kind]);
        $queue->method('isKindActive')->willReturn(true);
        $queue->method('flush')->willReturnCallback(static function () use (&$flushes): void {
            ++$flushes;
        });
        $queue->method('offer')->willReturnCallback(static function (Tenant $t, $k, SuggestionDraft $d, bool $flush = true) use (&$offers) {
            ++$offers;
            self::assertFalse($flush, 'the generator flushes itself');

            return new Suggestion($t, 'test.kind', SuggestionOrigin::Rule, $d->title, $d->rationale, 'x' . $offers);
        });
        $repository = $this->createStub(SuggestionRepository::class);
        $repository->method('findPending')->willReturn([]);
        $context = $this->createStub(TenantContext::class);
        $context->method('runAs')->willReturnCallback(static fn ($t, callable $fn) => $fn());

        (new SuggestionGenerator($queue, $repository, $context, new NullLogger()))->run($tenant);

        return [$flushes, $offers];
    }

    private static function subject(int $id): object
    {
        return new class ($id) {
            public function __construct(private readonly int $id)
            {
            }

            public function getId(): int
            {
                return $this->id;
            }
        };
    }
}
