<?php

declare(strict_types=1);

namespace App\Tests\Service\Ai;

use App\Entity\Tenant;
use App\Service\Ai\AiAssistant;
use App\Service\Ai\AiEndpoint;
use App\Service\Ai\AiSettings;
use App\Service\Ai\OpenAiCompatibleClient;
use App\Service\Ai\PromptRedactor;
use App\Service\AuditLogger;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/** S37b (N3): free text about data subjects reaches a local model only. */
final class AiAssistantPersonalFreeTextTest extends TestCase
{
    #[Test]
    public function personalFreeTextNeverGoesToAnExternalEndpoint(): void
    {
        $client = $this->createMock(OpenAiCompatibleClient::class);
        $client->expects($this->never())->method('chat');
        $audit = $this->createMock(AuditLogger::class);
        $audit->expects($this->once())->method('logCustom')->with(
            'ai.request',
            $this->anything(),
            $this->anything(),
            $this->anything(),
            $this->callback(static fn (array $v): bool => $v['refusal'] === 'refused_personal_free_text' && $v['external'] === true),
            $this->anything(),
        );
        $assistant = $this->assistant(new AiEndpoint('https://api.mistral.ai/v1', 'm', 'k', true, true), $client, $audit);

        self::assertFalse($assistant->isAvailable(new Tenant(), 'ai.dsr_response', true));
        self::assertTrue($assistant->isAvailable(new Tenant(), 'ai.soa_justification'), 'other use cases still run externally');
        self::assertNull($assistant->proposeJson(new Tenant(), 'ai.dsr_response', 'x', 'Frau Muster, geb. 01.01.1980', true));
    }

    #[Test]
    public function aLocalEndpointTakesPersonalFreeText(): void
    {
        $client = $this->createMock(OpenAiCompatibleClient::class);
        $client->expects($this->once())->method('chat')->willReturn(['content' => '{"response": "ok"}', 'model' => 'local']);
        $assistant = $this->assistant(new AiEndpoint('http://localhost:11434/v1', 'm', null, false, false), $client, $this->createStub(AuditLogger::class));

        self::assertTrue($assistant->isAvailable(new Tenant(), 'ai.dsr_response', true));
        self::assertSame('ok', $assistant->proposeJson(new Tenant(), 'ai.dsr_response', 'x', 'y', true)['data']['response'] ?? null);
    }

    private function assistant(AiEndpoint $endpoint, OpenAiCompatibleClient $client, AuditLogger $audit): AiAssistant
    {
        $settings = $this->createStub(AiSettings::class);
        $settings->method('isUseCaseEnabled')->willReturn(true);
        $settings->method('endpointFor')->willReturn($endpoint);

        return new AiAssistant($settings, $client, $this->createStub(PromptRedactor::class), $audit, new NullLogger());
    }
}
