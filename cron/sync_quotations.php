<?php
/**
 * Daily import of the Job Order quotation list. Command line only:
 *   php cron/sync_quotations.php
 * Exit code 0 = every company updated, 1 = something needs attention (cPanel e-mails the output).
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/bootstrap.php';

// php cron/sync_quotations.php --test-email   checks that alert e-mails arrive, and does nothing else
if (in_array('--test-email', $argv, true)) {
    $ok = Mailer::send(ALERT_EMAIL, 'Test message from ' . APP_NAME, "If you can read this, duplicate quotation alerts will reach you.\n");
    echo $ok ? (MAIL_DRIVER === 'log' ? "Written to storage/mail.log (nothing sent: not a production site).\n" : 'Handed to the mail server for ' . ALERT_EMAIL . " - check the inbox and Junk.\n") : "Could not send - check ALERT_EMAIL and storage/error.log.\n";
    exit($ok ? 0 : 1);
}

// Duplicate check first: it needs no Job Order system. Runs again after the import so new quotations are included.
$reportDuplicates = static function (): void {
    $d = DuplicateAlert::daily();
    if ($d['found']) {
        echo date('Y-m-d H:i') . " {$d['found']} duplicate quotation number(s)" . ($d['sent'] ? ', e-mail sent' : '') . "\n";
    }
};

if (!JobOrderClient::isConfigured()) {
    $reportDuplicates();
    echo "No Job Order system is configured (JOBORDER_SOURCES in config.local.php).\n";
    exit(1);
}
if (!JobQuotation::available()) {
    $reportDuplicates();
    echo "Table job_quotations is missing - import database/migrations/001_job_quotations.sql first.\n";
    exit(1);
}

set_time_limit(0);
$failed = false;
foreach (QuotationSync::run() as $r) {
    if ($r['error'] !== null) {
        $failed = true;
        echo date('Y-m-d H:i') . " {$r['company']}: FAILED - {$r['error']}\n";
        continue;
    }
    echo date('Y-m-d H:i') . " {$r['company']}: {$r['total']} quotations, {$r['new']} new, {$r['removed']} removed\n";
    if ($r['warning'] !== null) {
        $failed = true;
        echo "  WARNING: {$r['warning']}\n";
    }
}
$reportDuplicates();
exit($failed ? 1 : 0);
