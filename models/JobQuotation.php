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
                'SELECT q.id AS quotation_id, d.id, d.status, u.name AS agent_name
                 FROM job_quotations q
                 JOIN deals d ON ' . self::LINK . "
                 JOIN users u ON u.id = d.agent_id
                 WHERE q.id IN ($ids) ORDER BY d.id"
            );
            foreach ($linked as $d) {
                $deals[(int) $d['quotation_id']][] = $d;
            }
        }
        foreach ($rows as &$r) {
            $r['deals'] = $deals[(int) $r['id']] ?? [];
        }
        unset($r);

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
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
