<?php

/**
 * Evaluates approved deals against active incentive rules
 * and writes earned amounts into the agent_incentives ledger.
 *
 * Rule types:
 *   flat       — earn a fixed `rate_value` if deal_value is within [min, max] threshold
 *   percentage — earn rate_value% of deal_value if deal_value is within [min, max]
 *   tier       — earn rate_value% of deal_value if agent's total approved period sales
 *                fall within [min_threshold, max_threshold]. One tier per deal: see tierPlan().
 */
class IncentiveCalculator
{
    private string $period;
    private array  $activeRules;
    private int    $replaced = 0;                              // outdated tier entries removed by this run

    public function __construct(string $period = null)
    {
        $this->period      = $period ?? currentPeriod();
        $this->activeRules = IncentiveRule::getActive();
    }

    /**
     * Calculate incentives for a single approved deal.
     * Returns an array of result records (one per matching rule).
     */
    public function calculateForDeal(array $deal): array
    {
        if (!in_array($deal['status'], ['Approved', 'Paid'], true)) {       // which Paid ones: see Deal::OPEN_TO_RULES
            return [];
        }

        $results    = [];
        $agentId    = (int)$deal['agent_id'];
        $dealPeriod = date('Y-m', strtotime($deal['closing_date']));
        $dealValue  = (float)$deal['deal_value'];

        // Cache period total per agent to avoid repeated DB calls
        $periodTotal = $this->getPeriodTotal($agentId, $dealPeriod);

        $tier = $this->tierPlan($deal, $periodTotal);
        foreach ($tier['drop'] as $old) {
            AgentIncentive::delete((int)$old['id']);
            AuditLog::record('TIER_INCENTIVE_REPLACED', 'agent_incentives', (int)$old['id'], $old);
            $this->replaced++;
        }

        foreach ($this->activeRules as $rule) {
            if ($rule['rule_type'] === 'tier') {
                if (($tier['add']['id'] ?? null) !== $rule['id']) {
                    continue;
                }
            } elseif (AgentIncentive::existsForDeal((int)$deal['id'], (int)$rule['id'])) {
                continue;                                      // already calculated for this deal+rule pair
            }

            $earned = $this->applyRule($rule, $dealValue, $periodTotal);

            if ($earned > 0.00) {
                $notes = $this->buildNotes($rule, $deal, $earned, $periodTotal);

                $incentiveId = AgentIncentive::insert([
                    'agent_id'          => $agentId,
                    'deal_id'           => (int)$deal['id'],
                    'rule_id'           => (int)$rule['id'],
                    'earned_amount'     => round($earned, 2),
                    'status'            => 'pending',
                    'calculation_notes' => $notes,
                    'payout_period'     => $dealPeriod,
                ]);

                AuditLog::record('INCENTIVE_CALCULATED', 'agent_incentives', $incentiveId, [], [
                    'agent_id'  => $agentId,
                    'deal_id'   => $deal['id'],
                    'rule_id'   => $rule['id'],
                    'rule_name' => $rule['name'],
                    'earned'    => round($earned, 2),
                ]);

                $results[] = [
                    'incentive_id' => $incentiveId,
                    'rule_name'    => $rule['name'],
                    'rule_type'    => $rule['rule_type'],
                    'earned_amount'=> round($earned, 2),
                    'notes'        => $notes,
                ];
            }
        }

        return $results;
    }

    /** What Run Calculation would still add for this deal. Nothing is written. */
    public function preview(array $deal): array
    {
        // the same deals calculateForPeriod() takes (a Pending one once approved)
        $open = $deal['status'] === 'Pending'
            || Database::fetch('SELECT id FROM deals WHERE id = ? AND ' . Deal::OPEN_TO_RULES, [(int)$deal['id']]) !== null;
        if (!$open) {
            return [];
        }
        $value = (float)$deal['deal_value'];
        $total = Deal::getAgentPeriodTotal((int)$deal['agent_id'], date('Y-m', strtotime($deal['closing_date'])));
        if ($deal['status'] === 'Pending') {
            $total += $value;                                  // as it will be once approved
        }
        $tier = $this->tierPlan($deal, $total);
        $out = [];
        foreach ($this->activeRules as $rule) {
            if ($rule['rule_type'] === 'payment') {
                continue;
            }
            $name = $rule['name'];
            if ($rule['rule_type'] === 'tier') {
                if (($tier['add']['id'] ?? null) !== $rule['id']) {
                    continue;
                }
                if ($tier['drop']) {
                    $name .= ' (replaces ' . $tier['drop'][0]['rule_name'] . ')';
                }
            } elseif (AgentIncentive::existsForDeal((int)$deal['id'], (int)$rule['id'])) {
                continue;
            }
            $earned = $this->applyRule($rule, $value, $total);
            if ($earned > 0.00) {
                $out[] = ['name' => $name, 'amount' => round($earned, 2)];
            }
        }
        return $out;
    }

