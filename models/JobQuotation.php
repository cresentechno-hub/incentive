<?php

/**
 * Imported Job Order quotations and how they link to deals.
 * The quotation number is unique, so a deal belongs to the quotation with the same Quotation No.
 */
class JobQuotation extends BaseModel
{
    protected static string $table = 'job_quotations';

    public const PER_PAGE = 50;

    /** SQL condition: deal d is linked to quotation q. */
    private const LINK = 'd.product_service = q.quotation_no';

    /** False until the table exists (migration not imported yet) - pages then work as before. */
    public static function available(): bool
    {
        static $ok = null;
        if ($ok === null) {
            $ok = Database::fetch("SHOW TABLES LIKE 'job_quotations'") !== null;
        }
        return $ok;
    }

    /** False until migration 011 is imported: quotations cannot be deleted yet. */
    public static function deleteAvailable(): bool
    {
        static $ok = null;
        if ($ok === null) {
            $ok = self::available() && Database::fetch("SHOW COLUMNS FROM job_quotations LIKE 'deleted_at'") !== null;
        }
        return $ok;
    }

    /** Why this quotation may not be deleted, or null. A deal that still counts keeps its quotation. */
    public static function deleteBlocker(array $q): ?string
    {
        $deals = Database::fetchAll(
            "SELECT id FROM deals WHERE product_service = ? AND status <> 'Rejected' ORDER BY id",
            [$q['quotation_no']]
        );
        if ($deals) {
            return $q['quotation_no'] . ' has a deal (' . implode(', ', array_map(static fn (array $d): string => '#' . $d['id'], $deals))
                . '). Reject or delete the deal first, then delete the quotation.';
        }
        return null;
    }

    /** Hide the quotation for good. The daily import leaves it hidden. */
    public static function remove(array $q): void
    {
        $now = (string) Database::fetch('SELECT NOW() AS t')['t'];      // database clock: PHP may be on UTC
        Database::execute(
            'UPDATE job_quotations SET removed_at = COALESCE(removed_at, ?), deleted_at = ?, deleted_by = ? WHERE id = ?',
            [$now, $now, Auth::id(), $q['id']]
        );
        AuditLog::record('QUOTATION_DELETED', 'job_quotations', (int) $q['id'],
            ['quotation_no' => $q['quotation_no'], 'company' => $q['company'], 'client' => $q['client_name'], 'value' => $q['quotation_value'], 'payment_date' => $q['payment_date'] ?? null],
            []);
    }

    /**
     * @param array<int, array<string, mixed>> $deals rows with id, client_name, product_service
     * @return array<int, array<string, mixed>> deal id => its quotation (deals without one are absent)
     */
    public static function forDeals(array $deals): array
    {
        $nos = array_values(array_unique(array_filter(array_map(
            static fn (array $d): string => (string) ($d['product_service'] ?? ''),
            $deals
        ), 'strlen')));
        if ($nos === [] || !self::available()) {
            return [];
        }
        $in = implode(',', array_fill(0, count($nos), '?'));
        $byNo = [];
        foreach (Database::fetchAll("SELECT * FROM job_quotations WHERE removed_at IS NULL AND quotation_no IN ($in) ORDER BY created_date, id", $nos) as $q) {
            if (!QuotationAccess::canSee($q['company'])) {
                continue;
            }
            $byNo[mb_strtoupper($q['quotation_no'])] = $q;
        }

        $out = [];
        foreach ($deals as $d) {
            $q = $byNo[mb_strtoupper((string) ($d['product_service'] ?? ''))] ?? null;
            if ($q !== null) {
                $out[(int) $d['id']] = $q;
            }
        }
        return $out;
    }

