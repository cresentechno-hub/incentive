<?php

class AgentIncentive extends BaseModel
{
    protected static string $table = 'agent_incentives';

    public static function getLedger(array $filters = []): array
    {
        $where  = ['1=1'];
        $params = [];

        if (!empty($filters['agent_id'])) {
            $where[]  = 'ai.agent_id = ?';
            $params[] = (int)$filters['agent_id'];
        }
        if (!empty($filters['period'])) {
            $where[]  = 'ai.payout_period = ?';
            $params[] = $filters['period'];
        }
        if (isset($filters['batch_id'])) {
            $where[]  = 'ai.payout_batch_id = ?';
            $params[] = (int)$filters['batch_id'];
        }
        if (!empty($filters['status'])) {
            $where[]  = 'ai.status = ?';
            $params[] = $filters['status'];
        }

        $whereClause = implode(' AND ', $where);
        return Database::fetchAll(
            "SELECT ai.*, u.name AS agent_name, u.ic_no, u.bank_name, u.bank_account_no,
                    ir.name AS rule_name, ir.rule_type, d.client_name, d.deal_value, d.product_service
             FROM agent_incentives ai
             JOIN users u ON ai.agent_id = u.id
             JOIN incentive_rules ir ON ai.rule_id = ir.id
             LEFT JOIN deals d ON ai.deal_id = d.id
             WHERE {$whereClause}
             ORDER BY ai.created_at DESC",
            $params
        );
    }

    /** Summary per agent for one payout batch. total_pending = in the batch, not yet paid. */
    public static function getBatchAgentSummary(int $batchId): array
    {
        return Database::fetchAll(
            "SELECT ai.agent_id, u.name AS agent_name, u.bank_name, u.bank_account_no,
                    COUNT(*) AS incentive_count,
                    SUM(ai.earned_amount) AS total_earned,
                    SUM(CASE WHEN ai.status='paid' THEN ai.earned_amount ELSE 0 END) AS total_paid,
                    SUM(CASE WHEN ai.status='approved' THEN ai.earned_amount ELSE 0 END) AS total_pending
             FROM agent_incentives ai
             JOIN users u ON ai.agent_id = u.id
             WHERE ai.payout_batch_id = ?
             GROUP BY ai.agent_id, u.name, u.bank_name, u.bank_account_no
             ORDER BY total_earned DESC",
            [$batchId]
        );
    }

    /** Check if an incentive entry already exists for a deal+rule combo. */
    public static function existsForDeal(int $dealId, int $ruleId): bool
    {
        return Database::fetch(
            'SELECT id FROM agent_incentives WHERE deal_id = ? AND rule_id = ? LIMIT 1',
            [$dealId, $ruleId]
        ) !== null;
    }

    public static function getAgentTotalByStatus(int $agentId, string $status): float
    {
        $row = Database::fetch(
            "SELECT COALESCE(SUM(earned_amount),0) AS total
             FROM agent_incentives WHERE agent_id = ? AND status = ?",
            [$agentId, $status]
        );
        return (float)($row['total'] ?? 0);
    }

    /** What may go into a batch: anything approved, and pending entries except payment-date ones (a Manager approves each). */
    public const BATCHABLE = "(ai.status = 'approved' OR (ai.status = 'pending' AND ir.rule_type <> 'payment'))";

    /** Put the period's unbatched incentives into the batch. */
    public static function approveForBatch(int $batchId, string $period): int
    {
        return Database::execute(
            "UPDATE agent_incentives ai JOIN incentive_rules ir ON ir.id = ai.rule_id
             SET ai.status = 'approved', ai.payout_batch_id = ?
             WHERE ai.payout_period = ? AND ai.payout_batch_id IS NULL AND " . self::BATCHABLE,
            [$batchId, $period]
        );
    }

    /** Mark incentives in a batch as paid. */
    public static function markPaidForBatch(int $batchId): int
    {
        return Database::execute(
            "UPDATE agent_incentives SET status = 'paid'
             WHERE payout_batch_id = ? AND status = 'approved'",
            [$batchId]
        );
    }
}
