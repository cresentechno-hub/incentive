<?php
/**
 * Tier commission: one per deal, however often Calculate is run.
 *   php tests/test-tier.php
 * Uses a throw-away database (incentive_tier_test); the incentive_system database is never touched.
 */
if (PHP_SAPI !== 'cli') { exit; }
define('MAIL_DRIVER', 'log');
define('STORAGE_PATH', sys_get_temp_dir() . '/incentive-tests');
@mkdir(STORAGE_PATH, 0700, true);
const DB_NAME = 'incentive_tier_test';
define('APP_DEBUG', true);
define('BASE_PATH', dirname(__DIR__));

$server = new PDO('mysql:host=localhost;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec('DROP DATABASE IF EXISTS ' . DB_NAME);
$server->exec('CREATE DATABASE ' . DB_NAME . ' CHARACTER SET utf8mb4');
$server->exec('USE ' . DB_NAME);
$st = $server->query(file_get_contents(BASE_PATH . '/database/schema.sql'));
while ($st->nextRowset()) {}
unset($st);
require BASE_PATH . '/bootstrap.php';

$pass = 0; $fail = 0;
function ok(bool $c, string $label, string $detail = ''): void
{
    global $pass, $fail;
    $c ? $pass++ : $fail++;
    echo ($c ? '  PASS  ' : '  FAIL  ') . $label . (!$c && $detail !== '' ? "  [$detail]" : '') . "\n";
}

$agent = User::insert(['role_id' => (int) Database::fetch("SELECT id FROM roles WHERE name='Agent'")['id'], 'name' => 'Agent Annie', 'email' => 'a@example.test', 'password_hash' => 'x']);
$deal = static fn (float $v, string $month = '2026-12') => Deal::insert(['agent_id' => $agent, 'client_name' => 'C', 'deal_value' => $v, 'closing_date' => "$month-05", 'status' => 'Approved']);
$run = static fn (string $month = '2026-12') => (new IncentiveCalculator($month))->calculateForPeriod($month);
// "Silver 320.00 pending" for every tier entry of a deal
$tiers = static fn (int $id): string => implode(', ', array_map(
    static fn (array $r): string => str_replace('Tier ', '', $r['name']) . " {$r['earned_amount']} {$r['status']}",
    Database::fetchAll("SELECT ir.name, ai.earned_amount, ai.status FROM agent_incentives ai JOIN incentive_rules ir ON ir.id=ai.rule_id WHERE ir.rule_type='tier' AND ai.deal_id=? ORDER BY ai.id", [$id])
));
$others = static fn (): int => (int) Database::fetch("SELECT COUNT(*) AS n FROM agent_incentives ai JOIN incentive_rules ir ON ir.id=ai.rule_id WHERE ir.rule_type<>'tier'")['n'];
$set = static fn (int $dealId, string $status) => Database::execute("UPDATE agent_incentives SET status=? WHERE deal_id=? AND rule_id IN (SELECT id FROM incentive_rules WHERE rule_type='tier')", [$status, $dealId]);

echo "== Sales grow between two runs ==\n";
$a = $deal(8000);
$run();
ok($tiers($a) === 'Bronze 160.00 pending', 'one deal of 8,000: Bronze', $tiers($a));
$b = $deal(8000);
$preview = (new IncentiveCalculator('2026-12'))->preview(Deal::find($a));
ok(in_array('Tier Silver (replaces Tier Bronze)', array_column($preview, 'name'), true), 'the preview says Silver will replace Bronze', json_encode($preview));
$n = $others();
$result = $run();
ok($tiers($a) === 'Silver 320.00 pending', 'the earlier deal moves to Silver, not Bronze AND Silver', $tiers($a));
ok($tiers($b) === 'Silver 320.00 pending' && $result['replaced'] === 1, 'the new one is Silver too', $tiers($b));
ok($others() > $n, 'the other rules are calculated as before');
$n = (int) Database::fetch('SELECT MAX(id) AS n FROM agent_incentives')['n'];
$result = $run();
ok((int) Database::fetch('SELECT MAX(id) AS n FROM agent_incentives')['n'] === $n && $result['replaced'] === 0, 'running again changes nothing');

echo "\n== Decided entries are not touched ==\n";
$set($a, 'approved');
$set($b, 'rejected');
$c = $deal(20000);
$run();
ok($tiers($a) === 'Silver 320.00 approved', 'an approved tier stays', $tiers($a));
ok($tiers($b) === 'Silver 320.00 rejected', 'a rejected one is not replaced by another tier', $tiers($b));
ok($tiers($c) === 'Gold 1200.00 pending', 'the new deal is Gold', $tiers($c));

echo "\n== Paid deals still count towards the month ==\n";
$set($a, 'paid');
Database::execute("UPDATE deals SET status='Paid' WHERE id=?", [$a]);
$d = $deal(1000);
$run();
ok($tiers($d) === 'Gold 60.00 pending' && $tiers($c) === 'Gold 1200.00 pending' && $tiers($a) === 'Silver 320.00 paid', 'month total includes the paid deal', $tiers($d) . ' / ' . $tiers($c));

echo "\n== Doubles left by earlier runs ==\n";
$gold = (int) Database::fetch("SELECT id FROM incentive_rules WHERE name='Tier Gold'")['id'];
$bronze = (int) Database::fetch("SELECT id FROM incentive_rules WHERE name='Tier Bronze'")['id'];
$old = static fn (int $dealId, int $rule, string $status) => AgentIncentive::insert(['agent_id' => $agent, 'deal_id' => $dealId, 'rule_id' => $rule, 'earned_amount' => 1, 'status' => $status, 'payout_period' => '2026-11']);
$e = $deal(30000, '2026-11');
$old($e, $bronze, 'pending'); $old($e, $gold, 'pending');
$f = $deal(100, '2026-11');
$old($f, $bronze, 'approved'); $old($f, $gold, 'pending');
$g = $deal(100, '2026-11');
$old($g, $bronze, 'paid'); $old($g, $gold, 'approved');
$run('2026-11');
ok($tiers($e) === 'Gold 1.00 pending', 'two pending: the one that fits stays', $tiers($e));
ok($tiers($f) === 'Bronze 1.00 approved', 'beside an approved one, the pending extra goes', $tiers($f));
ok($tiers($g) === 'Bronze 1.00 paid, Gold 1.00 approved', 'two already decided are left for a person to check', $tiers($g));

echo "\n== Sales fall ==\n";
$h = $deal(8000, '2026-10'); $i = $deal(8000, '2026-10');
$run('2026-10');
Database::execute("UPDATE deals SET status='Rejected' WHERE id=?", [$i]);
$run('2026-10');
ok($tiers($h) === 'Bronze 160.00 pending', 'a pending tier follows the total down as well', $tiers($h));

$server->exec('DROP DATABASE ' . DB_NAME);
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);