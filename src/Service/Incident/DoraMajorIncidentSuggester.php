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
 * otherwise it says "not major" only when even the best case (every open
 * criterion met) cannot reach the rule, else it stays "open".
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
final class DoraMajorIncidentSuggester
{
    public const string MET = 'met';
    public const string NOT_MET = 'not_met';
    public const string UNKNOWN = 'unknown';

    public const string VERDICT_LIKELY_MAJOR = 'likely_major';
    public const string VERDICT_NOT_MAJOR = 'not_major';
    public const string VERDICT_OPEN = 'open';

    /** CDR Art. 9(1)(b). */
    public const int CLIENTS_THRESHOLD = 100_000;
    /** CDR Art. 9(3)(a), hours. */
    public const int DURATION_HOURS = 24;
    /** CDR Art. 9(3)(b), minutes (2 hours). */
    public const int DOWNTIME_MINUTES = 120;
    /** CDR Art. 9(6), EUR. */
    public const int COST_THRESHOLD_EUR = 100_000;

    /**
     * @return array{
     *   verdict: string,
     *   critical: Row,
     *   access: Row,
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
        $access = $this->dataAccess($incident);
        $thresholds = [
            $this->clientsShare($incident),
            $this->clientsCount($incident),
            $this->counterpartsShare($incident),
            $this->transactionsShare($incident),
            $this->transactionsValue($incident),
            $this->relevantClients($incident),
            $this->reputation($incident),
            $this->duration($incident, $now),
            $this->downtime($incident),
            $this->memberStates($incident),
            $this->dataImpact($incident),
            $this->costs($incident),
        ];

        $met = count(array_filter($thresholds, static fn (array $c): bool => $c['state'] === self::MET));
        $open = count(array_filter($thresholds, static fn (array $c): bool => $c['state'] === self::UNKNOWN));

        return [
            'verdict' => $this->verdict($critical, $access, $met, $open),
            'critical' => $critical,
            'access' => $access,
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
     * @param Row $access
     */
    private function verdict(array $critical, array $access, int $met, int $open): string
    {
        $reaches = static fn (bool $criticalOk, bool $dataOk, int $count): bool => $criticalOk && ($dataOk || $count >= 2);

        // Worst case: everything not recorded turns out "not met".
        $worst = $reaches(
            $critical['state'] === self::MET,
            $access['state'] === self::MET,
            $met,
        );
        if ($worst) {
            return self::VERDICT_LIKELY_MAJOR;
        }

        // Best case: everything not recorded turns out "met".
        $best = $reaches(
            $critical['state'] !== self::NOT_MET,
            $access['state'] !== self::NOT_MET,
            $met + $open,
        );

        return $best ? self::VERDICT_OPEN : self::VERDICT_NOT_MAJOR;
    }

    /**
     * CDR Art. 6: criticality of the services. An explicit answer wins; without
     * one, a service for critical or important functions on the incident counts.
     *
     * @return Row
     */
    private function critical(Incident $incident): array
    {
        $flag = $incident->isCriticalFunctionsAffected();
        if ($flag !== null) {
            return $this->row('critical', 'Art. 6', $flag ? self::MET : self::NOT_MET, $flag ? 'critical_yes' : 'critical_no');
        }

        $count = $incident->getCriticalServicesAffected()->count();
        if ($count > 0) {
            return $this->row('critical', 'Art. 6(a)', self::MET, 'critical_met', ['%count%' => self::num($count)]);
        }

        return $this->row('critical', 'Art. 6', self::UNKNOWN, 'critical_unknown');
    }

    /**
     * CDR Art. 9(5)(b): successful malicious unauthorised access.
     *
     * @return Row
     */
    private function dataAccess(Incident $incident): array
    {
        return $this->flag('unauthorised_access', 'Art. 9(5)(b)', $incident->isUnauthorisedAccessSucceeded(), 'unauthorised_access');
    }

