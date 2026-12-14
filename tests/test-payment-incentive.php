<?php
/**
 * Payment-date incentive, through the real router.
 *   php tests/test-payment-incentive.php
 * Uses a throw-away database (incentive_payment_test); the incentive_system database is never touched.
 */
if (PHP_SAPI !== 'cli') { exit; }
define('MAIL_DRIVER', 'log');
define('STORAGE_PATH', sys_get_temp_dir() . '/incentive-tests');
@mkdir(STORAGE_PATH, 0700, true);

const DB_NAME = 'incentive_payment_test';
define('APP_DEBUG', false);
$root = dirname(__DIR__);

// ── worker: one request ──
if (($argv[1] ?? '') === '--request') {
    $req = json_decode(base64_decode($argv[2]), true);
    ini_set('session.use_cookies', '0');
    ini_set('display_errors', '0');
    session_start();
    $_SESSION = $req['session'] + ['csrf_token' => 'test-token'];
    $_SERVER['REQUEST_METHOD'] = $req['method'];
    $_SERVER['REQUEST_URI'] = '/' . $req['path'];
    parse_str((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY), $_GET);
    $_POST = $req['method'] === 'POST' ? $req['post'] + ['csrf_token' => 'test-token'] : [];
    ob_start();
    register_shutdown_function(static function () {
        $body = '';
        while (ob_get_level() > 0) { $body = ob_get_clean() . $body; }
        echo json_encode(['status' => http_response_code() ?: 200, 'body' => base64_encode($body)]);
    });
    require $root . '/public/index.php';
    exit;
}

