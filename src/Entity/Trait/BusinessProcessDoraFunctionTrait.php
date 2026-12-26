<?php

declare(strict_types=1);

namespace App\Entity\Trait;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * What the DORA register of information (template B_06.01, functions) needs on top of a business process.
 * Recovery times, name and the process itself are reused; only the assessment of the function is kept here.
 * Kept out of {@see \App\Entity\BusinessProcess} so the entity stays within the size ratchet (Gate 25).
 */
trait BusinessProcessDoraFunctionTrait
{
    public const array DORA_IMPACTS = ['low', 'medium', 'high'];

    /** The process supports a function of the financial entity and therefore appears in the register. */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $doraFunction = false;

    /** Licensed activity of the function (B_06.01.0020), code of the EBA list of licensed activities. */
    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Regex(pattern: '/^eba_TA:[A-Za-z0-9]+$/')]
    private ?string $doraLicensedActivity = null;

    /** Critical or important function (B_06.01.0050 as the ITS names it): null = not assessed yet. */
    #[ORM\Column(type: Types::BOOLEAN, nullable: true)]
    private ?bool $doraCriticalOrImportant = null;

    /** Reasons for the assessment, at most 300 characters (B_06.01.0060). */
    #[ORM\Column(length: 300, nullable: true)]
    #[Assert\Length(max: 300)]
    private ?string $doraCriticalityReasons = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $doraLastAssessmentAt = null;

    /** Impact of discontinuing the function (B_06.01.0110): one of {@see self::DORA_IMPACTS}, null = not assessed. */
    #[ORM\Column(length: 10, nullable: true)]
    #[Assert\Choice(choices: self::DORA_IMPACTS)]
    private ?string $doraDiscontinuationImpact = null;

    public function isDoraFunction(): bool
    {
        return $this->doraFunction;
    }

    public function setDoraFunction(bool $doraFunction): static
    {
        $this->doraFunction = $doraFunction;

        return $this;
    }

    public function getDoraLicensedActivity(): ?string
    {
        return $this->doraLicensedActivity;
    }

    public function setDoraLicensedActivity(?string $doraLicensedActivity): static
    {
        $this->doraLicensedActivity = $doraLicensedActivity === '' ? null : $doraLicensedActivity;

        return $this;
    }

    public function getDoraCriticalOrImportant(): ?bool
    {
        return $this->doraCriticalOrImportant;
    }

    public function setDoraCriticalOrImportant(?bool $doraCriticalOrImportant): static
    {
        $this->doraCriticalOrImportant = $doraCriticalOrImportant;

        return $this;
    }

    public function getDoraCriticalityReasons(): ?string
    {
        return $this->doraCriticalityReasons;
    }

    public function setDoraCriticalityReasons(?string $doraCriticalityReasons): static
    {
        $this->doraCriticalityReasons = $doraCriticalityReasons === '' ? null : $doraCriticalityReasons;

        return $this;
    }

    public function getDoraLastAssessmentAt(): ?DateTimeImmutable
    {
        return $this->doraLastAssessmentAt;
    }

    public function setDoraLastAssessmentAt(?DateTimeImmutable $doraLastAssessmentAt): static
    {
        $this->doraLastAssessmentAt = $doraLastAssessmentAt;

        return $this;
    }

    public function getDoraDiscontinuationImpact(): ?string
    {
        return $this->doraDiscontinuationImpact;
    }

    public function setDoraDiscontinuationImpact(?string $doraDiscontinuationImpact): static
    {
        $this->doraDiscontinuationImpact = $doraDiscontinuationImpact === '' ? null : $doraDiscontinuationImpact;

        return $this;
    }
}
