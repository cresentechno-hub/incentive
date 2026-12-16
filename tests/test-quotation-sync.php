<?php
/**
 * Daily quotation import, end to end against the LOCAL Job Order system.
 *   php tests/test-quotation-sync.php [--keep]
 * Uses a throw-away database (incentive_sync_test), temporary API keys and ZZSYNC-marked job orders,
 * and removes all three afterwards. The incentive_system database is never touched.
 */
if (PHP_SAPI !== 'cli') { exit; }
define('MAIL_DRIVER', 'log');                                   // tests never send e-mail
define('STORAGE_PATH', sys_get_temp_dir() . '/incentive-tests');
@mkdir(STORAGE_PATH, 0700, true);

$root = dirname(__DIR__);
$cst  = dirname($root) . '/cst-job-order-system';
$keep = in_array('--keep', $argv, true);
const DB_NAME = 'incentive_sync_test';
const MARK = 'ZZSYNC';

$pdo = static fn (string $db = '') => new PDO('mysql:host=localhost;charset=utf8mb4' . ($db !== '' ? ";dbname=$db" : ''), 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server = $pdo();
$server->exec('DROP DATABASE IF EXISTS ' . DB_NAME);
$server->exec('CREATE DATABASE ' . DB_NAME . ' CHARACTER SET utf8mb4');
$schema = $pdo(DB_NAME)->query(file_get_contents($root . '/database/schema.sql'));
while ($schema->nextRowset()) {}
unset($schema);

define('BASE_PATH', $root);
ob_start();
require $root . '/bootstrap.php';

$pass = 0; $fail = 0;
function ok(bool $c, string $label, string $detail = ''): void
{
    global $pass, $fail;
    $c ? $pass++ : $fail++;
    echo ($c ? '  PASS  ' : '  FAIL  ') . $label . (!$c && $detail !== '' ? "  [$detail]" : '') . "\n";
}

// ── Job Order side: temporary keys + marked job orders ──
$keyFile = $cst . '/config/api_keys.php';
$backup = is_file($keyFile) ? file_get_contents($keyFile) : null;
$keys = ['cst-tom' => bin2hex(random_bytes(24)), 'cst-chong' => bin2hex(random_bytes(24))];
file_put_contents($keyFile, "<?php\nreturn " . var_export($keys, true) . ";\n");
$tom = $pdo('cst_jo_tom');
$chong = $pdo('cst_jo_chong');
$clean = static function () use ($tom, $chong, $keyFile, $backup): void {
    foreach ([$tom, $chong] as $db) {
        $db->exec('SET FOREIGN_KEY_CHECKS = 0');
        $db->exec("DELETE FROM job_orders WHERE quotation_no LIKE '" . MARK . "%'");
        $db->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
    if ($backup === null) { @unlink($keyFile); } else { file_put_contents($keyFile, $backup); }
};
register_shutdown_function($clean);

$mk = static function (PDO $db, string $no, string $client, string $cost, string $invoice = '') {
    $admin = (int) $db->query("SELECT id FROM users WHERE username='demoadmin'")->fetchColumn();
    $stage = (int) $db->query("SELECT id FROM job_stages WHERE stage_code='1'")->fetchColumn();
    $db->prepare("INSERT INTO job_orders (quotation_no, customer_name, subject, total_cost, invoice_no, job_start_date, assigned_to, stage_id, created_by, quotation_file_path, quotation_file_original_name) VALUES (?,?,?,?,?,CURDATE(),?,?,?,'uploads/none/x.pdf','x.pdf')")
       ->execute([$no, $client, 'CCTV works', $cost, $invoice ?: null, $admin, $stage, $admin]);
};
$mk($tom, MARK . '-1', MARK . ' Alpha & Sons Sdn Bhd', '15000.00', '2026/1790');
$mk($tom, MARK . '-2', MARK . ' Beta Sdn Bhd', '999.00');
$mk($chong, MARK . '-C', MARK . ' Chong Client', '200.00', 'CHONG-INV');

$url = 'http://cst-job-order-system.localhost';
$sources = [
    ['name' => 'CST-Tom',   'url' => $url, 'key' => $keys['cst-tom']],
    ['name' => 'CST-Chong', 'url' => $url, 'key' => $keys['cst-chong']],
];
$row = static fn (string $company, string $no) => Database::fetch('SELECT * FROM job_quotations WHERE company = ? AND quotation_no = ?', [$company, $no]);

echo "== Import ==\n";
$r = QuotationSync::run($sources);
ok($r[0]['error'] === null && $r[1]['error'] === null, 'both companies import', json_encode($r));
ok($r[0]['warning'] === null && $r[0]['new'] === $r[0]['total'] && $r[0]['total'] >= 3, 'every quotation is new the first time', json_encode($r[0]));
$today = (string) $tom->query('SELECT CURDATE()')->fetchColumn();
$a = $row('CST-Tom', MARK . '-1');
ok($a && $a['client_name'] === MARK . ' Alpha & Sons Sdn Bhd' && $a['invoice_no'] === '2026/1790' && $a['created_date'] === $today && (float) $a['quotation_value'] === 15000.0, 'quotation no, client, invoice no, created date and value are stored', json_encode($a));
$before = (int) Database::fetch('SELECT COUNT(*) n FROM job_quotations')['n'];
$r = QuotationSync::run($sources);
ok($r[0]['new'] === 0 && (int) Database::fetch('SELECT COUNT(*) n FROM job_quotations')['n'] === $before, 'running again adds nothing (no duplicates)');

echo "\n== Link to deals ==\n";
$adminId = (int) Database::fetch("SELECT id FROM users WHERE username='demoadmin'")['id'];
$deal = static fn (string $no, string $client, string $status = 'Pending') => Deal::insert(['agent_id' => $adminId, 'client_name' => $client, 'product_service' => $no, 'deal_value' => 1, 'closing_date' => date('Y-m-d'), 'status' => $status]);
$d1 = $deal(strtolower(MARK) . '-1', 'typed differently');
$d2 = $deal(MARK . '-C', 'a name that does not match');
$d4 = $deal(MARK . '-2', MARK . ' Beta Sdn Bhd', 'Rejected');
$map = JobQuotation::forDeals(Deal::getAllWithAgents());
ok(($map[$d1]['invoice_no'] ?? '') === '2026/1790', 'a deal links by quotation no (capital letters do not matter)');
ok(($map[$d2]['invoice_no'] ?? '') === 'CHONG-INV', 'only the quotation no is checked: the client name does not matter');
$find = static fn (array $f, string $no) => array_values(array_filter(JobQuotation::listing($f, 1)['rows'], static fn ($q) => $q['quotation_no'] === $no));
$open = JobQuotation::listing(['show' => 'open', 'search' => MARK], 1)['rows'];
$openKeys = array_map(static fn ($q) => $q['company'] . ':' . $q['quotation_no'], $open);
sort($openKeys);
ok($openKeys === ['CST-Tom:' . MARK . '-2'], '"No deal yet" lists a quotation whose only deal is rejected, not the logged ones', json_encode($openKeys));
ok(count($find(['show' => 'logged', 'search' => MARK], MARK . '-1')) === 1, '"Has a deal" lists a logged quotation');
ok(count($find(['search' => '2026/1790'], MARK . '-1')) === 1, 'search finds by invoice no');

echo "\n== Changes on the Job Order side ==\n";
$tom->exec("UPDATE job_orders SET invoice_no = '2026/1801' WHERE quotation_no = '" . MARK . "-2'");
$tom->exec("UPDATE job_orders SET is_deleted = 1 WHERE quotation_no = '" . MARK . "-1'");
$r = QuotationSync::run($sources);
ok($row('CST-Tom', MARK . '-2')['invoice_no'] === '2026/1801', 'a later invoice number arrives on the next run');
ok($r[0]['removed'] === 1 && $row('CST-Tom', MARK . '-1')['removed_at'] !== null, 'a job order deleted there is marked removed', json_encode($r[0]));
ok(!isset(JobQuotation::forDeals(Deal::getAllWithAgents())[$d1]) && !$find([], MARK . '-1'), 'and no longer shows');
ok((int) Database::fetch('SELECT COUNT(*) n FROM deals')['n'] === 3, 'deals are never changed by the import');
$tom->exec("UPDATE job_orders SET is_deleted = 0 WHERE quotation_no = '" . MARK . "-1'");
QuotationSync::run($sources);
ok($row('CST-Tom', MARK . '-1')['removed_at'] === null, 'restored there = back here');

echo "\n== Deleting a quotation here ==\n";
$mk($tom, MARK . '-3', MARK . ' Gamma Sdn Bhd', '300.00');
QuotationSync::run($sources);
$g = $row('CST-Tom', MARK . '-3');
ok($g && $g['removed_at'] === null && $g['deleted_at'] === null, 'a new quotation is not deleted');
ok(JobQuotation::deleteBlocker($g) === null, 'one without a deal may be deleted');
ok(str_contains((string) JobQuotation::deleteBlocker($row('CST-Tom', MARK . '-1')), '#' . $d1), 'one with a live deal is refused and names the deal', (string) JobQuotation::deleteBlocker($row('CST-Tom', MARK . '-1')));
ok(JobQuotation::deleteBlocker($row('CST-Tom', MARK . '-2')) === null, 'a Rejected deal does not count');
JobQuotation::remove($g);
$g = $row('CST-Tom', MARK . '-3');
ok($g['removed_at'] !== null && $g['deleted_at'] !== null && !$find([], MARK . '-3'), 'delete hides it');
$tom->exec("UPDATE job_orders SET customer_name = '" . MARK . " Gamma Renamed' WHERE quotation_no = '" . MARK . "-3'");
$r = QuotationSync::run($sources);
$g = $row('CST-Tom', MARK . '-3');
ok($g['removed_at'] !== null && $g['deleted_at'] !== null && $r[0]['new'] === 0 && !$find([], MARK . '-3'), 'the next import does not bring it back, even when it changed over there');
$tom->exec("UPDATE job_orders SET is_deleted = 1 WHERE quotation_no = '" . MARK . "-3'");
QuotationSync::run($sources);
$tom->exec("UPDATE job_orders SET is_deleted = 0 WHERE quotation_no = '" . MARK . "-3'");
QuotationSync::run($sources);
ok($row('CST-Tom', MARK . '-3')['removed_at'] !== null, 'nor when it is deleted and restored over there');
echo "\n== Failures change nothing ==\n";
$snapshot = Database::fetchAll('SELECT * FROM job_quotations ORDER BY id');
$r = QuotationSync::run([
    ['name' => 'CST-Tom', 'url' => $url, 'key' => str_repeat('x', 48)],
    ['name' => 'CST-Chong', 'url' => 'http://example.invalid', 'key' => $keys['cst-chong']],
]);
ok($r[0]['error'] === 'the API key was refused', 'wrong key is reported', (string) $r[0]['error']);
ok(str_contains((string) $r[1]['error'], 'https://'), 'a plain-http internet address is refused', (string) $r[1]['error']);
ok(Database::fetchAll('SELECT * FROM job_quotations ORDER BY id') === $snapshot, 'stored quotations are untouched');

echo "\n== Pages ==\n";
$user = Database::fetch("SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?", [$adminId]);
$_SESSION += ['user_id' => $adminId, 'user_role' => 'Admin', 'user' => $user];
$_SERVER['REQUEST_METHOD'] = 'GET';
$page = static function (string $path, callable $run): string {
    $_SERVER['REQUEST_URI'] = '/' . $path;
    ob_start(); $run(); return (string) ob_get_clean();
};
$q = $row('CST-Tom', MARK . '-2');
$list = $page('quotations', static fn () => (new QuotationController())->index());
ok(str_contains($list, '2026/1801') && str_contains($list, 'Alpha &amp; Sons') && str_contains($list, 'deals/create?quotation=' . $q['id']) && !preg_match('/(Warning|Notice|Deprecated|Fatal error)\b.*on line/', $list), 'Quotations page renders with invoice numbers and "Log deal"');
$deals = $page('deals', static fn () => (new DealController())->index());
ok(str_contains($deals, '<th>Invoice No</th>') && str_contains($deals, 'CHONG-INV') && str_contains($deals, 'quoted ' . date('d M Y', strtotime($today))) && !preg_match('/(Warning|Notice|Deprecated|Fatal error)\b.*on line/', $deals), 'Deals list shows invoice no and quotation date');
$_GET['quotation'] = $q['id'];
$form = $page('deals/create', static fn () => (new DealController())->create());
ok(str_contains($form, 'value="' . MARK . '-2"') && str_contains($form, 'value="' . MARK . ' Beta Sdn Bhd"') && str_contains($form, 'value="999.00"') && str_contains($form, '/deals/store'), '"Log deal" opens a new deal with the quotation filled in');
$_SESSION['user_role'] = 'Agent';
$form = $page('deals/create', static fn () => (new DealController())->create());
ok(str_contains($form, 'value="' . MARK . '-2"'), 'an agent can start a deal from a quotation that is open to them');
unset($_GET['quotation']);

if ($keep) {
    foreach (['quotations' => $list, 'deals' => $deals] as $name => $html) {
        file_put_contents("$root/public/_zz_$name.html", $html);
    }
    echo "\n(kept: database " . DB_NAME . " and public/_zz_*.html)\n";
} else {
    $server->exec('DROP DATABASE ' . DB_NAME);
}
echo "\n$pass passed, $fail failed\n";
ob_end_flush();
exit($fail ? 1 : 0);
