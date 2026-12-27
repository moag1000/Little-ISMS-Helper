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
     * @return array{status: 'not_ready'|'no_control'|'error'|'offered'|'unchanged', error?: string, checks?: array<string, string>}
     */
    public function run(Tenant $tenant): array
    {
        if (!$this->settings->isReady($tenant)) {
            return ['status' => 'not_ready'];
        }

        /** @var array{status: 'not_ready'|'no_control'|'error'|'offered'|'unchanged', error?: string, checks?: array<string, string>} $outcome */
        $outcome = $this->tenantContext->runAs($tenant, fn (): array => $this->fetchAndOffer($tenant));

        return $outcome;
    }

    /**
     * One statement per configured control; a failing statement (for example a permission that was not granted) does
     * not stop the others.
     *
     * @return array{status: 'no_control'|'error'|'offered'|'unchanged', error?: string, checks: array<string, string>}
     */
    private function fetchAndOffer(Tenant $tenant): array
    {
        $checks = [];
        $errors = [];
        foreach ($this->settings->controlIds($tenant) as $check => $controlId) {
            $control = $this->controls->findOneBy(['tenant' => $tenant, 'controlId' => $controlId]);
            if (!$control instanceof Control) {
                $checks[$check] = 'no_control';
                $errors[] = $check . ': control_not_found';
                continue;
            }
            try {
                [$result, $params, $audit] = $this->statement($tenant, $check);
            } catch (EntraFetchException $e) {
                $checks[$check] = 'error';
                $errors[] = $check . ': ' . $e->getMessage();
                $this->auditLogger->logCustom('evidence.entra_fetch_failed', 'Tenant', $tenant->getId(), null, ['check' => $check, 'error' => $e->getMessage()], 'Entra evidence retrieval failed');
                continue;
            }
            $draft = $this->kind->draftFromAssistant($tenant, $control, [
                'source' => $this->text->t($tenant, 'suggestions.text.entra.source.' . $check),
                'summary' => $this->text->t($tenant, 'suggestions.text.entra.summary.' . $check, $params),
                'observed_at' => (new \DateTimeImmutable('today'))->format('Y-m-d'),
                'result' => $result,
            ], self::MODEL);
            $offered = $draft !== null ? $this->queue->offer($tenant, $this->kind, $draft) : null;
            $checks[$check] = $offered !== null ? 'offered' : 'unchanged';
            $this->auditLogger->logCustom(
                'evidence.entra_fetch',
                'Tenant',
                $tenant->getId(),
                null,
                ['check' => $check, 'result' => $result, 'offered' => $offered !== null] + $audit,
                'Entra statement retrieved and offered as evidence',
            );
        }
        $this->settings->recordRun($tenant, $errors === [] ? null : implode('; ', $errors));

        $status = in_array('error', $checks, true) ? 'error'
            : (in_array('no_control', $checks, true) ? 'no_control'
            : (in_array('offered', $checks, true) ? 'offered' : 'unchanged'));

        return ['status' => $status, 'checks' => $checks] + ($errors !== [] ? ['error' => implode('; ', $errors)] : []);
    }

    /**
     * Fetches one statement. Only counts leave this method.
     *
     * @return array{string, array<string, int|string>, array<string, int|string>} result, text parameters, numbers for the audit log
     */
    private function statement(Tenant $tenant, string $check): array
    {
        if ($check === 'conditional_access') {
            try {
                $defaults = ($this->graph->object($tenant, GraphClient::SECURITY_DEFAULTS_URL)['isEnabled'] ?? null);
                $defaults = is_bool($defaults) ? $defaults : null;
            } catch (EntraFetchException) {
                $defaults = null; // unknown stays unknown: the text says "not readable", it is never read as off
            }
            $c = ConditionalAccessCounts::fromPages($this->graph->pages($tenant, GraphClient::BASE_URL . 'identity/conditionalAccess/policies'), $defaults);
            $n = ['enabled' => $c->enabled, 'broad_mfa' => $c->broadMfa, 'with_exclusions' => $c->broadMfaWithExclusions, 'narrowed' => $c->narrowedMfa,
                'authentication_strength' => $c->authenticationStrength, 'report_only' => $c->reportOnly, 'unrecognised' => $c->unrecognised, 'security_defaults' => $defaults === null ? 'unknown' : ($defaults ? 'on' : 'off')];

            return [$c->result(), [
                '%enabled%' => $c->enabled,
                '%all%' => $c->broadMfa,
                '%excluded%' => $c->broadMfaWithExclusions,
                '%narrowed%' => $c->narrowedMfa,
                '%strength%' => $c->authenticationStrength,
                '%report_only%' => $c->reportOnly,
                '%unrecognised%' => $c->unrecognised,
                '%defaults%' => $this->text->t($tenant, 'suggestions.text.entra.security_defaults.' . ($defaults === null ? 'unknown' : ($defaults ? 'on' : 'off'))),
            ], $n];
        }
        if ($check === 'privileged_roles') {
            $c = PrivilegedRoleCounts::fromPages($this->graph->pages($tenant, PrivilegedRoleCounts::URL));

            return [$c->result(), ['%global_admins%' => $c->globalAdmins], ['global_admins' => $c->globalAdmins]];
        }
        $c = MfaRegistrationCounts::fromPages($this->graph->registrationPages($tenant));

        return [$c->result(), [
            '%members%' => $c->members,
            '%registered%' => $c->membersRegistered,
            '%admins%' => $c->admins,
            '%admins_registered%' => $c->adminsRegistered,
            '%guests%' => $c->guests,
        ], ['members' => $c->members, 'registered' => $c->membersRegistered, 'admins' => $c->admins, 'admins_registered' => $c->adminsRegistered, 'guests' => $c->guests]];
    }
}
