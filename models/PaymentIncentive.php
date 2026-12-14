<?php

/**
 * Incentive for how fast the client paid: days from the order posting date (the quotation's created date) to the
 * payment date a Manager enters on the Quotations page. The % comes from the two 'payment' rules.
 * One ledger entry per deal. It is paid out only after a Manager approves it.
 */
class PaymentIncentive
{
    /** False until migration 006 is imported. */
    public static function available(): bool
    {
        static $ok = null;
        if ($ok === null) {
            $ok = JobQuotation::available() && Database::fetch("SHOW COLUMNS FROM job_quotations LIKE 'payment_date'") !== null;
        }
        return $ok;
    }

    public static function days(string $posted, string $paid): int
    {
        return (int) (new DateTimeImmutable($posted))->diff(new DateTimeImmutable($paid))->format('%r%a');
    }

    /** @return array<int, array<string, mixed>> the payment rules, shortest period first */
    public static function rules(): array
    {
        return Database::fetchAll("SELECT * FROM incentive_rules WHERE rule_type = 'payment' ORDER BY min_threshold, id");
    }

    public static function ruleFor(int $days): ?array
    {
        foreach (IncentiveRule::getActive() as $r) {
            if ($r['rule_type'] === 'payment' && $days >= (float) $r['min_threshold']
                && ($r['max_threshold'] === null || $days <= (float) $r['max_threshold'])) {
                return $r;
            }
        }
        return null;
    }

    public static function forDeal(int $dealId): ?array
    {
        return Database::fetch(
            "SELECT ai.* FROM agent_incentives ai JOIN incentive_rules ir ON ir.id = ai.rule_id
             WHERE ai.deal_id = ? AND ir.rule_type = 'payment' ORDER BY ai.id DESC LIMIT 1",
            [$dealId]
        );
    }

    /** In a payout batch or paid: nothing may change it any more. */
    public static function locked(?array $entry): bool
    {
        return $entry !== null && ($entry['payout_batch_id'] !== null || $entry['status'] === 'paid');
    }

    /** Create, update or remove the deal's payment entry so that it matches the deal and the payment date. */
    public static function syncDeal(int $dealId): void
    {
        if (!self::available()) {
            return;
        }
        $deal = Deal::find($dealId);
        $entry = self::forDeal($dealId);
        if (!$deal || self::locked($entry)) {
            return;
        }

        $q = null;
        if (in_array($deal['status'], ['Approved', 'Paid'], true) && (string) $deal['product_service'] !== '') {
            $q = Database::fetch(
                'SELECT * FROM job_quotations WHERE quotation_no = ? AND removed_at IS NULL AND payment_date IS NOT NULL
                 AND created_date IS NOT NULL ORDER BY payment_date LIMIT 1',
                [$deal['product_service']]
            );
        }
        if (!$q) {
            // no payment date (any more) or the deal is not approved: nothing is due
            if ($entry) {
                AgentIncentive::delete((int) $entry['id']);
                AuditLog::record('PAYMENT_INCENTIVE_REMOVED', 'agent_incentives', (int) $entry['id'], $entry);
            }
            return;
        }
        $days = self::days($q['created_date'], $q['payment_date']);
        $rule = self::ruleFor($days);
        if (!$rule) {
            return;                                          // rule switched off: leave what is there
        }

        $value = (float) $deal['deal_value'];
        $period = substr($q['payment_date'], 0, 7);          // due in the month the client paid
        if ($entry && (int) $entry['days_to_payment'] === $days && (float) $entry['base_amount'] === $value
            && (int) $entry['agent_id'] === (int) $deal['agent_id'] && $entry['payout_period'] === $period) {
            return;                                          // nothing changed: keep the approval, % or rejection
        }

        $rate = (float) $rule['rate_value'];
        $data = [
            'agent_id'          => (int) $deal['agent_id'],
            'deal_id'           => $dealId,
            'rule_id'           => (int) $rule['id'],
            'earned_amount'     => round($value * $rate / 100, 2),
            'status'            => 'pending',
            'calculation_notes' => sprintf('Posted %s, paid %s (%d days): %s%% of %s', $q['created_date'], $q['payment_date'], $days, self::percent($rate), money($value)),
            'payout_period'     => $period,
            'rate_value'        => $rate,
            'base_amount'       => $value,
            'days_to_payment'   => $days,
            'override_by'       => null,
            'override_at'       => null,
        ];
        if ($entry) {
            AgentIncentive::update((int) $entry['id'], $data);
            AuditLog::record('PAYMENT_INCENTIVE_RECALCULATED', 'agent_incentives', (int) $entry['id'], $entry, $data);
        } else {
            $id = AgentIncentive::insert($data);
            AuditLog::record('PAYMENT_INCENTIVE_CREATED', 'agent_incentives', $id, [], $data);
        }
    }