    /**
     * A deal earns ONE tier commission, not one for every tier its agent's monthly sales pass through.
     * Still pending (not batched): replaced by the tier that fits now. Approved, batched or paid: it stands.
     *
     * @return array{add: ?array, drop: array} the tier rule to calculate (if any) and the entries it replaces
     */
    private function tierPlan(array $deal, float $periodTotal): array
    {
        $target = null;
        foreach ($this->activeRules as $rule) {               // lowest threshold first, so the highest match wins
            if ($rule['rule_type'] === 'tier' && $this->applyRule($rule, (float)$deal['deal_value'], $periodTotal) > 0.00) {
                $target = $rule;
            }
        }

        $pending = $decided = [];
        foreach (Database::fetchAll(
            "SELECT ai.*, ir.name AS rule_name FROM agent_incentives ai JOIN incentive_rules ir ON ir.id = ai.rule_id
             WHERE ai.deal_id = ? AND ir.rule_type = 'tier' ORDER BY ai.id",
            [(int)$deal['id']]
        ) as $e) {
            if ($e['status'] === 'pending' && $e['payout_batch_id'] === null) {
                $pending[] = $e;
            } else {
                $decided[] = $e;
            }
        }

        if ($decided) {
            // counted already: a pending one beside it is a second tier. Only rejected: leave things as the Manager did.
            $counted = array_filter($decided, static fn (array $e): bool => $e['status'] !== 'rejected');
            return ['add' => null, 'drop' => $counted ? $pending : []];
        }
        if ($target === null) {
            return ['add' => null, 'drop' => []];
        }
        foreach ($pending as $i => $e) {
            if ((int)$e['rule_id'] === (int)$target['id']) {
                unset($pending[$i]);                           // the right one is there already: drop any others
                return ['add' => null, 'drop' => array_values($pending)];
            }
        }
        return ['add' => $target, 'drop' => $pending];
    }

    /**
     * Process all approved deals for a given period.
     * Returns a summary keyed by agent_id.
     */
    public function calculateForPeriod(string $period): array
    {
        $this->period      = $period;
        $this->activeRules = IncentiveRule::getActive();
        $this->replaced    = 0;

        $deals = Database::fetchAll(
            "SELECT * FROM deals
             WHERE DATE_FORMAT(closing_date,'%Y-%m') = ?
               AND " . Deal::OPEN_TO_RULES . "
             ORDER BY agent_id, closing_date",
            [$period]
        );

        $summary    = [];
        $processed  = 0;
        $totalEarned = 0.00;

        foreach ($deals as $deal) {
            $results = $this->calculateForDeal($deal);
            if (!empty($results)) {
                $agentId = (int)$deal['agent_id'];
                foreach ($results as $r) {
                    $totalEarned += $r['earned_amount'];
                    $summary[$agentId][] = $r;
                }
                $processed++;
            }
        }

        return [
            'period'        => $period,
            'deals_scanned' => count($deals),
            'deals_processed'=> $processed,
            'total_earned'  => round($totalEarned, 2),
            'replaced'      => $this->replaced,
            'by_agent'      => $summary,
        ];
    }

    // ─── Private helpers ─────────────────────────────────────

    private function applyRule(array $rule, float $dealValue, float $periodTotal): float
    {
        $min  = (float)$rule['min_threshold'];
        $max  = $rule['max_threshold'] !== null ? (float)$rule['max_threshold'] : PHP_FLOAT_MAX;
        $rate = (float)$rule['rate_value'];

        switch ($rule['rule_type']) {

            case 'flat':
                // Target: deal_value in [min, max] → earn fixed rate_value
                if ($dealValue >= $min && $dealValue <= $max) {
                    return $rate;
                }
                break;

            case 'percentage':
                // Target: deal_value in [min, max] → earn rate% of deal_value
                if ($dealValue >= $min && $dealValue <= $max) {
                    return ($rate / 100) * $dealValue;
                }
                break;

            case 'tier':
                // Target: agent's period_total in [min, max] → earn rate% of deal_value
                if ($periodTotal >= $min && $periodTotal <= $max) {
                    return ($rate / 100) * $dealValue;
                }
                break;
        }

        return 0.00;
    }

    /** Cache period totals to minimise DB round-trips. */
    private array $periodTotalCache = [];

    private function getPeriodTotal(int $agentId, string $period): float
    {
        $key = "{$agentId}:{$period}";
        if (!isset($this->periodTotalCache[$key])) {
            $this->periodTotalCache[$key] = Deal::getAgentPeriodTotal($agentId, $period);
        }
        return $this->periodTotalCache[$key];
    }

    private function buildNotes(array $rule, array $deal, float $earned, float $periodTotal): string
    {
        return sprintf(
            'Rule: "%s" (%s) | Deal #%d ($%.2f) | Period Total: $%.2f | Earned: $%.2f',
            $rule['name'],
            $rule['rule_type'],
            $deal['id'],
            $deal['deal_value'],
            $periodTotal,
            $earned
        );
    }
}
