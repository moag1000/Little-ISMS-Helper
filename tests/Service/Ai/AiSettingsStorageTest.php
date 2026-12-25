<?php

declare(strict_types=1);

namespace App\Tests\Service\Ai;

use App\Entity\Tenant;
use App\Repository\SystemSettingsRepository;
use App\Service\Ai\AiSettings;
use App\Service\Sso\SsoSecretEncryption;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** S47 follow-up (F-04, F-09): no leftover endpoint outside external mode, no 500 on a key sealed elsewhere. */
final class AiSettingsStorageTest extends TestCase
{
    private function settings(?SsoSecretEncryption $enc = null): AiSettings
    {
        return new AiSettings(
            $this->createStub(SystemSettingsRepository::class),
            $enc ?? new SsoSecretEncryption('secret-a'),
            $this->createStub(EntityManagerInterface::class),
        );
    }

    #[Test]
    public function localModeKeepsNoEndpointOrModelInTheJson(): void
    {
        $tenant = new Tenant();
        $this->settings()->saveTenant($tenant, AiSettings::MODE_LOCAL, 'https://x.example/v1', 'big-model', null, false, false, []);

        $raw = $tenant->getSettings()['ai'];
        self::assertSame('', $raw['endpoint']);
        self::assertSame('', $raw['model']);
    }

    #[Test]
    public function externalModeStoresTheEndpoint(): void
    {
        $tenant = new Tenant();
        $this->settings()->saveTenant($tenant, AiSettings::MODE_EXTERNAL, 'https://x.example/v1', 'm', null, false, false, []);

        self::assertSame('https://x.example/v1', $tenant->getSettings()['ai']['endpoint']);
    }

    #[Test]
    public function aKeySealedUnderAnotherSecretMeansNotConfigured(): void
    {
        $sealed = (new SsoSecretEncryption('secret-a'))->encrypt('sk-test');
        $tenant = new Tenant();
        $tenant->setSettings(['ai' => ['mode' => 'external', 'endpoint' => 'https://x.example/v1', 'model' => 'm', 'api_key' => $sealed]]);

        self::assertNotNull($this->settings(new SsoSecretEncryption('secret-a'))->endpointFor($tenant));
        self::assertNull($this->settings(new SsoSecretEncryption('secret-b'))->endpointFor($tenant));
    }
}