    public static function syncQuotation(string $quotationNo): void
    {
        foreach (self::dealIds($quotationNo) as $id) {
            self::syncDeal($id);
        }
    }

    /** True when a deal of this quotation already has its payment incentive batched or paid. */
    public static function quotationLocked(string $quotationNo): bool
    {
        foreach (self::dealIds($quotationNo) as $id) {
            if (self::locked(self::forDeal($id))) {
                return true;
            }
        }
        return false;
    }

    /** A Manager approves one entry, with the default % or another one. */
    public static function approve(int $entryId, ?float $rate = null): bool
    {
        $entry = AgentIncentive::find($entryId);
        if (!$entry || $entry['status'] !== 'pending' || self::locked($entry)) {
            return false;
        }
        $deal = $entry['deal_id'] ? Deal::find((int) $entry['deal_id']) : null;
        $rate ??= (float) $entry['rate_value'];
        if (!$deal || !in_array($deal['status'], ['Approved', 'Paid'], true) || $rate <= 0 || $rate > 100) {
            return false;
        }
        $value = (float) $deal['deal_value'];
        $notes = preg_replace('/: [0-9.]+% of .*$/', '', (string) $entry['calculation_notes']);
        AgentIncentive::update($entryId, [
            'status'            => 'approved',
            'rate_value'        => $rate,
            'base_amount'       => $value,
            'earned_amount'     => round($value * $rate / 100, 2),
            'calculation_notes' => $notes . sprintf(': %s%% of %s', self::percent($rate), money($value)),
            'override_by'       => Auth::id(),
            'override_at'       => date('Y-m-d H:i:s'),
        ]);
        AuditLog::record('INCENTIVE_APPROVED', 'agent_incentives', $entryId,
            ['rate' => (float) $entry['rate_value'], 'amount' => (float) $entry['earned_amount']],
            ['rate' => $rate, 'amount' => round($value * $rate / 100, 2)]);
        return true;
    }

    /** A new default %: entries still waiting at the old default follow it. */
    public static function applyNewDefault(int $ruleId, float $old, float $new): void
    {
        if (!self::available()) {
            return;
        }
        Database::execute(
            "UPDATE agent_incentives SET rate_value = ?, earned_amount = ROUND(base_amount * ? / 100, 2)
             WHERE rule_id = ? AND status = 'pending' AND payout_batch_id IS NULL AND rate_value = ?",
            [$new, $new, $ruleId, $old]
        );
    }

    /** Before a deal is deleted: drop its payment entry unless it is already batched or paid. */
    public static function forget(int $dealId): void
    {
        if (!self::available()) {
            return;
        }
        $entry = self::forDeal($dealId);
        if ($entry && !self::locked($entry)) {
            AgentIncentive::delete((int) $entry['id']);
        }
    }

    public static function percent(float $rate): string
    {
        return rtrim(rtrim(number_format($rate, 4, '.', ''), '0'), '.');
    }

    /** @return int[] */
    private static function dealIds(string $quotationNo): array
    {
        return array_map('intval', array_column(
            Database::fetchAll('SELECT id FROM deals WHERE product_service = ?', [$quotationNo]), 'id'
        ));
    }
}
