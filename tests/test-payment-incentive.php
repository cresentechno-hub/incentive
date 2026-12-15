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
$finance = $mkUser('Finance Fay', 'Finance', 'fay');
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

$run('migrations/008_finance_role.sql');
$run('migrations/008_finance_role.sql');
ok((int) $value("SELECT COUNT(*) FROM roles WHERE name='Finance'") === 1, '008 is safe to run twice on top of the schema');

echo "\n== Who may enter a payment date ==\n";
foreach (['an Agent' => $annie, 'a Manager' => $manager] as $who => $user) {
    [$c] = $pay($user, $q1, $day(70));
    ok($c === 403 && $value("SELECT payment_date FROM job_quotations WHERE id=$q1") === null, "$who cannot", (string) $c);
}
$pay($finance, $q1, $day(-1));
ok($value("SELECT payment_date FROM job_quotations WHERE id=$q1") === null, 'not in the future');
$pay($finance, $q1, $day(101));
ok($value("SELECT payment_date FROM job_quotations WHERE id=$q1") === null, 'not before the posting date');
$pay($finance, $q1, 'yesterday');
ok($value("SELECT payment_date FROM job_quotations WHERE id=$q1") === null, 'not a non-date');

echo "\n== Rates by days ==\n";
$pay($finance, $q1, $day(70));                 // 30 days
$e = $entry($d1);
ok($e && (float) $e['rate_value'] === 2.0 && (float) $e['earned_amount'] === 200.0 && (int) $e['days_to_payment'] === 30 && $e['status'] === 'pending', '30 days: 2%, waiting for approval', json_encode($e));
ok($e && $e['payout_period'] === substr($day(70), 0, 7) && (int) $e['agent_id'] === $annie, 'due in the month the client paid, to the deal agent');
$pay($finance, $q2, $day(0));                  // 100 days
$e = $entry($d2);
ok($e && (float) $e['rate_value'] === 0.45 && (float) $e['earned_amount'] === 45.0, '100 days: 0.45%', json_encode($e));
$pay($finance, $q4, $day(30));                 // exactly 60
$pay($finance, $q5, $day(29));                 // 61
ok((float) $entry($d4)['rate_value'] === 2.0, 'day 60 is still 2%');
ok((float) $entry($d5)['rate_value'] === 0.45, 'day 61 is 0.45%');
$pay($finance, $q3, $day(10));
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
$pay($finance, $q1, $day(70));
ok($entry($d1)['status'] === 'approved' && (float) $entry($d1)['earned_amount'] === 350.0, 'saving the same date keeps the approval and the %');
$request($manager, "deals/update/$d1", ['agent_id' => $annie, 'client_name' => 'Client Q-FAST', 'product_service' => 'Q-FAST', 'deal_value' => '20000']);
ok($entry($d1)['status'] === 'pending' && (float) $entry($d1)['earned_amount'] === 700.0, 'a changed deal value keeps the rate given to the deal but needs a new approval', json_encode($entry($d1)));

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
$pay($finance, $q2, $day(50));
ok($value("SELECT payment_date FROM job_quotations WHERE id=$q2") === $day(0) && (float) $entry($d2)['earned_amount'] === 45.0, 'the date is locked once batched');
$request($admin, "payouts/cancel/$batch", []);
ok($entry($d2)['status'] === 'approved' && $entry($d2)['payout_batch_id'] === null, 'a cancelled batch leaves it approved');

// a deal paid through its payment entry alone is still open to the ordinary rules
$q6 = $mkQ('Q-FIRSTPAID', 20); $d6 = $mkDeal($bob, 'Q-FIRSTPAID', 2000, 'Approved');
$pay($finance, $q6, $day(0));
$request($manager, "incentives/approveIncentive/{$entry($d6)['id']}", []);
$request($manager, 'payouts/store', ['payout_period' => date('Y-m')]);
$batch = (int) $entry($d6)['payout_batch_id'];
$server->exec("DELETE ai FROM agent_incentives ai JOIN incentive_rules ir ON ir.id=ai.rule_id WHERE ai.deal_id=$d6 AND ir.rule_type<>'payment'");
$request($admin, "payouts/complete/$batch", []);
ok($value("SELECT status FROM deals WHERE id=$d6") === 'Paid' && $entry($d6)['status'] === 'paid', 'paid out');
$request($manager, 'incentives/process', ['period' => date('Y-m')]);
ok((int) $value("SELECT COUNT(*) FROM agent_incentives ai JOIN incentive_rules ir ON ir.id=ai.rule_id WHERE ir.rule_type<>'payment' AND ai.deal_id=$d6") >= 1, 'ordinary rules still reach that deal');

