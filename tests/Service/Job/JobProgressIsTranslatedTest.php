<?php

declare(strict_types=1);

namespace App\Tests\Service\Job;

use App\Job\JobContext;
use App\Service\Job\JobStatusService;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Component\Translation\TranslatableMessage;

/** #1702: step texts of a job reach the page in the person's language, not as English source text. */
final class JobProgressIsTranslatedTest extends KernelTestCase
{
    #[Test]
    public function aTranslatableStepIsWrittenInTheLanguageOfTheRun(): void
    {
        self::bootKernel();
        $status = self::getContainer()->get(JobStatusService::class);
        $id = $status->create('test.progress_words');
        $ctx = new JobContext($id, $status);

        self::getContainer()->get(LocaleSwitcher::class)->runWithLocale('de', static function () use ($ctx): void {
            $ctx->progress(1, 4, new TranslatableMessage('certificate_ocr.step.text', [], 'job_steps'));
        });

        self::assertSame('Text wird aus der Zertifikatsdatei gelesen…', $status->read($id)['message'] ?? null);
    }
}
