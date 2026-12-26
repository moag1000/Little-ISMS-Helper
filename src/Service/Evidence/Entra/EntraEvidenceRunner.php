<?php

declare(strict_types=1);

namespace App\Service\Evidence\Entra;

use App\Entity\Control;
use App\Entity\Tenant;
use App\Repository\ControlRepository;
use App\Service\AuditLogger;
use App\Service\Suggestion\Kind\EvidenceOfferKind;
use App\Service\Suggestion\SuggestionQueue;
use App\Service\Suggestion\SuggestionText;
use App\Service\TenantContext;

/**
 * Fetches the MFA registration of an organisation's Entra directory and hands it to the suggestion queue as an
 * ordinary evidence delivery (`evidence.offer`, roadmap 1) — the adapter has no path of its own. A person accepts it
 * in the queue; nothing about the control changes before that, and even then only an evidence document is stored.
 * The statement carries counts only; the report rows (names, user principal names) are counted and dropped.
 *
 * It says what was registered, not what is enforced: Conditional Access and per-user enforcement are a different
 * report, and the text of the statement says so.
 */
class EntraEvidenceRunner
{
    public const string SOURCE = 'Microsoft Entra ID';

    public const string MODEL = 'adapter:entra';

    public function __construct(
        private readonly EntraSettings $settings,
        private readonly GraphClient $graph,
        private readonly ControlRepository $controls,
        private readonly EvidenceOfferKind $kind,
        private readonly SuggestionQueue $queue,
        private readonly SuggestionText $text,
        private readonly AuditLogger $auditLogger,
        private readonly TenantContext $tenantContext,
    ) {
    }

    /**
     * @return array{status: 'not_ready'|'no_control'|'error'|'offered'|'unchanged', error?: string, counts?: MfaRegistrationCounts}
     */
    public function run(Tenant $tenant): array
    {
        if (!$this->settings->isReady($tenant)) {
            return ['status' => 'not_ready'];
        }

        /** @var array{status: 'not_ready'|'no_control'|'error'|'offered'|'unchanged', error?: string, counts?: MfaRegistrationCounts} $outcome */
        $outcome = $this->tenantContext->runAs($tenant, fn (): array => $this->fetchAndOffer($tenant));

        return $outcome;
    }

    /** @return array{status: 'no_control'|'error'|'offered'|'unchanged', error?: string, counts?: MfaRegistrationCounts} */
    private function fetchAndOffer(Tenant $tenant): array
    {
        $control = $this->controls->findOneBy(['tenant' => $tenant, 'controlId' => $this->settings->get($tenant)['control_id']]);
        if (!$control instanceof Control) {
            $this->settings->recordRun($tenant, 'control_not_found');

            return ['status' => 'no_control'];
        }
        try {
            $counts = MfaRegistrationCounts::fromPages($this->graph->registrationPages($tenant));
        } catch (EntraFetchException $e) {
            $this->settings->recordRun($tenant, $e->getMessage());
            $this->auditLogger->logCustom('evidence.entra_fetch_failed', 'Tenant', $tenant->getId(), null, ['error' => $e->getMessage()], 'Entra evidence retrieval failed');

            return ['status' => 'error', 'error' => $e->getMessage()];
        }

        $result = $counts->result();
        $summary = $this->text->t($tenant, 'suggestions.text.entra_mfa.summary', [
            '%members%' => $counts->members,
            '%registered%' => $counts->membersRegistered,
            '%admins%' => $counts->admins,
            '%admins_registered%' => $counts->adminsRegistered,
        ]);
        $draft = $this->kind->draftFromAssistant($tenant, $control, [
            'source' => self::SOURCE,
            'summary' => $summary,
            'observed_at' => (new \DateTimeImmutable('today'))->format('Y-m-d'),
            'result' => $result,
        ], self::MODEL);
        $offered = $draft !== null ? $this->queue->offer($tenant, $this->kind, $draft) : null;

        $this->settings->recordRun($tenant, null);
        $this->auditLogger->logCustom(
            'evidence.entra_fetch',
            'Tenant',
            $tenant->getId(),
            null,
            ['members' => $counts->members, 'registered' => $counts->membersRegistered, 'admins' => $counts->admins, 'admins_registered' => $counts->adminsRegistered, 'result' => $result, 'offered' => $offered !== null],
            'Entra MFA registration retrieved and offered as evidence',
        );

        return ['status' => $offered !== null ? 'offered' : 'unchanged', 'counts' => $counts];
    }
}