$server = new PDO('mysql:host=localhost;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec('DROP DATABASE IF EXISTS ' . DB_NAME);
$server->exec('CREATE DATABASE ' . DB_NAME . ' CHARACTER SET utf8mb4');
$server->exec('USE ' . DB_NAME);
$run = static function (string $file) use ($server, $root): void {
    $st = $server->query(file_get_contents("$root/database/$file"));
    while ($st->nextRowset()) {}
};
$run('schema.sql');

$pass = 0; $fail = 0;
function ok(bool $c, string $label, string $detail = ''): void
{
    global $pass, $fail;
    $c ? $pass++ : $fail++;
    echo ($c ? '  PASS  ' : '  FAIL  ') . $label . (!$c && $detail !== '' ? "  [$detail]" : '') . "\n";
}
$add = static function (string $table, array $row) use ($server): int {
    $server->prepare("INSERT INTO $table (" . implode(',', array_keys($row)) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
    return (int) $server->lastInsertId();
};
$value = static function (string $sql) use ($server) { return $server->query($sql)->fetchColumn(); };
$row = static function (string $sql) use ($server) { return $server->query($sql)->fetch(PDO::FETCH_ASSOC) ?: null; };

$role = static fn (string $n) => (int) $value("SELECT id FROM roles WHERE name='$n'");
$mkUser = static fn (string $name, string $r, string $key) => $add('users', ['role_id' => $role($r), 'name' => $name, 'email' => "$key@example.test", 'password_hash' => 'x']);
$admin = $mkUser('Admin Ad', 'Admin', 'ad');
$manager = $mkUser('Manager Em', 'Manager', 'em');
$annie = $mkUser('Agent Annie', 'Agent', 'annie');
$bob = $mkUser('Agent Bob', 'Agent', 'bob');

$today = (string) $value('SELECT CURDATE()');          // the app judges dates by the database clock
$day = static fn (int $ago) => date('Y-m-d', strtotime("$today -$ago days"));
$mkQ = static fn (string $no, int $postedDaysAgo) => $add('job_quotations', ['company' => 'CST', 'quotation_no' => $no, 'client_name' => "Client $no", 'quotation_value' => 10000, 'created_date' => $day($postedDaysAgo), 'first_seen_at' => date('Y-m-d H:i:s'), 'synced_at' => date('Y-m-d H:i:s')]);
$mkDeal = static fn (int $agent, string $no, float $v, string $status) => $add('deals', ['agent_id' => $agent, 'client_name' => "Client $no", 'product_service' => $no, 'deal_value' => $v, 'closing_date' => date('Y-m-d'), 'status' => $status]);

$q1 = $mkQ('Q-FAST', 100);  $d1 = $mkDeal($annie, 'Q-FAST', 10000, 'Approved');
$q2 = $mkQ('Q-SLOW', 100);  $d2 = $mkDeal($bob, 'Q-SLOW', 10000, 'Approved');
$q3 = $mkQ('Q-LATER', 30);  $d3 = $mkDeal($annie, 'Q-LATER', 5000, 'Pending');
$q4 = $mkQ('Q-SIXTY', 90);  $d4 = $mkDeal($annie, 'Q-SIXTY', 1000, 'Approved');
$q5 = $mkQ('Q-61', 90);     $d5 = $mkDeal($annie, 'Q-61', 1000, 'Approved');

$as = static function (int $id) use ($value): array {
    $r = (string) $value("SELECT r.name FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=$id");
    return ['user_id' => $id, 'user_role' => $r, 'user' => ['id' => $id, 'name' => 'Session copy', 'role_name' => $r]];
};
$request = static function (int $user, string $path, ?array $post = null) use ($as): array {
    $req = base64_encode(json_encode(['session' => $as($user), 'method' => $post === null ? 'GET' : 'POST', 'path' => $path, 'post' => $post ?? []]));
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --request ' . $req);
    $res = json_decode($out, true);
    return $res ? [$res['status'], base64_decode($res['body'])] : [0, $out];
};
$entry = static fn (int $deal) => $row("SELECT ai.* FROM agent_incentives ai JOIN incentive_rules ir ON ir.id=ai.rule_id WHERE ir.rule_type='payment' AND ai.deal_id=$deal");
$entries = static fn () => (int) $value("SELECT COUNT(*) FROM agent_incentives ai JOIN incentive_rules ir ON ir.id=ai.rule_id WHERE ir.rule_type='payment'");
$pay = static fn (int $user, int $q, string $date) => $request($user, "quotations/paymentDate/$q", ['payment_date' => $date]);

echo "== Migration ==\n";
$run('migrations/006_payment_date_incentive.sql');
$run('migrations/006_payment_date_incentive.sql');
ok((int) $value("SELECT COUNT(*) FROM incentive_rules WHERE rule_type='payment'") === 2, '006 is safe to run twice on top of the schema');

echo "\n== Who may enter a payment date ==\n";
[$c] = $pay($annie, $q1, $day(70));
ok($c === 403 && $value("SELECT payment_date FROM job_quotations WHERE id=$q1") === null, 'an Agent cannot', (string) $c);
$pay($manager, $q1, $day(-1));
ok($value("SELECT payment_date FROM job_quotations WHERE id=$q1") === null, 'not in the future');
$pay($manager, $q1, $day(101));
ok($value("SELECT payment_date FROM job_quotations WHERE id=$q1") === null, 'not before the posting date');
$pay($manager, $q1, 'yesterday');
ok($value("SELECT payment_date FROM job_quotations WHERE id=$q1") === null, 'not a non-date');

echo "\n== Rates by days ==\n";
$pay($manager, $q1, $day(70));                 // 30 days
$e = $entry($d1);
ok($e && (float) $e['rate_value'] === 2.0 && (float) $e['earned_amount'] === 200.0 && (int) $e['days_to_payment'] === 30 && $e['status'] === 'pending', '30 days: 2%, waiting for approval', json_encode($e));
ok($e && $e['payout_period'] === substr($day(70), 0, 7) && (int) $e['agent_id'] === $annie, 'due in the month the client paid, to the deal agent');
$pay($manager, $q2, $day(0));                  // 100 days
$e = $entry($d2);
ok($e && (float) $e['rate_value'] === 0.45 && (float) $e['earned_amount'] === 45.0, '100 days: 0.45%', json_encode($e));
$pay($manager, $q4, $day(30));                 // exactly 60
$pay($manager, $q5, $day(29));                 // 61
ok((float) $entry($d4)['rate_value'] === 2.0, 'day 60 is still 2%');
ok((float) $entry($d5)['rate_value'] === 0.45, 'day 61 is 0.45%');
$pay($manager, $q3, $day(10));
ok($entry($d3) === null, 'nothing while the deal is Pending');
$request($manager, "deals/approve/$d3", []);
ok((float) ($entry($d3)['earned_amount'] ?? 0) === 100.0, 'created when the deal is approved');

echo "\n== Payout only after approval ==\n";
$period = $entry($d1)['payout_period'];
$request($manager, 'payouts/store', ['payout_period' => $period]);
ok($entry($d1)['status'] === 'pending' && $entry($d1)['payout_batch_id'] === null, 'a batch leaves unapproved payment entries out');
[$c] = $request($annie, "incentives/approveIncentive/{$entry($d1)['id']}", ['rate' => '50']);
ok($c === 403 && $entry($d1)['status'] === 'pending', 'an Agent cannot approve', (string) $c);
$request($manager, "incentives/approveIncentive/{$entry($d1)['id']}", ['rate' => '0']);
ok($entry($d1)['status'] === 'pending', '0% is refused');
$request($manager, "incentives/approveIncentive/{$entry($d1)['id']}", ['rate' => '3.5']);
$e = $entry($d1);
ok($e['status'] === 'approved' && (float) $e['earned_amount'] === 350.0 && (int) $e['override_by'] === $manager && str_contains($e['calculation_notes'], '3.5%'), 'a Manager approves with another % for this deal', json_encode($e));
$request($manager, "incentives/approveIncentive/{$entry($d2)['id']}", ['rate' => '0.45']);
ok($entry($d2)['status'] === 'approved' && (float) $entry($d2)['earned_amount'] === 45.0, 'and the late one at the default');
$pay($manager, $q1, $day(70));
ok($entry($d1)['status'] === 'approved' && (float) $entry($d1)['earned_amount'] === 350.0, 'saving the same date keeps the approval and the %');
$request($manager, "deals/update/$d1", ['agent_id' => $annie, 'client_name' => 'Client Q-FAST', 'product_service' => 'Q-FAST', 'deal_value' => '20000']);
ok($entry($d1)['status'] === 'pending' && (float) $entry($d1)['earned_amount'] === 400.0, 'a changed deal value needs a new approval', json_encode($entry($d1)));

echo "\n== Rules page ==\n";
$rates = static fn (int $user, array $post) => $request($user, 'incentives/paymentRates', $post);
[$c] = $rates($annie, ['rate_early' => '9', 'rate_late' => '9']);
ok($c === 403 && (float) $value("SELECT rate_value FROM incentive_rules WHERE rule_type='payment' AND min_threshold=0") === 2.0, 'an Agent cannot change the rates', (string) $c);
$rates($manager, ['rate_early' => '2.5', 'rate_late' => '0.5', 'days' => '10']);
ok((float) $value("SELECT rate_value FROM incentive_rules WHERE rule_type='payment' AND min_threshold=0") === 2.5, 'a Manager changes the default %');
ok((int) $value("SELECT max_threshold FROM incentive_rules WHERE rule_type='payment' AND min_threshold=0") === 60, 'but not the number of days');
ok((float) $entry($d4)['earned_amount'] === 25.0, 'entries still waiting follow the new default');
ok((float) $entry($d2)['earned_amount'] === 45.0, 'approved ones do not move');
$rates($manager, ['rate_early' => '2', 'rate_late' => '0.45']);
$rates($admin, ['rate_early' => '2', 'rate_late' => '0.45', 'days' => '45', 'is_active' => '1']);
ok((int) $value("SELECT min_threshold FROM incentive_rules WHERE rule_type='payment' AND min_threshold>0") === 46, 'Admin can move the day limit');
$rates($admin, ['rate_early' => '2', 'rate_late' => '0.45', 'days' => '60', 'is_active' => '1']);
foreach (["incentives/editRule/" . $value("SELECT MIN(id) FROM incentive_rules WHERE rule_type='payment'")] as $path) {
    [, $body] = $request($admin, $path);
    ok(!str_contains($body, 'name="rate_value"'), 'the ordinary rule form does not open a payment rule');
}

echo "\n== Ordinary rules still run ==\n";
$before = $entries();
$request($manager, 'incentives/process', ['period' => date('Y-m')]);
ok($entries() === $before, 'Run Calculation does not add payment entries');
ok((int) $value("SELECT COUNT(*) FROM agent_incentives ai JOIN incentive_rules ir ON ir.id=ai.rule_id WHERE ir.rule_type='percentage' AND ai.deal_id=$d2") >= 1, 'ordinary rules are calculated as before');

echo "\n== Batched and paid ==\n";
$period = $entry($d2)['payout_period'];
$request($manager, 'payouts/store', ['payout_period' => $period]);
$batch = (int) $entry($d2)['payout_batch_id'];
ok($batch > 0, 'an approved entry goes into the batch');
$pay($manager, $q2, $day(50));
ok($value("SELECT payment_date FROM job_quotations WHERE id=$q2") === $day(0) && (float) $entry($d2)['earned_amount'] === 45.0, 'the date is locked once batched');
$request($admin, "payouts/cancel/$batch", []);
ok($entry($d2)['status'] === 'approved' && $entry($d2)['payout_batch_id'] === null, 'a cancelled batch leaves it approved');

// a deal paid through its payment entry alone is still open to the ordinary rules
$q6 = $mkQ('Q-FIRSTPAID', 20); $d6 = $mkDeal($bob, 'Q-FIRSTPAID', 2000, 'Approved');
$pay($manager, $q6, $day(0));
$request($manager, "incentives/approveIncentive/{$entry($d6)['id']}", []);
$request($manager, 'payouts/store', ['payout_period' => date('Y-m')]);
$batch = (int) $entry($d6)['payout_batch_id'];
$server->exec("DELETE ai FROM agent_incentives ai JOIN incentive_rules ir ON ir.id=ai.rule_id WHERE ai.deal_id=$d6 AND ir.rule_type<>'payment'");
$request($admin, "payouts/complete/$batch", []);
ok($value("SELECT status FROM deals WHERE id=$d6") === 'Paid' && $entry($d6)['status'] === 'paid', 'paid out');
$request($manager, 'incentives/process', ['period' => date('Y-m')]);
ok((int) $value("SELECT COUNT(*) FROM agent_incentives ai JOIN incentive_rules ir ON ir.id=ai.rule_id WHERE ir.rule_type<>'payment' AND ai.deal_id=$d6") >= 1, 'ordinary rules still reach that deal');

echo "\n== Removing the date, rejecting, deleting ==\n";
$pay($manager, $q4, '');
ok($entry($d4) === null, 'removing the date removes the entry');
$pay($manager, $q4, $day(30));
$request($manager, "incentives/rejectIncentive/{$entry($d4)['id']}", []);
$pay($manager, $q4, $day(30));
ok($entry($d4)['status'] === 'rejected', 'a rejection stays when the same date is saved again');
$request($admin, "deals/delete/$d5", []);
ok((int) $value("SELECT COUNT(*) FROM agent_incentives WHERE rule_id IN (SELECT id FROM incentive_rules WHERE rule_type='payment') AND deal_id IS NULL") === 0, 'deleting a deal drops its unpaid entry');

echo "\n== Pages ==\n";
foreach ([[$manager, 'quotations'], [$manager, 'quotations?show=approve'], [$manager, 'incentives/ledger'], [$manager, 'incentives/rules'], [$admin, 'incentives/rules'], [$annie, 'quotations'], [$annie, 'incentives/ledger'], [$annie, 'help']] as [$u, $path]) {
    [$c, $body] = $request($u, $path);
    ok($c === 200 && !preg_match('/(Fatal error|Warning:|Uncaught|Deprecated:)/', $body), "/$path as user $u", (string) $c);
}
[, $body] = $request($annie, 'quotations');
ok(!str_contains($body, 'quotations/paymentDate') && !str_contains($body, 'approveIncentive') && !str_contains($body, 'RM 45.00') && str_contains($body, 'Payment incentive:'), 'an Agent sees their own payment incentive and no controls');
[, $body] = $request($manager, 'quotations?show=approve');
ok(str_contains($body, 'Q-FAST') && !str_contains($body, 'Q-SLOW'), 'the "to approve" filter lists only those waiting');

echo "\n== Before the migration is imported ==\n";
$server->exec('ALTER TABLE job_quotations DROP COLUMN payment_date, DROP COLUMN payment_set_by, DROP COLUMN payment_set_at');
[$c, $body] = $request($manager, 'quotations');
ok($c === 200 && !str_contains($body, 'Payment Date') && !preg_match('/(Fatal error|Warning:|Uncaught)/', $body), 'Quotations still opens', (string) $c);
$request($manager, "deals/approve/$d3", []);
[$c] = $request($manager, 'incentives/rules');
ok($c === 200, 'so does Rules');

$server->exec('DROP DATABASE ' . DB_NAME);
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
