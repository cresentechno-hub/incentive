<?php

/**
 * Copies the quotation list of every configured Job Order company into job_quotations.
 * Run daily by cron/sync_quotations.php, or by the "Update now" button. Safe to run any number of times.
 * Nothing else is touched: deals, incentives and payouts are never written here.
 */
class QuotationSync
{
    private const PAGE = 200;
    private const MAX_PAGES = 500;

    /**
     * @param ?array $sources override for tests; default JOBORDER_SOURCES
     * @return array<int, array{company: string, total: int, new: int, removed: int, warning: ?string, error: ?string}>
     */
    public static function run(?array $sources = null): array
    {
        $report = [];
        foreach ($sources ?? JobOrderClient::sources() as $source) {
            $line = ['company' => $source['name'], 'total' => 0, 'new' => 0, 'removed' => 0, 'warning' => null, 'error' => null];
            try {
                self::company($source, $line);
            } catch (Throwable $e) {
                // client messages are key-free; database details go to the log only
                $line['error'] = $e instanceof PDOException ? 'database error - see storage/error.log' : $e->getMessage();
                error_log('QuotationSync: ' . $source['name'] . ' - ' . $e->getMessage());
            }
            $report[] = $line;
        }
        return $report;
    }

    private static function company(array $source, array &$line): void
    {
        $company = mb_substr($source['name'], 0, 50);

        // Read the whole list first, so a connection that drops half way changes nothing.
        $items = [];
        $total = 0;
        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $res = JobOrderClient::page($source, $page * self::PAGE, self::PAGE);
            $total = $res['total'];
            foreach ($res['items'] as $it) {
                if ($it['quotation_no'] !== '') {
                    $items[mb_strtoupper($it['quotation_no'])] = $it;
                }
            }
            if (count($res['items']) < self::PAGE) {
                break;
            }
        }
        $line['total'] = count($items);

        $now = (string) Database::fetch('SELECT NOW() AS t')['t'];   // database clock: PHP may be on UTC
        $known = [];
        foreach (Database::fetchAll('SELECT quotation_no FROM job_quotations WHERE company = ?', [$company]) as $r) {
            $known[mb_strtoupper((string) $r['quotation_no'])] = true;
        }

        // A quotation deleted here (migration 011) stays removed; one that was only deleted over there comes back when restored there.
        $back = JobQuotation::deleteAvailable() ? 'IF(deleted_at IS NULL, NULL, removed_at)' : 'NULL';

        Database::beginTransaction();
        try {
            foreach ($items as $key => $it) {
                if ($it['invoice_no'] === null || $it['created_date'] === null) {
                    $line['warning'] = 'the Job Order system does not send invoice no / created date yet - update it';
                }
                // NULL (not sent) keeps what was stored before
                Database::execute(
                    'INSERT INTO job_quotations
                        (company, quotation_no, client_name, subject, invoice_no, quotation_value, created_date, stage_name, first_seen_at, synced_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                        client_name = VALUES(client_name), subject = VALUES(subject),
                        invoice_no = IF(?, invoice_no, VALUES(invoice_no)),
                        quotation_value = VALUES(quotation_value),
                        created_date = COALESCE(VALUES(created_date), created_date),
                        stage_name = VALUES(stage_name), synced_at = VALUES(synced_at), removed_at = ' . $back,
                    [
                        $company,
                        mb_substr($it['quotation_no'], 0, 50),
                        mb_substr(Security::sanitize($it['customer_name']), 0, 150),
                        mb_substr(Security::sanitize($it['subject']), 0, 255),
                        mb_substr((string) $it['invoice_no'], 0, 255),
                        $it['quotation_value'],
                        $it['created_date'] ?: null,
                        mb_substr($it['stage_name'], 0, 100),
                        $now,
                        $now,
                        $it['invoice_no'] === null ? 1 : 0,
                    ]
                );
                if (!isset($known[$key])) {
                    $line['new']++;
                }
            }

            // Gone from the Job Order system = deleted there. Only judged when the whole list really arrived.
            if ($line['total'] >= $total) {
                foreach (Database::fetchAll('SELECT id, quotation_no FROM job_quotations WHERE company = ? AND removed_at IS NULL', [$company]) as $r) {
                    if (!isset($items[mb_strtoupper((string) $r['quotation_no'])])) {
                        Database::execute('UPDATE job_quotations SET removed_at = ? WHERE id = ?', [$now, $r['id']]);
                        $line['removed']++;
                    }
                }
            }
            Database::commit();
        } catch (Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }
}
