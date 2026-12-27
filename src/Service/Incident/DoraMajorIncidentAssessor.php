<?php

declare(strict_types=1);

namespace App\Service\Incident;

use App\Entity\Incident;
use DateTimeImmutable;

/**
 * Suggests whether an ICT incident reaches the "major" level of Delegated
 * Regulation (EU) 2024/1772 (CDR). It only suggests: the classification
 * itself is set by an authorised person on the incident
 * (`ictIncidentClassification`); nothing here writes anything.
 *
 * Rule (CDR Art. 8(1)): critical services affected (Art. 6) AND
 * (unauthorised access / data impact of Art. 9(5)(b), OR at least two of the
 * other thresholds in Art. 9(1)-(6)). Each criterion is {met, not met,
 * not assessable}. A fact the incident does not record is "not assessable",
 * never "not met": the verdict "likely major" is only given when the recorded
 * facts alone meet the rule (worst case: every open criterion not met);
 * otherwise it stays "open". It never says "not major".
 *
 * @phpstan-type Row array{key: string, article: string, state: string, reason: string, params: array<string, string>}
 *
 * Thresholds (article references only, wording is in the regulation):
 *  - Art. 9(1)(b): more than 100 000 affected clients
 *  - Art. 9(3)(a): duration above 24 hours (duration measured as in Art. 3(1))
 *  - Art. 9(6):    costs and losses above EUR 100 000
 * Share-based thresholds (Art. 9(1)(a),(c),(d),(e)) need figures the incident
 * does not hold and stay "not assessable". Recurring incidents (Art. 8(2))
 * are shown as a hint only.
 */
final class DoraMajorIncidentAssessor
{
    public const string MET = 'met';
    public const string NOT_MET = 'not_met';
    public const string UNKNOWN = 'unknown';

    public const string VERDICT_LIKELY_MAJOR = 'likely_major';
    public const string VERDICT_OPEN = 'open';

    /** CDR Art. 9(1)(b). */
    public const int CLIENTS_THRESHOLD = 100_000;
    /** CDR Art. 9(3)(a), hours. */
    public const int DURATION_HOURS = 24;
    /** CDR Art. 9(6), EUR. */
    public const int COST_THRESHOLD_EUR = 100_000;

    /**
     * @return array{
     *   verdict: string,
     *   critical: Row,
     *   data: Row,
     *   thresholds: list<Row>,
     *   thresholdsMet: int,
     *   thresholdsOpen: int,
     *   recurring: bool,
     * }
     */
    public function assess(Incident $incident, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable();

        $critical = $this->critical($incident);
        $data = $this->dataAccess();
        $thresholds = [
            $this->clientsShare(),
            $this->clientsCount($incident),
            $this->counterpartsShare(),
            $this->transactionsShare(),
            $this->transactionsValue(),
            $this->relevantClients(),
            $this->reputation($incident),
            $this->duration($incident, $now),
            $this->downtime(),
            $this->memberStates($incident),
            $this->dataImpact($incident),
            $this->costs($incident),
        ];

        $met = count(array_filter($thresholds, static fn (array $c): bool => $c['state'] === self::MET));
        $open = count(array_filter($thresholds, static fn (array $c): bool => $c['state'] === self::UNKNOWN));

        return [
            'verdict' => $this->verdict($critical, $data, $met),
            'critical' => $critical,
            'data' => $data,
            'thresholds' => $thresholds,
            'thresholdsMet' => $met,
            'thresholdsOpen' => $open,
            'recurring' => $incident->isRecurringIncident(),
        ];
    }

    /**
     * CDR Art. 8(1): critical AND (Art. 9(5)(b) OR two further thresholds).
     * The data-impact threshold of Art. 9(5)(a) is one of the "further" ones.
     *
     * @param Row $critical
     * @param Row $data
     */
    private function verdict(array $critical, array $data, int $met): string
    {
        $reaches = static fn (bool $criticalOk, bool $dataOk, int $count): bool => $criticalOk && ($dataOk || $count >= 2);

        // Worst case: everything not recorded turns out "not met".
        $worst = $reaches(
            $critical['state'] === self::MET,
            $data['state'] === self::MET,
            $met,
        );
        // The incident cannot state "no" for the criteria it has no field for,
        // so the best case (everything open turns out "met") always stays
        // reachable and a "not major" verdict is never given from here.
        return $worst ? self::VERDICT_LIKELY_MAJOR : self::VERDICT_OPEN;
    }

    /**
     * CDR Art. 6: services criticality. Only "supports critical or important functions" is recorded.
     *
     * @return Row
     */
    private function critical(Incident $incident): array
    {
        $count = $incident->getCriticalServicesAffected()->count();
        if ($count > 0) {
            return $this->row('critical', 'Art. 6(a)', self::MET, 'critical_met', ['%count%' => (string) $count]);
        }

        return $this->row('critical', 'Art. 6', self::UNKNOWN, 'critical_unknown');
    }

    /**
     * CDR Art. 9(5)(b): successful malicious unauthorised access. Not recorded on the incident.
     *
     * @return Row
     */
    private function dataAccess(): array
    {
        return $this->row('unauthorised_access', 'Art. 9(5)(b)', self::UNKNOWN, 'unauthorised_access_unknown');
    }

    /** @return Row */
    private function clientsShare(): array
    {
        return $this->row('clients_share', 'Art. 9(1)(a)', self::UNKNOWN, 'share_unknown');
    }

