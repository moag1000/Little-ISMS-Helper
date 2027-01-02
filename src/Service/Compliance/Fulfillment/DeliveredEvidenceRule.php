<?php

declare(strict_types=1);

namespace App\Service\Compliance\Fulfillment;

use App\Entity\ComplianceRequirement;
use App\Entity\ComplianceRequirementFulfillment;
use App\Entity\Control;
use App\Entity\Suggestion;
use App\Entity\Tenant;
use App\Repository\ComplianceRequirementFulfillmentRepository;
use App\Service\Evidence\DeliveredEvidenceSource;
use App\Service\Suggestion\Kind\EvidenceOfferKind;
use DateTimeImmutable;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Contracts\Service\ResetInterface;

/**
 * A delivered statement that a person accepted and that reports a deviation (roadmap 1) caps what the data say,
 * like the auditor's verdict ({@see AuditResultRule}): to {@see self::CAP} percent while it is the latest accepted
 * statement of its system for the control behind the requirement (or for the requirement's own fulfilment row),
 * is younger than {@see EvidenceOfferKind::VALIDITY_MONTHS} months and its evidence document is not archived —
 * the same condition under which it is open in "Mein Tag" ({@see DeliveredEvidenceSource}).
 *
 * What it never does: raise a value. A statement "ok" or "info" stays evidence (it supports, it does not set),
 * and nothing arrives here that no person accepted. The deviation shows as a row under "Warum dieser Wert?".
 */
class DeliveredEvidenceRule implements ResetInterface
{
    public const string KIND_DELIVERY = 'delivery';
    public const int CAP = 50;

    /** @var array<int, array{controls: array<int, list<Suggestion>>, requirements: array<int, list<Suggestion>>}> tenant id → deviations by control id / requirement id */
    private array $deviations = [];

    public function __construct(
        /** Reached through a locator: the source needs the module switches, which must not be built with every engine. */
        #[AutowireLocator([DeliveredEvidenceSource::class])]
        private readonly ContainerInterface $sources,
        private readonly ComplianceRequirementFulfillmentRepository $fulfillments,
    ) {
    }

    /** @param list<Control> $controls the organisation's controls behind the requirement */
    public function apply(?FulfillmentDerivation $derivation, ComplianceRequirement $requirement, Tenant $tenant, array $controls): ?FulfillmentDerivation
    {
        if ($derivation === null || $derivation->percentage === null || $derivation->applicable === false) {
            return $derivation;
        }
        $map = $this->deviationsOf($tenant);
        $found = $map['requirements'][(int) $requirement->getId()] ?? [];
        foreach ($controls as $control) {
            $found = [...$found, ...($map['controls'][(int) $control->getId()] ?? [])];
        }
        if ($found === []) {
            return $derivation;
        }

        $basis = $derivation->basis;
        foreach ($found as $suggestion) {
            $basis[] = [
                'type' => 'delivery',
                'id' => $suggestion->getId(),
                'ref' => (string) ($suggestion->getPayload()['source'] ?? ''),
                'label' => (string) ($suggestion->getPayload()['summary'] ?? ''),
                'observed_at' => (string) ($suggestion->getPayload()['observed_at'] ?? ''),
                'value' => self::CAP,
            ];
        }

        return new FulfillmentDerivation(
            min($derivation->percentage, self::CAP),
            $derivation->kind,
            $basis,
            $derivation->applicable,
            $derivation->applicabilityJustification,
            false,
        );
    }

    public function reset(): void
    {
        $this->deviations = [];
    }

    public function forgetTenant(Tenant $tenant): void
    {
        unset($this->deviations[(int) $tenant->getId()]);
    }

    /** @return array{controls: array<int, list<Suggestion>>, requirements: array<int, list<Suggestion>>} */
    private function deviationsOf(Tenant $tenant): array
    {
        $tenantId = (int) $tenant->getId();
        if (isset($this->deviations[$tenantId])) {
            return $this->deviations[$tenantId];
        }

        $since = new DateTimeImmutable(sprintf('-%d months', EvidenceOfferKind::VALIDITY_MONTHS));
        $map = ['controls' => [], 'requirements' => []];
        $rowSuggestions = [];
        foreach ($this->sources->get(DeliveredEvidenceSource::class)->findOpen($tenant) as $suggestion) {
            $observed = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($suggestion->getPayload()['observed_at'] ?? ''));
            if (($suggestion->getPayload()['result'] ?? null) !== 'deviation' || $suggestion->getSubjectId() === null
                || !$observed instanceof DateTimeImmutable || $observed < $since) {
                continue;
            }
            if ($suggestion->getSubjectClass() === Control::class) {
                $map['controls'][$suggestion->getSubjectId()][] = $suggestion;
            } elseif ($suggestion->getSubjectClass() === ComplianceRequirementFulfillment::class) {
                $rowSuggestions[$suggestion->getSubjectId()][] = $suggestion;
            }
        }
        if ($rowSuggestions !== []) {
            foreach ($this->fulfillments->findBy(['id' => array_keys($rowSuggestions), 'tenant' => $tenant]) as $row) {
                $requirementId = (int) $row->getRequirement()?->getId();
                $map['requirements'][$requirementId] = [...($map['requirements'][$requirementId] ?? []), ...$rowSuggestions[(int) $row->getId()]];
            }
        }

        return $this->deviations[$tenantId] = $map;
    }
}