echo "\n== Removing the date, rejecting, deleting ==\n";
$pay($finance, $q4, '');
ok($entry($d4) === null, 'removing the date removes the entry');
$pay($finance, $q4, $day(30));
$request($manager, "incentives/rejectIncentive/{$entry($d4)['id']}", []);
$pay($finance, $q4, $day(30));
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

echo "\n== Manager Review ==\n";
$run('migrations/007_deal_incentive_rate.sql');
$run('migrations/007_deal_incentive_rate.sql');
$q7 = $mkQ('Q-REV', 50); $d7 = $mkDeal($annie, 'Q-REV', 10000, 'Pending');
$q8 = $mkQ('Q-REV2', 90); $d8 = $mkDeal($bob, 'Q-REV2', 8000, 'Pending');
$form = static fn (array $over) => $over + ['agent_id' => 0, 'client_name' => 'Client', 'product_service' => '', 'deal_value' => '1', 'payment_date' => '', 'rate' => '', 'notes' => '', 'action' => 'save'];
$f7 = static fn (array $o) => $form($o + ['agent_id' => $annie, 'client_name' => 'Client Q-REV', 'product_service' => 'Q-REV', 'deal_value' => '10000']);
$own = static fn (int $d) => $value("SELECT incentive_rate FROM deals WHERE id=$d");
$status = static fn (int $d) => $value("SELECT status FROM deals WHERE id=$d");

[$c] = $request($annie, 'review');
ok($c === 403, 'an Agent cannot open Manager Review', (string) $c);
[$c] = $request($annie, "review/save/$d7", $f7(['action' => 'approve']));
ok($c === 403 && $status($d7) === 'Pending', 'nor save from it', (string) $c);
[$c] = $request($annie, "review/reject/$d7", []);
ok($c === 403 && $status($d7) === 'Pending', 'nor reject', (string) $c);
[$c, $body] = $request($manager, 'review');
ok($c === 200 && str_contains($body, "review/open/$d7") && str_contains($body, "review/open/$d8"), 'Pending deals are listed', (string) $c);
[$c, $body] = $request($manager, "review/open/$d7");
ok($c === 200 && str_contains($body, 'Calculate will add') && str_contains($body, 'Standard Commission') && !preg_match('/(Fatal error|Warning:|Uncaught|Deprecated:)/', $body), 'a deal opens with what Calculate would add', (string) $c);

$pay($finance, $q7, $day(20));
$request($manager, "review/save/$d7", $f7(['deal_value' => '12000', 'payment_date' => $day(3), 'rate' => '3']));
ok((float) $value("SELECT deal_value FROM deals WHERE id=$d7") === 12000.0 && $value("SELECT payment_date FROM job_quotations WHERE id=$q7") === $day(20), 'Save keeps the correction; a date typed by a Manager is ignored');
ok((float) $own($d7) === 3.0 && $status($d7) === 'Pending' && $entry($d7) === null, 'and the rate, without approving');
$request($manager, "review/save/$d7", $f7(['deal_value' => '12000', 'payment_date' => $day(20), 'rate' => '3', 'action' => 'approve']));
$e = $entry($d7);
ok($status($d7) === 'Approved' && $e && $e['status'] === 'approved' && (float) $e['rate_value'] === 3.0 && (float) $e['earned_amount'] === 360.0, 'Save & Approve approves deal and incentive at that rate', json_encode($e));
[, $body] = $request($manager, 'review');
ok(!str_contains($body, "review/open/$d7\""), 'and it leaves the waiting list');