    /** @return Row */
    private function clientsCount(Incident $incident): array
    {
        $clients = $incident->getClientsAffected();
        if ($clients === null) {
            return $this->row('clients_count', 'Art. 9(1)(b)', self::UNKNOWN, 'clients_unknown');
        }

        return $this->row(
            'clients_count',
            'Art. 9(1)(b)',
            $clients > self::CLIENTS_THRESHOLD ? self::MET : self::NOT_MET,
            $clients > self::CLIENTS_THRESHOLD ? 'clients_met' : 'clients_not_met',
            ['%count%' => (string) $clients],
        );
    }

    /** @return Row */
    private function counterpartsShare(): array
    {
        return $this->row('counterparts_share', 'Art. 9(1)(c)', self::UNKNOWN, 'share_unknown');
    }

    /** @return Row */
    private function transactionsShare(): array
    {
        return $this->row('transactions_share', 'Art. 9(1)(d)', self::UNKNOWN, 'share_unknown');
    }

    /** @return Row */
    private function transactionsValue(): array
    {
        return $this->row('transactions_value', 'Art. 9(1)(e)', self::UNKNOWN, 'share_unknown');
    }

    /** @return Row */
    private function relevantClients(): array
    {
        return $this->row('relevant_clients', 'Art. 9(1)(f)', self::UNKNOWN, 'relevant_unknown');
    }

    /**
     * Art. 9(2) refers to Art. 2(1)(a)-(d). The 1-5 reputation score is no such fact.
     *
     * @return Row
     */
    private function reputation(Incident $incident): array
    {
        $score = $incident->getReputationalImpact();

        return $this->row(
            'reputation',
            'Art. 9(2)',
            self::UNKNOWN,
            $score === null ? 'reputation_unknown' : 'reputation_score',
            ['%score%' => (string) $score],
        );
    }

    /**
     * CDR Art. 9(3)(a) with Art. 3(1): from occurrence to resolution.
     *
     * @return Row
     */
    private function duration(Incident $incident, DateTimeImmutable $now): array
    {
        $start = $incident->getOccurredAt();
        if ($start === null) {
            return $this->row('duration', 'Art. 9(3)(a)', self::UNKNOWN, 'duration_unknown');
        }

        $end = $incident->getResolvedAt() ?? $incident->getClosedAt();
        $open = $end === null;
        $hours = (int) floor((($end ?? $now)->getTimestamp() - $start->getTimestamp()) / 3600);
        $exceeded = $hours > self::DURATION_HOURS;

        // Still running and not yet past 24 h: the outcome is not known.
        if ($open && !$exceeded) {
            return $this->row('duration', 'Art. 9(3)(a)', self::UNKNOWN, 'duration_running', ['%hours%' => (string) $hours]);
        }

        return $this->row(
            'duration',
            'Art. 9(3)(a)',
            $exceeded ? self::MET : self::NOT_MET,
            $exceeded ? 'duration_met' : 'duration_not_met',
            ['%hours%' => (string) $hours],
        );
    }

    /**
     * CDR Art. 9(3)(b): service downtime above 2 h. No downtime figure on the incident.
     *
     * @return Row
     */
    private function downtime(): array
    {
        return $this->row('downtime', 'Art. 9(3)(b)', self::UNKNOWN, 'downtime_unknown');
    }

    /**
     * CDR Art. 9(4): impact in at least two Member States. Only a yes/no for "cross-border" is recorded.
     *
     * @return Row
     */
    private function memberStates(Incident $incident): array
    {
        if (!$incident->isCrossBorderImpact()) {
            return $this->row('member_states', 'Art. 9(4)', self::UNKNOWN, 'member_states_no_flag');
        }

        return $this->row('member_states', 'Art. 9(4)', self::UNKNOWN, 'member_states_count_missing');
    }

    /**
     * CDR Art. 9(5)(a): data availability, authenticity, integrity or confidentiality affected.
     *
     * @return Row
     */
    private function dataImpact(Incident $incident): array
    {
        if ($incident->isDataLossOccurred() || $incident->isDataLeakageOccurred()) {
            return $this->row('data_impact', 'Art. 9(5)(a)', self::MET, 'data_met');
        }

        return $this->row('data_impact', 'Art. 9(5)(a)', self::UNKNOWN, 'data_none_recorded');
    }

    /**
     * CDR Art. 9(6): costs and losses above EUR 100 000 (Art. 7).
     *
     * @return Row
     */
    private function costs(Incident $incident): array
    {
        $raw = $incident->getEstimatedFinancialImpact();
        if ($raw === null || $raw === '' || !is_numeric($raw)) {
            return $this->row('costs', 'Art. 9(6)', self::UNKNOWN, 'costs_unknown');
        }

        $exceeded = (float) $raw > self::COST_THRESHOLD_EUR;

        return $this->row(
            'costs',
            'Art. 9(6)',
            $exceeded ? self::MET : self::NOT_MET,
            $exceeded ? 'costs_met' : 'costs_not_met',
            ['%amount%' => number_format((float) $raw, 0, ',', '.')],
        );
    }

    /**
     * @param array<string, string> $params
     *
     * @return Row
     */
    private function row(string $key, string $article, string $state, string $reason, array $params = []): array
    {
        return ['key' => $key, 'article' => $article, 'state' => $state, 'reason' => $reason, 'params' => $params];
    }
}
