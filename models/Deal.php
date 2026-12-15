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

    /** Without "edit any deal" a person may not change a deal once it is Approved or Paid: its value decides the fee. */
    public static function lockedForUser(array $deal): bool
    {
        return !Auth::allows('deals.edit_all') && in_array($deal['status'], ['Approved', 'Paid'], true);
    }

    /** May this person open this deal for editing (still subject to lockedForUser)? */
    public static function canEdit(array $deal): bool
    {
        return Auth::allows('deals.edit_all') || (Auth::allows('deals.edit_own') && (int) $deal['agent_id'] === (int) Auth::id());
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

    /** @return string[] why this Quotation No cannot go on the deal. Agents are not told whose it is. */
    public static function quotationErrors(string $quotationNo, int $exceptId = 0): array
    {
        if (QuotationAccess::belongsToOtherTeam($quotationNo)) {
            return ["Quotation No $quotationNo belongs to another team. Ask an Admin if that is wrong."];
        }
        $other = self::withQuotation($quotationNo, $exceptId);
        if (!$other) {
            return [];
        }
        DuplicateAlert::blocked($exceptId ? "change deal #$exceptId" : 'log a new deal', $quotationNo, (int) $other['id']);
        $where = !Auth::allows('deals.view_all') ? 'another deal. Ask a Manager if that is wrong' : 'deal #' . $other['id'];
        return ["Quotation No $quotationNo is already logged on $where."];
    }

    /** Pending -> Approved. Returns why it was not, or null when done. */
    public static function approve(int $id): ?string
    {
        $deal = self::find($id);
        if (!$deal || $deal['status'] !== 'Pending') {
            return 'Only a Pending deal can be approved.';
        }
        $twin = self::withQuotation((string) $deal['product_service'], $id, ['Approved', 'Paid']);
        if ($twin) {
            DuplicateAlert::blocked("approve deal #$id", (string) $deal['product_service'], (int) $twin['id']);
            return sprintf('Not approved: quotation %s is already on deal #%d (%s). One quotation can be paid once only.', $deal['product_service'], $twin['id'], $twin['status']);
        }
        self::update($id, ['status' => 'Approved', 'approved_by' => Auth::id(), 'approved_at' => date('Y-m-d H:i:s')]);
        AuditLog::record('DEAL_APPROVED', 'deals', $id);
        PaymentIncentive::syncDeal($id);
        return null;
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

    /** The agent's sales of a month, for the tier rules. A deal already paid out is still a sale of that month. */
    public static function getAgentPeriodTotal(int $agentId, string $period): float
    {
        $row = Database::fetch(
            "SELECT COALESCE(SUM(deal_value),0) AS total
             FROM deals
             WHERE agent_id = ?
               AND DATE_FORMAT(closing_date,'%Y-%m') = ?
               AND status IN ('Approved','Paid')",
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