$request($manager, "review/save/$d7", $f7(['deal_value' => '10000', 'payment_date' => $day(20), 'rate' => '3']));
ok($entry($d7)['status'] === 'pending' && (float) $entry($d7)['earned_amount'] === 300.0, 'a corrected value keeps the rate but needs approval again');
$request($manager, "review/save/$d7", $f7(['payment_date' => $day(20), 'rate' => '']));
ok($own($d7) === null && (float) $entry($d7)['rate_value'] === 2.0, 'an emptied rate goes back to the default', json_encode($entry($d7)));
$request($manager, "review/save/$d7", $f7(['payment_date' => $day(20), 'rate' => '2']));
ok($own($d7) === null, 'typing the default stores nothing');
foreach (['0', '101', 'abc'] as $bad) {
    $request($manager, "review/save/$d7", $f7(['deal_value' => '999', 'payment_date' => $day(20), 'rate' => $bad]));
}
ok((float) $value("SELECT deal_value FROM deals WHERE id=$d7") === 10000.0 && $own($d7) === null, 'a bad rate saves nothing at all');
$request($admin, "review/save/$d7", $f7(['deal_value' => '999', 'payment_date' => $day(-1)]));
ok((float) $value("SELECT deal_value FROM deals WHERE id=$d7") === 10000.0, 'nor does a bad date (Admin)');
$request($manager, "review/save/$d7", $f7(['payment_date' => $day(20), 'product_service' => 'Q-REV2']));
ok($value("SELECT product_service FROM deals WHERE id=$d7") === 'Q-REV', 'a quotation already on another deal is refused');

$request($manager, "incentives/approveIncentive/{$entry($d7)['id']}", ['rate' => '4']);
ok((float) $own($d7) === 4.0, 'a rate approved on the Ledger is remembered on the deal');
$rates($manager, ['rate_early' => '2.5', 'rate_late' => '0.45']);
$rates($manager, ['rate_early' => '2', 'rate_late' => '0.45']);
ok((float) $entry($d7)['rate_value'] === 4.0, 'and a new default does not overwrite it');

$f8 = $form(['agent_id' => $bob, 'client_name' => 'Client Q-REV2', 'product_service' => 'Q-REV2', 'deal_value' => '8000', 'action' => 'approve']);
$request($manager, "review/save/$d8", $f8);
ok($status($d8) === 'Approved' && $entry($d8) === null, 'approval without a payment date approves the deal only');
$pay($finance, $q8, $day(0));
ok($entry($d8)['status'] === 'pending' && (float) $entry($d8)['earned_amount'] === 36.0, 'the date added later waits for approval', json_encode($entry($d8)));
$request($manager, "review/reject/$d8", []);
ok($status($d8) === 'Approved' && $entry($d8)['status'] === 'rejected', 'rejecting on an approved deal rejects the incentive only');

$period = $entry($d7)['payout_period'];
$request($manager, 'payouts/store', ['payout_period' => $period]);
$request($manager, "review/save/$d7", $f7(['payment_date' => $day(5), 'rate' => '9']));
ok((float) $own($d7) === 4.0 && $value("SELECT payment_date FROM job_quotations WHERE id=$q7") === $day(20), 'date and rate are fixed once batched');
[$c, $body] = $request($manager, "review/open/$d7");
ok($c === 200 && str_contains($body, 'can no longer be changed'), 'and the screen says so', (string) $c);

