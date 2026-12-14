<?php

class Deal extends BaseModel
{
    protected static string $table = 'deals';

    /**
     * Deals the ordinary rules still work on: Approved, or marked Paid only because the payment-date incentive was paid out.
     */
    public const OPEN_TO_RULES = "(deals.status = 'Approved' OR (deals.status = 'Paid' AND NOT EXISTS (
        SELECT 1 FROM agent_incentives x JOIN incentive_rules r ON r.id = x.rule_id
        WHERE x.deal_id = deals.id AND r.rule_type <> 'payment')))";

    /** An Agent may not change a deal once it is Approved or Paid: its value decides their own fee. */
    public static function lockedForUser(array $deal): bool
    {
        return Auth::isAgent() && in_array($deal['status'], ['Approved', 'Paid'], true);
    }

    /** Another deal that already carries this Quotation No (one quotation = one deal = one fee), or null. */
    public static function withQuotation(string $quotationNo, int $exceptId = 0, array $statuses = ['Pending', 'Approved', 'Paid']): ?array
    {
        if ($quotationNo === '') {
            return null;
        }
        $in = implode(',', array_fill(0, count($statuses), '?'));
        return Database::fetch(
            "SELECT id, status FROM deals WHERE product_service = ? AND id <> ? AND status IN ($in) ORDER BY id LIMIT 1",
            [$quotationNo, $exceptId, ...$statuses]
        );
    }

    public static function getWithAgent(int $id): ?array
    {
        return Database::fetch(
            "SELECT d.*, u.name AS agent_name, u.email AS agent_email
             FROM deals d
             JOIN users u ON d.agent_id = u.id
             WHERE d.id = ?",
            [$id]
        );
    }

    public static function getAllWithAgents(array $filters = []): array
    {
        $where  = ['1=1'];
        $params = [];

        if (!empty($filters['agent_id'])) {
            $where[]  = 'd.agent_id = ?';
            $params[] = (int)$filters['agent_id'];
        }
        if (!empty($filters['status'])) {
            $where[]  = 'd.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['period'])) {
            $where[]  = "DATE_FORMAT(d.closing_date,'%Y-%m') = ?";
            $params[] = $filters['period'];
        }
        if (!empty($filters['search'])) {
            $where[]  = "(d.client_name LIKE ? OR u.name LIKE ?)";
            $params[] = '%' . $filters['search'] . '%';
            $params[] = '%' . $filters['search'] . '%';
        }

        $whereClause = implode(' AND ', $where);
        return Database::fetchAll(
            "SELECT d.*, u.name AS agent_name
             FROM deals d
             JOIN users u ON d.agent_id = u.id
             WHERE {$whereClause}
             ORDER BY d.created_at DESC",
            $params
        );
    }

    public static function getAgentDeals(int $agentId, array $filters = []): array
    {
        $filters['agent_id'] = $agentId;
        return self::getAllWithAgents($filters);
    }

    /** Sum of approved deal_values for an agent in a given period. */
    public static function getAgentPeriodTotal(int $agentId, string $period): float
    {
        $row = Database::fetch(
            "SELECT COALESCE(SUM(deal_value),0) AS total
             FROM deals
             WHERE agent_id = ?
               AND DATE_FORMAT(closing_date,'%Y-%m') = ?
               AND " . self::OPEN_TO_RULES,
            [$agentId, $period]
        );
        return (float)($row['total'] ?? 0);
    }

    public static function getStats(): array
    {
        return Database::fetch(
            "SELECT
                COUNT(*)                                               AS total,
                COALESCE(SUM(CASE WHEN status='Pending'  THEN 1 END),0) AS pending,
                COALESCE(SUM(CASE WHEN status='Approved' THEN 1 END),0) AS approved,
                COALESCE(SUM(CASE WHEN status='Rejected' THEN 1 END),0) AS rejected,
                COALESCE(SUM(CASE WHEN status='Approved' THEN deal_value END),0) AS total_approved_value
             FROM deals"
        ) ?? [];
    }

    public static function getRecentDeals(int $limit = 10): array
    {
        return Database::fetchAll(
            "SELECT d.*, u.name AS agent_name
             FROM deals d
             JOIN users u ON d.agent_id = u.id
             ORDER BY d.created_at DESC
             LIMIT ?",
            [$limit]
        );
    }
}