    /**
     * Newest first, for the Quotations page. A rejected deal does not count as "logged".
     *
     * @param array{search?: string, show?: string} $filters show: '' all | 'open' no deal yet | 'logged'
     * @return array{rows: array, total: int, page: int, pages: int}
     */
    public static function listing(array $filters, int $page): array
    {
        $where = ['q.removed_at IS NULL'];
        $params = [];
        $hidden = QuotationAccess::hidden();                       // other teams' companies
        if ($hidden) {
            $where[] = 'q.company NOT IN (' . implode(',', array_fill(0, count($hidden), '?')) . ')';
            array_push($params, ...$hidden);
        }
        if (($filters['company'] ?? '') !== '') {
            $where[] = 'q.company = ?';
            $params[] = $filters['company'];
        }
        if (($filters['search'] ?? '') !== '') {
            $where[] = '(q.quotation_no LIKE ? OR q.client_name LIKE ? OR q.invoice_no LIKE ?)';
            $like = '%' . addcslashes($filters['search'], '\\%_') . '%';
            array_push($params, $like, $like, $like);
        }
        $hasDeal = 'EXISTS (SELECT 1 FROM deals d WHERE ' . self::LINK . " AND d.status <> 'Rejected')";
        if (($filters['show'] ?? '') === 'open') {
            $where[] = 'NOT ' . $hasDeal;
        } elseif (($filters['show'] ?? '') === 'logged') {
            $where[] = $hasDeal;
        } elseif (($filters['show'] ?? '') === 'approve' && PaymentIncentive::available() && Auth::allows('ledger.approve')) {
            $where[] = "EXISTS (SELECT 1 FROM deals d JOIN agent_incentives ai ON ai.deal_id = d.id
                        JOIN incentive_rules ir ON ir.id = ai.rule_id WHERE " . self::LINK . "
                        AND ir.rule_type = 'payment' AND ai.status = 'pending' AND ai.payout_batch_id IS NULL)";
        }
        $whereSql = implode(' AND ', $where);

        $total = (int) Database::fetch("SELECT COUNT(*) AS n FROM job_quotations q WHERE $whereSql", $params)['n'];
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = max(1, min($page, $pages));
        $offset = ($page - 1) * self::PER_PAGE;

        $rows = Database::fetchAll(
            "SELECT q.* FROM job_quotations q WHERE $whereSql
             ORDER BY q.created_date DESC, q.id DESC LIMIT " . self::PER_PAGE . " OFFSET $offset",
            $params
        );

        $deals = [];
        if ($rows) {
            $ids = implode(',', array_map(static fn (array $r): int => (int) $r['id'], $rows));
            $linked = Database::fetchAll(
                'SELECT q.id AS quotation_id, d.id, d.status, d.agent_id, u.name AS agent_name
                 FROM job_quotations q
                 JOIN deals d ON ' . self::LINK . "
                 JOIN users u ON u.id = d.agent_id
                 WHERE q.id IN ($ids) ORDER BY d.id"
            );
            foreach ($linked as $d) {
                $d['payment'] = PaymentIncentive::available() ? PaymentIncentive::forDeal((int) $d['id']) : null;
                $deals[(int) $d['quotation_id']][] = $d;
            }
        }
        foreach ($rows as &$r) {
            $r['deals'] = $deals[(int) $r['id']] ?? [];
        }
        unset($r);

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /**
     * Imported quotations for the dropdown on the deal form, newest first, in the same shape as the live search.
     * Nothing typed: only those not on a deal yet. Typed: any match (the form warns about logged ones).
     * No join with deals, so it works whatever collation the two tables have.
     */
    public static function choices(string $q, int $limit = 50): array
    {
        if (!self::available()) {
            return [];
        }
        $where = ['removed_at IS NULL'];
        $params = [];
        $exclude = static function (string $column, array $values) use (&$where, &$params): void {
            if ($values) {
                $where[] = "$column NOT IN (" . implode(',', array_fill(0, count($values), '?')) . ')';
                array_push($params, ...array_values($values));
            }
        };
        $exclude('company', QuotationAccess::hidden());
        if ($q === '') {
            $exclude('quotation_no', array_column(Database::fetchAll(
                "SELECT DISTINCT product_service FROM deals WHERE product_service <> '' AND status <> 'Rejected'"
            ), 'product_service'));
        } else {
            $where[] = '(quotation_no LIKE ? OR client_name LIKE ? OR subject LIKE ?)';
            $like = '%' . addcslashes($q, '\\%_') . '%';
            array_push($params, $like, $like, $like);
        }
        $rows = Database::fetchAll(
            'SELECT * FROM job_quotations WHERE ' . implode(' AND ', $where) . ' ORDER BY created_date DESC, id DESC LIMIT ' . $limit,
            $params
        );
        return array_map(static fn (array $r): array => [
            'quotation_no'    => $r['quotation_no'],
            'customer_name'   => $r['client_name'],
            'subject'         => $r['subject'],
            'quotation_value' => (float) $r['quotation_value'],
            'stage_name'      => $r['stage_name'],
            'company'         => $r['company'],
        ], $rows);
    }

    /** @return array<int, array{company: string, last_sync: string, n: int}> */
    public static function syncStatus(): array
    {
        return array_values(array_filter(Database::fetchAll(
            'SELECT company, MAX(synced_at) AS last_sync, SUM(removed_at IS NULL) AS n
             FROM job_quotations GROUP BY company ORDER BY company'
        ), static fn (array $r): bool => QuotationAccess::canSee($r['company'])));
    }
}