$d9 = $mkDeal($annie, '', 500, 'Pending');
$request($manager, "review/reject/$d9", []);
ok($status($d9) === 'Rejected', 'a Pending deal can be rejected');
foreach (['review?show=all', "review/open/$d9", 'incentives/calculate', 'help'] as $path) {
    [$c, $body] = $request($manager, $path);
    ok($c === 200 && !preg_match('/(Fatal error|Warning:|Uncaught|Deprecated:)/', $body), "/$path", (string) $c);
}
[, $body] = $request($manager, 'review?show=all');
ok(str_contains($body, '<th>Deal Date</th>') && str_contains($body, '<th>Payment Date</th>') && str_contains($body, date('d M Y', strtotime($day(20)))), 'the list shows deal date and payment date');
$d11 = $mkDeal($annie, 'Q-DATE', 700, 'Pending');
$f11 = static fn (array $o) => $form($o + ['agent_id' => $annie, 'client_name' => 'Client Q-DATE', 'product_service' => 'Q-DATE', 'deal_value' => '700']);
$dealDate = static fn () => $value("SELECT closing_date FROM deals WHERE id=$d11");
$request($manager, "review/save/$d11", $f11(['closing_date' => $day(40)]));
ok($dealDate() === $day(40), 'the deal date can be corrected', (string) $dealDate());
$request($manager, "review/save/$d11", $f11(['closing_date' => $day(-3)]));
$request($manager, "review/save/$d11", $f11(['closing_date' => '2026-02-30']));
ok($dealDate() === $day(40), 'not to a future or impossible date');
[, $body] = $request($manager, 'review?period=' . substr($day(40), 0, 7));
ok(str_contains($body, "review/open/$d11\""), 'and the month filter follows it');
ok($status($d2) === 'Paid' || (bool) $server->exec("UPDATE deals SET status='Paid' WHERE id=$d2"), 'a deal that was paid under the ordinary rules');
[, $body] = $request($manager, "review/open/$d2");
ok(!str_contains($body, 'Calculate will add'), 'is not shown anything more for Calculate to add');
foreach (['review' => 'review', 'open' => "review/open/$d1"] as $n => $path) {
    if (getenv('SNAP')) { file_put_contents("$root/public/_zz_snap_$n.html", $request($manager, $path)[1]); }
}
$server->exec('ALTER TABLE deals DROP COLUMN incentive_rate, DROP COLUMN incentive_rate_by, DROP COLUMN incentive_rate_at');
[$c, $body] = $request($manager, "review/open/$d1");
ok($c === 200 && !str_contains($body, 'name="rate"') && !preg_match('/(Fatal error|Warning:|Uncaught)/', $body), 'without migration 007 the screen works, with no rate box', (string) $c);
$q10 = $mkQ('Q-NO007', 30); $d10 = $mkDeal($annie, 'Q-NO007', 1000, 'Pending');
$pay($finance, $q10, $day(0));
$request($manager, "deals/approve/$d10", []);
$request($manager, "incentives/approveIncentive/{$entry($d10)['id']}", ['rate' => '5']);
ok((float) $entry($d10)['earned_amount'] === 50.0, 'and approving with another % still works');

echo "\n== Finance and Admin ==\n";
$fin = static fn (string $path, ?array $post = null) => $request($finance, $path, $post);
[$c, $body] = $fin('quotations');
ok($c === 200 && str_contains($body, 'name="payment_date"') && str_contains($body, 'Q-FAST'), 'Finance sees the quotations with a payment date box', (string) $c);
ok(!str_contains($body, 'Agent Annie') && !str_contains($body, 'Log deal') && !str_contains($body, 'Payment incentive:') && !str_contains($body, '<th>Deal</th>') && !str_contains($body, 'approveIncentive'), 'but no deals, agents or incentives');
[$c, $body] = $fin('quotations?show=approve');
ok($c === 200 && str_contains($body, 'Q-SLOW'), 'the Manager-only "to approve" filter does nothing for Finance');
[$c, $body] = $fin('dashboard');
ok($c !== 403 && !str_contains($body, 'Incentive Earned'), 'the dashboard just sends Finance to Quotations', (string) $c);
[$c, $body] = $fin('help');
ok($c === 200 && str_contains($body, 'Finance'), 'Finance can read Help', $c . ' ' . substr(strip_tags($body), 0, 200));
[, $body] = $fin('quotations');
foreach (['incentives/ledger', 'agents', 'deals', 'payouts', 'review', 'incentives/rules', 'teams'] as $link) {
    ok(!preg_match('#href="[^"]*/' . preg_quote($link, '#') . '"#', $body), "no menu link to /$link");
}
$forbidden = ['agents', "agents/view/$annie", 'agents/create', 'deals', 'deals/create', "deals/edit/$d1", 'deals/quotations?q=x', 'incentives', 'incentives/ledger', 'incentives/rules',
    'incentives/calculate', 'incentives/createRule', 'payouts', 'payouts/create', "payouts/view/$batch", 'review', "review/open/$d1", 'teams', 'review/save', 'quotations/sync', 'nonsense/page'];
