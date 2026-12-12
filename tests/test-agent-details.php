<?php
/**
 * Agent details (IC, address, contact, bank account): validation, saving, audit masking and where they show.
 *   php tests/test-agent-details.php
 * Uses a throw-away database (incentive_details_test) built by applying migration 002 to a users table without
 * the columns, the same way a live database is upgraded. The incentive_system database is never touched.
 */
if (PHP_SAPI !== 'cli') { exit; }
define('MAIL_DRIVER', 'log');                                   // tests never send e-mail
define('STORAGE_PATH', sys_get_temp_dir() . '/incentive-tests');
@mkdir(STORAGE_PATH, 0700, true);

$root = dirname(__DIR__);
const DB_NAME = 'incentive_details_test';

$server = new PDO('mysql:host=localhost;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec('DROP DATABASE IF EXISTS ' . DB_NAME);
$server->exec('CREATE DATABASE ' . DB_NAME . ' CHARACTER SET utf8mb4');
$server->exec('USE ' . DB_NAME);
$run = static function (string $sql) use ($server): void {
    $st = $server->query($sql);
    while ($st->nextRowset()) {}
};
$run(file_get_contents($root . '/database/schema.sql'));
$run('ALTER TABLE users DROP ic_no, DROP contact_no, DROP address, DROP bank_name, DROP bank_account_no');
$run(file_get_contents($root . '/database/migrations/002_agent_details.sql'));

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

$call = static function (object $o, string $method, ...$args) {
    return (new ReflectionMethod($o, $method))->invoke($o, ...$args);
};
$agents = new AgentController();
$base = ['name' => 'Test Agent', 'email' => 'zz@example.test', 'username' => 'zz.agent', 'password' => 'x-test-' . bin2hex(random_bytes(6))];
$good = [
    'ic_no' => '900101-14-5678', 'contact_no' => '+60 12-345 6789', 'address' => "12, Jalan Contoh\r\nTaman Ujian, 43000 Kajang",
    'bank_name' => 'Maybank', 'bank_account_no' => '001401234567',
];

echo "== Validation ==\n";
ok($call($agents, 'validate', $base + $good) === [], 'good details are accepted', json_encode($call($agents, 'validate', $base + $good)));
ok($call($agents, 'validate', $base) === [], 'all five fields are optional');
foreach (['ic_no' => '12', 'contact_no' => 'call me', 'bank_name' => '=HYPERLINK(1)', 'bank_account_no' => '12ab56', 'address' => str_repeat('a', 501)] as $field => $bad) {
    ok(count($call($agents, 'validate', [$field => $bad] + $base)) === 1, "bad $field is refused");
}

echo "\n== Saving ==\n";
$agentRole = (int) Database::fetch("SELECT id FROM roles WHERE name='Agent'")['id'];
$id = User::insert(['role_id' => $agentRole, 'name' => 'Test Agent', 'email' => 'zz@example.test', 'password_hash' => 'x', 'status' => 'active'] + $call($agents, 'details', $good));
$u = User::findWithRole($id);
ok($u['ic_no'] === $good['ic_no'] && $u['bank_account_no'] === '001401234567' && str_contains($u['address'], "Contoh\nTaman"), 'details are stored (leading zeros kept, two-line address)');
$blank = $call($agents, 'details', ['ic_no' => '  ']);
ok($blank === array_fill_keys(array_keys($good), null), 'blank fields are stored as empty (NULL)');
$audit = $call($agents, 'forAudit', $u);
ok(!isset($audit['password_hash']) && $audit['ic_no'] === '****5678' && $audit['bank_account_no'] === '****4567', 'the audit trail gets no password hash and only the last 4 of IC / account');

echo "\n== Where they show ==\n";
$admin = Database::fetch("SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id=u.role_id WHERE r.name='Admin'");
$_SESSION += ['user_id' => (int) $admin['id'], 'user_role' => 'Admin', 'user' => $admin];
$_SERVER['REQUEST_METHOD'] = 'GET';
$page = static function (string $path, callable $run): string {
    $_SERVER['REQUEST_URI'] = '/' . $path;
    ob_start(); $run(); return (string) ob_get_clean();
};
$clean = static fn (string $h): bool => !preg_match('/(Warning|Notice|Deprecated|Fatal error)\b.*on line/', $h);

$form = $page('agents/edit', static fn () => $agents->edit($id));
ok($clean($form) && str_contains($form, 'value="001401234567"') && str_contains($form, 'name="contact_no"') && str_contains($form, 'Taman Ujian'), 'edit form shows the saved details');
$list = $page('agents', static fn () => $agents->index());
ok($clean($list) && str_contains($list, '+60 12-345 6789') && !str_contains($list, '001401234567'), 'user list shows the contact no, not the account no');
$view = $page('agents/view', static fn () => $agents->view($id));
ok($clean($view) && str_contains($view, '900101-14-5678') && str_contains($view, 'Maybank'), 'performance page shows the details');

$rule = (int) Database::fetch('SELECT id FROM incentive_rules LIMIT 1')['id'];
$batch = PayoutBatch::insert(['batch_date' => date('Y-m-d'), 'payout_period' => '2026-12', 'status' => 'draft', 'processed_by' => $admin['id']]);
Database::execute("INSERT INTO agent_incentives (agent_id, rule_id, earned_amount, status, payout_period, payout_batch_id) VALUES (?, ?, 50, 'approved', '2026-12', ?)", [$id, $rule, $batch]);
$payout = $page('payouts/view', static fn () => (new PayoutController())->view($batch));
ok($clean($payout) && str_contains($payout, 'Maybank') && str_contains($payout, '001401234567'), 'payout batch shows where to pay');

$_SESSION['user_role'] = 'Agent';
$dash = $page('deals/create', static fn () => (new DealController())->create());
ok(!str_contains($dash, '001401234567'), 'an agent\'s own pages do not expose the account no');

// The CSV export ends with exit, so it is checked from a shutdown handler.
$_SESSION['user_role'] = 'Admin';
register_shutdown_function(static function () use ($server) {
    global $pass, $fail;
    $csv = (string) ob_get_clean();
    ok(str_contains($csv, 'Agent,"IC No",Bank,"Account No"') && str_contains($csv, '"=""001401234567"""') && str_contains($csv, 'Maybank'), 'payout CSV has IC, bank and account no (as text for Excel)', $csv);
    $server->exec('DROP DATABASE ' . DB_NAME);
    echo "\n$pass passed, $fail failed\n";
    exit($fail ? 1 : 0);
});
ob_start();
(new PayoutController())->export($batch);