    /**
     * CDR Art. 9(1)(a): share above 10 %.
     *
     * @return Row
     */
    private function clientsShare(Incident $incident): array
    {
        return $this->share('clients_share', 'Art. 9(1)(a)', $incident->getClientsSharePercent(), 10);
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
            ['%count%' => self::num($clients)],
        );
    }

    /**
     * CDR Art. 9(1)(c): share above 30 %.
     *
     * @return Row
     */
    private function counterpartsShare(Incident $incident): array
    {
        return $this->share('counterparts_share', 'Art. 9(1)(c)', $incident->getCounterpartsSharePercent(), 30);
    }

    /**
     * CDR Art. 9(1)(d): share above 10 %.
     *
     * @return Row
     */
    private function transactionsShare(Incident $incident): array
    {
        return $this->share('transactions_share', 'Art. 9(1)(d)', $incident->getTransactionsCountSharePercent(), 10);
    }

    /**
     * CDR Art. 9(1)(e): share above 10 %.
     *
     * @return Row
     */
    private function transactionsValue(Incident $incident): array
    {
        return $this->share('transactions_value', 'Art. 9(1)(e)', $incident->getTransactionsValueSharePercent(), 10);
    }

    /**
     * CDR Art. 9(1)(f).
     *
     * @return Row
     */
    private function relevantClients(Incident $incident): array
    {
        return $this->flag('relevant_clients', 'Art. 9(1)(f)', $incident->isRelevantClientsAffected(), 'relevant');
    }

    /**
     * CDR Art. 9(2) with Art. 2(1)(a)-(d). The 1-5 reputation score is no such fact and only a hint.
     *
     * @return Row
     */
    private function reputation(Incident $incident): array
    {
        $reaction = $incident->isPublicOrClientReaction();
        if ($reaction !== null) {
            return $this->flag('reputation', 'Art. 9(2)', $reaction, 'reputation');
        }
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
            return $this->row('duration', 'Art. 9(3)(a)', self::UNKNOWN, 'duration_running', ['%hours%' => self::num($hours)]);
        }

        return $this->row(
            'duration',
            'Art. 9(3)(a)',
            $exceeded ? self::MET : self::NOT_MET,
            $exceeded ? 'duration_met' : 'duration_not_met',
            ['%hours%' => self::num($hours)],
        );
    }

    /**
     * CDR Art. 9(3)(b): service downtime above 2 h.
     *
     * @return Row
     */
    private function downtime(Incident $incident): array
    {
        $minutes = $incident->getServiceDowntimeMinutes();
        if ($minutes === null) {
            return $this->row('downtime', 'Art. 9(3)(b)', self::UNKNOWN, 'downtime_unknown');
        }
        $met = $minutes > self::DOWNTIME_MINUTES;

        return $this->row('downtime', 'Art. 9(3)(b)', $met ? self::MET : self::NOT_MET, $met ? 'downtime_met' : 'downtime_not_met', ['%minutes%' => self::num($minutes)]);
    }

    /**
     * CDR Art. 9(4): impact in at least two Member States.
     *
     * @return Row
     */
    private function memberStates(Incident $incident): array
    {
        $count = $incident->getMemberStatesAffected();
        if ($count === null) {
            return $this->row('member_states', 'Art. 9(4)', self::UNKNOWN, 'member_states_unknown');
        }
        $met = $count >= 2;

        return $this->row('member_states', 'Art. 9(4)', $met ? self::MET : self::NOT_MET, $met ? 'member_states_met' : 'member_states_not_met', ['%count%' => self::num($count)]);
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
     * @return Row
     */
    private function share(string $key, string $article, ?string $percent, int $threshold): array
    {
        if ($percent === null || !is_numeric($percent)) {
            return $this->row($key, $article, self::UNKNOWN, 'share_unknown');
        }
        $met = (float) $percent > $threshold;

        return $this->row($key, $article, $met ? self::MET : self::NOT_MET, $met ? 'share_met' : 'share_not_met', ['%percent%' => self::num((float) $percent), '%threshold%' => self::num($threshold)]);
    }

    /**
     * @return Row
     */
    private function flag(string $key, string $article, ?bool $value, string $reason): array
    {
        if ($value === null) {
            return $this->row($key, $article, self::UNKNOWN, $reason . '_unknown');
        }

        return $this->row($key, $article, $value ? self::MET : self::NOT_MET, $reason . ($value ? '_yes' : '_no'));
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

    /** A number in the notation of the current language: "12,5", "150.000" (#1702); the reasons are shown to people. */
    private static function num(int|float $value): string
    {
        $formatter = new \NumberFormatter(\Locale::getDefault(), \NumberFormatter::DECIMAL);
        $formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, 2);

        return $formatter->format($value) ?: (string) $value;
    }
}
