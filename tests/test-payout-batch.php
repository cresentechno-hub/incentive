<?php
/**
 * Payout batches: what goes into a batch and what its CSV / page contain.
 *   php tests/test-payout-batch.php
 * Uses a throw-away database (incentive_payout_test); the incentive_system database is never touched.
 * Actions that end the request (create, export, cancel) run in their own PHP process.
 */
if (PHP_SAPI !== 'cli') { exit; }
define('MAIL_DRIVER', 'log');                                   // tests never send e-mail
define('STORAGE_PATH', sys_get_temp_dir() . '/incentive-tests');
@mkdir(STORAGE_PATH, 0700, true);

const DB_NAME = 'incentive_payout_test';
define('APP_DEBUG', false);
$root = dirname(__DIR__);

if (($argv[1] ?? '') === '--request') {
    $req = json_decode(base64_decode($argv[2]), true);
    ini_set('session.use_cookies', '0');
    ini_set('display_errors', '0');
    session_start();
    $_SESSION = ['user_id' => $req['user'], 'csrf_token' => 'test-token'];
    $_SERVER['REQUEST_METHOD'] = $req['method'];
    $_SERVER['REQUEST_URI'] = '/' . $req['path'];
    $_POST = $req['method'] === 'POST' ? $req['post'] + ['csrf_token' => 'test-token'] : [];
    require $root . '/public/index.php';
    exit;
}

$server = new PDO('mysql:host=localhost;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec('DROP DATABASE IF EXISTS ' . DB_NAME);
$server->exec('CREATE DATABASE ' . DB_NAME . ' CHARACTER SET utf8mb4');
$server->exec('USE ' . DB_NAME);
$st = $server->query(file_get_contents($root . '/database/schema.sql'));
while ($st->nextRowset()) {}
unset($st);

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
$value = static fn (string $sql) => $server->query($sql)->fetchColumn();

$admin = (int) $value("SELECT id FROM users WHERE username='demoadmin'");
$agent = $add('users', ['role_id' => (int) $value("SELECT id FROM roles WHERE name='Agent'"), 'name' => 'Agent Annie', 'email' => 'a@example.test', 'password_hash' => 'x']);
$rule = (int) $value('SELECT id FROM incentive_rules LIMIT 1');
$fee = static fn (float $amount, string $status, string $period = '2026-12') => $add('agent_incentives', ['agent_id' => $agent, 'rule_id' => $rule, 'earned_amount' => $amount, 'status' => $status, 'payout_period' => $period]);

$request = static function (string $path, ?array $post = null) use ($admin): string {
    $req = base64_encode(json_encode(['user' => $admin, 'method' => $post === null ? 'GET' : 'POST', 'path' => $path, 'post' => $post ?? []]));
    return (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --request ' . $req);
};
$newBatch = static function () use ($request, $value): int {
    $request('payouts/store', ['payout_period' => '2026-12']);
    return (int) $value('SELECT MAX(id) FROM payout_batches');
};
$inBatch = static fn (int $batch, int $id) => (int) $value("SELECT payout_batch_id FROM agent_incentives WHERE id=$id") === $batch;
$amounts = static fn (string $text) => array_values(array_filter(['101.00', '202.00', '303.00', '404.00', '505.00'], static fn ($a) => str_contains($text, $a)));

echo "== First batch ==\n";
$pending = $fee(101, 'pending');
$byHand = $fee(202, 'approved');          // approved one by one on the Ledger
$rejected = $fee(303, 'rejected');
$otherMonth = $fee(505, 'pending', '2026-11');
ok(str_contains($request('payouts/create'), 'December 2026'), 'the month is offered on New Batch');
$b1 = $newBatch();
ok($inBatch($b1, $pending) && $inBatch($b1, $byHand), 'pending AND hand-approved entries go into the batch');
ok(!$inBatch($b1, $rejected) && !$inBatch($b1, $otherMonth), 'rejected and other months do not');
ok((float) $value("SELECT total_amount FROM payout_batches WHERE id=$b1") === 303.0, 'batch total = 101 + 202');
$csv = $request("payouts/export/$b1");
ok($amounts($csv) === ['101.00', '202.00'], 'CSV holds exactly the batch entries', implode(',', $amounts($csv)));

echo "\n== Second batch, same month ==\n";
$request("payouts/complete/$b1", []);
ok($value("SELECT status FROM agent_incentives WHERE id=$byHand") === 'paid', 'completing pays the hand-approved entry too');
$late = $fee(404, 'pending');
$b2 = $newBatch();
$csv = $request("payouts/export/$b2");
ok($amounts($csv) === ['404.00'], 'its CSV does not repeat what batch 1 already paid', implode(',', $amounts($csv)));
$page = $request("payouts/view/$b2");
ok(str_contains($page, '404.00') && !str_contains($page, '101.00') && !str_contains($page, '202.00') && str_contains($page, 'To Pay'), 'its page shows only its own entries');
$csv = $request("payouts/export/$b1");
ok($amounts($csv) === ['101.00', '202.00'], 'batch 1 still exports its own after batch 2', implode(',', $amounts($csv)));

echo "\n== Cancel ==\n";
$request("payouts/cancel/$b2", []);
$page = $request("payouts/view/$b2");
ok(str_contains($page, 'This batch was cancelled') && !str_contains($page, "payouts/export/$b2"), 'a cancelled batch says so and offers no CSV');
ok($value("SELECT status FROM agent_incentives WHERE id=$late") === 'pending' && str_contains($request('payouts/create'), 'December 2026'), 'its entry is waiting again');

$server->exec('DROP DATABASE ' . DB_NAME);
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
