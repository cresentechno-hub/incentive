<?php

/**
 * E-mails ALERT_EMAIL about duplicate quotation numbers. A mail problem never stops the user's own action.
 *  - blocked(): someone was just stopped from logging / approving a number that another deal has
 *  - daily():   duplicates that already exist (run by cron/sync_quotations.php), e-mailed once per new finding
 */
class DuplicateAlert
{
    private const REPEAT_AFTER = 3600; // the same person repeating the same attempt: one e-mail an hour

    /** @param string $action what was attempted, e.g. "log a new deal" */
    public static function blocked(string $action, string $quotationNo, int $otherDealId): void
    {
        try {
            if (ALERT_EMAIL === '') {
                return;
            }
            $key = 'blocked|' . Auth::id() . '|' . $action . '|' . mb_strtoupper($quotationNo);
            $state = self::state();
            if (($state['recent'][$key] ?? 0) > time() - self::REPEAT_AFTER) {
                return;
            }
            $other = Deal::getWithAgent($otherDealId);
            $body = 'A duplicate quotation number was stopped.' . "\n\n"
                . "Quotation No : $quotationNo\n"
                . 'Attempted by : ' . (Auth::user()['name'] ?? 'unknown') . ' (' . Auth::role() . ")\n"
                . "Tried to     : $action\n\n"
                . "It is already on:\n" . ($other ? self::describe($other) : "  deal #$otherDealId") . "\n\n"
                . 'Nothing was changed. Deals: ' . url('deals') . "\n";
            if (Mailer::send(ALERT_EMAIL, "Duplicate quotation $quotationNo stopped", $body)) {
                $state['recent'] = array_filter($state['recent'] ?? [], static fn ($t) => $t > time() - self::REPEAT_AFTER);
                $state['recent'][$key] = time();
                self::save($state);
            }
        } catch (Throwable $e) {
            error_log('DuplicateAlert: ' . $e->getMessage());
        }
    }

    /** @return array{found: int, sent: bool} */
    public static function daily(): array
    {
        $sections = [];
        $found = 0;

        $numbers = Database::fetchAll(
            "SELECT product_service AS no FROM deals WHERE product_service <> '' AND status <> 'Rejected'
             GROUP BY product_service HAVING COUNT(*) > 1 ORDER BY product_service"
        );
        foreach ($numbers as $n) {
            $deals = Database::fetchAll(
                "SELECT d.*, u.name AS agent_name FROM deals d JOIN users u ON u.id = d.agent_id
                 WHERE d.product_service = ? AND d.status <> 'Rejected' ORDER BY d.id",
                [$n['no']]
            );
            $sections[] = "Quotation {$n['no']} is on " . count($deals) . " deals:\n" . implode("\n", array_map([self::class, 'describe'], $deals));
            $found++;
        }

        // the quotation number should be unique in the Job Order system too, or the wrong invoice could be shown
        if (JobQuotation::available()) {
            $shared = Database::fetchAll(
                'SELECT quotation_no AS no, GROUP_CONCAT(company ORDER BY company SEPARATOR \', \') AS companies
                 FROM job_quotations WHERE removed_at IS NULL GROUP BY quotation_no HAVING COUNT(*) > 1 ORDER BY quotation_no'
            );
            foreach ($shared as $s) {
                $sections[] = "Quotation {$s['no']} exists in more than one Job Order company: {$s['companies']}";
                $found++;
            }
        }

        $state = self::state();
        $signature = $found ? sha1(implode("\n", $sections)) : '';
        $sent = false;
        if ($found && ALERT_EMAIL !== '' && ($state['daily'] ?? '') !== $signature) {
            $body = "Duplicate quotation numbers found:\n\n" . implode("\n\n", $sections)
                . "\n\nPlease correct or reject the extra deals: " . url('deals') . "\n";
            $sent = Mailer::send(ALERT_EMAIL, "Duplicate quotation numbers: $found found", $body);
        }
        if ($sent || !$found) {
            $state['daily'] = $signature;
            self::save($state);
        }
        return ['found' => $found, 'sent' => $sent];
    }

    private static function describe(array $d): string
    {
        return sprintf('  deal #%d - %s, client %s, %s, %s', $d['id'], $d['agent_name'], $d['client_name'], money((float) $d['deal_value']), $d['status']);
    }

    private static function state(): array
    {
        $file = STORAGE_PATH . '/alerts.json';
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        return is_array($data) ? $data : [];
    }

    private static function save(array $state): void
    {
        file_put_contents(STORAGE_PATH . '/alerts.json', json_encode($state), LOCK_EX);
    }
}