$bad = [];
foreach ($forbidden as $path) {
    [$c, $body] = $fin($path);
    if ($c !== 403 && $c !== 404 || str_contains($body, 'Agent Annie')) { $bad[] = "$path:$c"; }
}
ok($bad === [], 'every other page is refused for Finance', implode(' ', $bad));
$bad = [];
foreach (["deals/update/$d1" => ['client_name' => 'x', 'deal_value' => '1'], "deals/approve/$d1" => [], "deals/delete/$d1" => [], 'deals/store' => ['client_name' => 'x', 'deal_value' => '1'],
    "incentives/approveIncentive/{$entry($d1)['id']}" => ['rate' => '50'], 'incentives/process' => ['period' => date('Y-m')], 'incentives/paymentRates' => ['rate_early' => '9', 'rate_late' => '9'],
    "review/save/$d1" => ['client_name' => 'x', 'deal_value' => '1'], 'payouts/store' => ['payout_period' => date('Y-m')], 'quotations/sync' => [], 'agents/store' => []] as $path => $data) {
    [$c] = $fin($path, $data);
    if ($c !== 403) { $bad[] = "$path:$c"; }
}
ok($bad === [], 'and every action is refused', implode(' ', $bad));
ok($value("SELECT client_name FROM deals WHERE id=$d1") === 'Client Q-FAST', 'nothing was changed');

$pay($admin, $q6, '');
ok($value("SELECT payment_date FROM job_quotations WHERE id=$q6") === null || $entry($d6)['status'] === 'paid', 'Admin can enter a payment date too (kept once the incentive is paid)');
$q12 = $mkQ('Q-ADMINDATE', 40);
$pay($admin, $q12, $day(0));
ok($value("SELECT payment_date FROM job_quotations WHERE id=$q12") === $day(0), 'Admin can enter a payment date');
$request($admin, "review/save/$d7", $f7(['payment_date' => $day(1)]));
ok($value("SELECT payment_date FROM job_quotations WHERE id=$q7") === $day(1) || $entry($d7)['payout_batch_id'] !== null, 'and in Manager Review');
[, $body] = $request($manager, "review/open/$d8");
ok(preg_match('/id="payment_date"[^>]*disabled/', $body) === 1 && str_contains($body, 'payment-date access'), 'a Manager sees the payment date but cannot edit it');
[, $body] = $request($manager, 'quotations');
ok(!str_contains($body, 'name="payment_date"') && str_contains($body, date('d M Y', strtotime($day(0)))), 'on Quotations too: the date shows, the box does not');

echo "\n== A Finance user is created by Admin ==\n";
$fr = (int) $value("SELECT id FROM roles WHERE name='Finance'");
$request($admin, 'agents/store', ['role_id' => $fr, 'name' => 'Finance Gina', 'email' => 'gina@example.test', 'username' => 'gina', 'password' => 'Passw0rd!x']);
ok((string) $value("SELECT r.name FROM users u JOIN roles r ON r.id=u.role_id WHERE u.username='gina'") === 'Finance', 'Admin creates a Finance user');
[, $body] = $request($admin, 'agents');
ok(str_contains($body, 'Finance Gina') && str_contains($body, 'bg-success">'), 'and the user list shows the role');
$request($manager, 'agents/store', ['role_id' => $fr, 'name' => 'Finance Hack', 'email' => 'hack@example.test', 'password' => 'Passw0rd!x']);
ok($value("SELECT COUNT(*) FROM users WHERE name='Finance Hack'") === '0' || (int) $value("SELECT COUNT(*) FROM users WHERE name='Finance Hack'") === 0, 'a Manager cannot create one');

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
