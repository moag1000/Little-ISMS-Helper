<?php

declare(strict_types=1);

namespace App\Entity\Trait;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The organisation's own data for the DORA register of information (templates B_01.01 and B_01.02).
 * Kept out of {@see \App\Entity\Tenant} so the entity stays within the size ratchet (Gate 25).
 */
trait TenantDoraRegisterTrait
{
    /** Types of financial entity of the DORA register (B_01.01.0040), codes of the EBA taxonomy; config/dora_roi/allowed_values.csv is the source. */
    public const array DORA_ENTITY_TYPES = [
        'eba_CT:x12',
        'eba_CT:x300',
        'eba_CT:x301',
        'eba_CT:x302',
        'eba_CT:x303',
        'eba_CT:x304',
        'eba_CT:x305',
        'eba_CT:x306',
        'eba_CT:x307',
        'eba_CT:x308',
        'eba_CT:x309',
        'eba_CT:x310',
        'eba_CT:x311',
        'eba_CT:x312',
        'eba_CT:x313',
        'eba_CT:x314',
        'eba_CT:x315',
        'eba_CT:x316',
        'eba_CT:x320',
        'eba_CT:x599',
        'eba_CT:x639',
        'eba_CT:x643',
    ];

    /** Type of the financial entity as the DORA register names it (B_01.01.0040, B_01.02.0040). */
    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Choice(choices: self::DORA_ENTITY_TYPES)]
    private ?string $doraEntityType = null;

    /** Total assets in the annual accounts of the year before the register stand, in units of the reporting currency (B_01.02.0110). */
    #[ORM\Column(type: Types::DECIMAL, precision: 20, scale: 2, nullable: true)]
    #[Assert\PositiveOrZero]
    private ?string $doraTotalAssets = null;

    public function getDoraEntityType(): ?string
    {
        return $this->doraEntityType;
    }

    public function setDoraEntityType(?string $doraEntityType): static
    {
        $this->doraEntityType = $doraEntityType === '' ? null : $doraEntityType;
        return $this;
    }

    public function getDoraTotalAssets(): ?string
    {
        return $this->doraTotalAssets;
    }

    public function setDoraTotalAssets(string|int|float|null $doraTotalAssets): static
    {
        $this->doraTotalAssets = $doraTotalAssets === null || $doraTotalAssets === '' ? null : (string) $doraTotalAssets;
        return $this;
    }
}
