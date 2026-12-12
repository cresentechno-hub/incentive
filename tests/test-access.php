<?php
/**
 * Who can see what: every page and action, requested through the real router as each role.
 *   php tests/test-access.php
 * Uses a throw-away database (incentive_access_test); the incentive_system database is never touched.
 * Each request runs in its own PHP process (the app ends a request with exit).
 */
if (PHP_SAPI !== 'cli') { exit; }
define('MAIL_DRIVER', 'log');                                   // tests never send e-mail
define('STORAGE_PATH', sys_get_temp_dir() . '/incentive-tests');
@mkdir(STORAGE_PATH, 0700, true);

const DB_NAME = 'incentive_access_test';
define('APP_DEBUG', false);
$root = dirname(__DIR__);

// worker: the daily duplicate check
if (($argv[1] ?? '') === '--daily') {
    define('BASE_PATH', $root);
    require $root . '/bootstrap.php';
    echo json_encode(DuplicateAlert::daily());
    exit;
}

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
    if (!empty($req['sources'])) {
        // unreachable on purpose: the error list then shows which companies were asked
        define('JOBORDER_SOURCES', array_map(static fn ($n) => ['name' => $n, 'url' => 'http://127.0.0.1:1', 'key' => 'x'], ['CST-Tom', 'CST-Chong', 'Amarad']));
    }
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

@unlink(STORAGE_PATH . '/mail.log'); @unlink(STORAGE_PATH . '/alerts.json');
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

$role = static fn (string $n) => (int) $value("SELECT id FROM roles WHERE name='$n'");
$mkUser = static fn (string $name, string $r, string $key, array $extra = []) => $add('users', ['role_id' => $role($r), 'name' => $name, 'email' => "$key@example.test", 'password_hash' => 'x'] + $extra);
$manager = $mkUser('Manager Em', 'Manager', 'em');
$annie = $mkUser('Agent Annie', 'Agent', 'annie');
$bob = $mkUser('Agent Bob', 'Agent', 'bob', ['ic_no' => 'ZZB-IC-7777', 'bank_name' => 'ZZB Bank', 'bank_account_no' => '2222333344', 'contact_no' => '019-7654321']);
$rule = (int) $value('SELECT id FROM incentive_rules LIMIT 1');
$today = date('Y-m-d');
$period = date('Y-m');
$mkDeal = static fn (int $agent, string $client, float $v) => $add('deals', ['agent_id' => $agent, 'client_name' => $client, 'product_service' => "Q-$client", 'deal_value' => $v, 'closing_date' => $today, 'status' => 'Approved']);
$dealA = $mkDeal($annie, 'ZZA-CLIENT', 1000);
$dealB = $mkDeal($bob, 'ZZB-CLIENT', 8888);
$dealOpen = $add('deals', ['agent_id' => $annie, 'client_name' => 'ZZA-OPEN', 'deal_value' => 50, 'closing_date' => $today, 'status' => 'Pending']);
$batch = $add('payout_batches', ['batch_date' => $today, 'payout_period' => $period, 'status' => 'draft']);
$mkFee = static fn (int $agent, int $deal, float $v) => $add('agent_incentives', ['agent_id' => $agent, 'deal_id' => $deal, 'rule_id' => $rule, 'earned_amount' => $v, 'status' => 'pending', 'payout_period' => $period, 'payout_batch_id' => $batch]);
$mkFee($annie, $dealA, 111.11);
$feeB = $mkFee($bob, $dealB, 999.99);

$as = static function (?int $id, ?string $claimedRole = null) use ($value): array {
    if ($id === null) { return []; }
    $claimedRole ??= (string) $value("SELECT r.name FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=$id");
    return ['user_id' => $id, 'user_role' => $claimedRole, 'user' => ['id' => $id, 'name' => 'Session copy', 'role_name' => $claimedRole]];
};
$request = static function (array $session, string $path, ?array $post = null, bool $sources = false): array {
    $req = base64_encode(json_encode(['session' => $session, 'method' => $post === null ? 'GET' : 'POST', 'path' => $path, 'post' => $post ?? [], 'sources' => $sources]));
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --request ' . $req);
    $res = json_decode($out, true);
    return $res ? [$res['status'], base64_decode($res['body'])] : [0, $out];
};
$seesBob = static fn (string $body): array => array_values(array_filter(['ZZB-CLIENT', '999.99', '8,888.00', 'ZZB-IC', '2222333344', '019-7654321', 'Agent Bob'], static fn ($m) => str_contains($body, $m)));

echo "== Agent: own pages show own data only ==\n";
foreach ([
    'dashboard' => '111.11', "dashboard?period=$period" => '111.11', 'deals' => 'ZZA-CLIENT', "deals?agent_id=$bob" => 'ZZA-CLIENT',
    'deals?search=Bob' => null, 'incentives/ledger' => '111.11', "incentives/ledger?agent_id=$bob" => '111.11',
    "incentives/ledger?agent_id=$bob&period=$period&status=pending" => '111.11', 'deals/create' => null, 'help' => null, 'quotations' => null, 'quotations' => null,
] as $path => $own) {
    [$c, $body] = $request($as($annie), $path);
    ok($c === 200 && !$seesBob($body) && ($own === null || str_contains($body, $own)), "/$path", "$c " . implode(',', $seesBob($body)));
}

echo "\n== Agent: everything of others is refused ==\n";
$before = $server->query('SELECT * FROM deals ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$gets = ['agents', "agents/view/$bob", "agents/view/$annie", "agents/edit/$bob", 'agents/create', 'incentives', 'incentives/rules', 'incentives/createRule', "incentives/editRule/$rule", 'incentives/calculate',
    'payouts', 'payouts/create', "payouts/view/$batch", "payouts/export/$batch", "deals/edit/$dealB"];
foreach ($gets as $path) {
    [$c, $body] = $request($as($annie), $path);
    ok($c === 403 && !$seesBob($body), "/$path", "$c " . implode(',', $seesBob($body)));
}
$posts = ["deals/update/$dealB" => ['client_name' => 'hacked', 'deal_value' => '1'], "deals/approve/$dealB" => [], "deals/reject/$dealB" => [], "deals/delete/$dealB" => [],
    "agents/updateAgent/$bob" => ['bank_account_no' => '99999999'], 'agents/store' => [], 'incentives/process' => ['period' => $period], "incentives/approveIncentive/$feeB" => [],
    "incentives/rejectIncentive/$feeB" => [], 'incentives/storeRule' => [], 'payouts/store' => ['payout_period' => $period], "payouts/complete/$batch" => [], "payouts/cancel/$batch" => [], 'quotations/sync' => []];
foreach ($posts as $path => $data) {
    [$c, $body] = $request($as($annie), $path, $data);
    ok($c === 403 && !$seesBob($body), "POST /$path", (string) $c);
}
ok($server->query('SELECT * FROM deals ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) === $before
    && $value("SELECT bank_account_no FROM users WHERE id=$bob") === '2222333344'
    && $value("SELECT status FROM agent_incentives WHERE id=$feeB") === 'pending'
    && $value("SELECT status FROM payout_batches WHERE id=$batch") === 'draft', 'and nothing was changed');

$request($as($annie), 'deals/store', ['agent_id' => $bob, 'client_name' => 'ZZA-NEW', 'deal_value' => '5']);
ok((int) $value("SELECT agent_id FROM deals WHERE client_name='ZZA-NEW'") === $annie, 'a deal an agent logs is always their own, whatever agent is sent');
$request($as($annie), "deals/update/$dealOpen", ['agent_id' => $bob, 'client_name' => 'ZZA-OPEN', 'deal_value' => '60']);
ok((int) $value("SELECT agent_id FROM deals WHERE id=$dealOpen") === $annie, 'an agent cannot move a deal to someone else');

echo "\n== Approved / Paid deals are locked for Agents ==\n";
ok((float) $value("SELECT deal_value FROM deals WHERE id=$dealOpen") === 60.0, 'a Pending deal can still be changed by its agent');
foreach (['Approved', 'Paid'] as $status) {
    $server->exec("UPDATE deals SET status='$status' WHERE id=$dealA");
    [$c, $body] = $request($as($annie), "deals/edit/$dealA");
    ok($c === 302 && !str_contains($body, 'name="deal_value"'), "$status deal: no edit form", (string) $c);
    [$c] = $request($as($annie), "deals/update/$dealA", ['client_name' => 'ZZA-CLIENT', 'deal_value' => '999999']);
    ok($c === 302 && (float) $value("SELECT deal_value FROM deals WHERE id=$dealA") === 1000.0, "$status deal: value cannot be changed", (string) $c);
}
[$c, $body] = $request($as($annie), 'deals');
ok(str_contains($body, 'bi-lock') && !str_contains($body, "deals/edit/$dealA\"") && str_contains($body, "deals/edit/$dealOpen\""), 'the list shows a lock instead of the pencil');
$server->exec("UPDATE deals SET status='Approved' WHERE id=$dealA");
[$c] = $request($as($manager), "deals/update/$dealA", ['agent_id' => $annie, 'client_name' => 'ZZA-CLIENT', 'deal_value' => '1001']);
ok((float) $value("SELECT deal_value FROM deals WHERE id=$dealA") === 1001.0, 'a Manager can still correct an Approved deal', (string) $c);

echo "\n== One quotation, one deal ==\n";
$countOf = static fn (string $no) => (int) $value("SELECT COUNT(*) FROM deals WHERE product_service='$no'");
[$c, $body] = $request($as($annie), 'deals/store', ['client_name' => 'ZZA-DUP', 'product_service' => 'q-zzb-client', 'deal_value' => '5']);
ok($c === 200 && $countOf('Q-ZZB-CLIENT') === 1 && str_contains($body, 'already logged on another deal'), 'a quotation on someone else\'s deal cannot be logged again (any capitals)', (string) $c);
ok(!str_contains($body, 'Agent Bob') && !str_contains($body, "deal #$dealB"), 'and the agent is not told whose it is');
[, $body] = $request($as($manager), 'deals/store', ['agent_id' => $annie, 'client_name' => 'ZZA-DUP', 'product_service' => 'Q-ZZB-CLIENT', 'deal_value' => '5']);
ok($countOf('Q-ZZB-CLIENT') === 1 && str_contains($body, "deal #$dealB"), 'a Manager is told which deal has it');
$request($as($annie), "deals/update/$dealOpen", ['client_name' => 'ZZA-OPEN', 'product_service' => 'Q-ZZB-CLIENT', 'deal_value' => '60']);
ok($countOf('Q-ZZB-CLIENT') === 1, 'an edit cannot switch a deal to a used number');
foreach (['ZZA-BLANK1', 'ZZA-BLANK2'] as $client) {
    $request($as($annie), 'deals/store', ['client_name' => $client, 'product_service' => '', 'deal_value' => '5']);
}
ok((int) $value("SELECT COUNT(*) FROM deals WHERE client_name LIKE 'ZZA-BLANK%'") === 2, 'deals without a quotation no are not restricted');
$server->exec("UPDATE deals SET status='Rejected' WHERE id=$dealB");
$request($as($annie), 'deals/store', ['client_name' => 'ZZA-AFTER', 'product_service' => 'Q-ZZB-CLIENT', 'deal_value' => '5']);
ok($countOf('Q-ZZB-CLIENT') === 2, 'a rejected deal frees its number');
$server->exec("UPDATE deals SET status='Approved' WHERE id=$dealB");

// duplicates that already exist can still be edited, but only one can be approved
$twin1 = $add('deals', ['agent_id' => $annie, 'client_name' => 'ZZA-TWIN', 'product_service' => 'Q-TWIN', 'deal_value' => 10, 'closing_date' => $today, 'status' => 'Pending']);
$twin2 = $add('deals', ['agent_id' => $annie, 'client_name' => 'ZZA-TWIN', 'product_service' => 'Q-TWIN', 'deal_value' => 10, 'closing_date' => $today, 'status' => 'Pending']);
$request($as($annie), "deals/update/$twin2", ['client_name' => 'ZZA-TWIN fixed', 'product_service' => 'Q-TWIN', 'deal_value' => '10']);
ok($value("SELECT client_name FROM deals WHERE id=$twin2") === 'ZZA-TWIN fixed', 'an existing duplicate can still be corrected');
$request($as($manager), "deals/approve/$twin1", []);
$request($as($manager), "deals/approve/$twin2", []);
ok($value("SELECT status FROM deals WHERE id=$twin1") === 'Approved' && $value("SELECT status FROM deals WHERE id=$twin2") === 'Pending', 'only the first of two duplicates can be approved');

echo "\n== E-mail alerts ==\n";
$mailLog = STORAGE_PATH . '/mail.log';
$mails = static fn (): string => is_file($mailLog) ? (string) file_get_contents($mailLog) : '';
$count = static fn (): int => substr_count($mails(), "\nSubject: ");
ok(str_contains($mails(), 'To: andyyoon@cresentech.com.my') && str_contains($mails(), 'Subject: Duplicate quotation q-zzb-client stopped') && str_contains($mails(), 'Agent Annie') && str_contains($mails(), "deal #$dealB - Agent Bob"), 'a stopped attempt is e-mailed with who tried and which deal has the number');
ok(str_contains($mails(), "Tried to     : approve deal #$twin2"), 'so is a stopped approval');
$before = $count();
$request($as($annie), 'deals/store', ['client_name' => 'ZZA-DUP', 'product_service' => 'q-zzb-client', 'deal_value' => '5']);
ok($count() === $before, 'repeating the same attempt does not send another e-mail within the hour');
[$c, $body] = $request($as($annie), 'deals/store', ['client_name' => 'ZZA-X', 'product_service' => "Q-TWIN\r\nBcc: other@example.test", 'deal_value' => '5']);
ok(!preg_match('/^Bcc:/m', $mails()), 'typed text cannot add a mail header');
$daily = static fn (): string => (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --daily');
$before = $count();
$first = json_decode($daily(), true);
ok(($first['found'] ?? 0) >= 2 && $first['sent'] === true && $count() === $before + 1 && str_contains($mails(), 'Quotation Q-TWIN is on 2 deals'), 'the daily check e-mails duplicates that already exist', json_encode($first));
$again = json_decode($daily(), true);
ok($again['sent'] === false && $count() === $before + 1, 'and does not repeat the same list the next day');

echo "\n== Manager: sees every agent's fees ==\n";
foreach (['dashboard', 'deals', 'incentives/ledger', "agents/view/$bob", "payouts/view/$batch", "payouts/export/$batch"] as $path) {
    [$c, $body] = $request($as($manager), $path);
    ok($c === 200 && $seesBob($body), "/$path", (string) $c);
}
foreach (['agents/create', "agents/edit/$bob", 'incentives/createRule'] as $path) {
    [$c] = $request($as($manager), $path);
    ok($c === 403, "Admin only: /$path", (string) $c);
}
foreach (["agents/updateAgent/$bob", "deals/delete/$dealB", "payouts/complete/$batch"] as $path) {
    [$c] = $request($as($manager), $path, []);
    ok($c === 403, "Admin only: POST /$path", (string) $c);
}

echo "\n== Teams: only Admin can add or edit ==\n";
$adminId = (int) $value("SELECT id FROM users WHERE username='demoadmin'");
$teamCount = static fn () => (int) $value('SELECT COUNT(*) FROM teams');
$request($as($adminId), 'teams/store', ['name' => 'Tom']);
$request($as($adminId), 'teams/store', ['name' => 'Chong', 'manager_id' => (string) $manager]);
$tomId = (int) $value("SELECT id FROM teams WHERE name='Tom'");
ok($teamCount() === 2 && $tomId > 0 && (int) $value("SELECT manager_id FROM teams WHERE name='Chong'") === $manager, 'Admin adds teams, with or without a manager');
[, $body] = $request($as($adminId), 'teams/store', ['name' => 'tom']);
ok($teamCount() === 2 && str_contains($body, 'already a team with that name'), 'the same name cannot be added twice');
[, $body] = $request($as($adminId), 'teams/store', ['name' => 'Third', 'manager_id' => (string) $bob]);
ok($teamCount() === 2 && str_contains($body, 'active Admin or Manager'), 'an agent cannot be named team manager');
$request($as($adminId), "teams/update/$tomId", ['name' => 'Tom Team']);
ok($value("SELECT name FROM teams WHERE id=$tomId") === 'Tom Team', 'Admin renames a team');
[$c, $body] = $request($as($manager), 'teams');
ok($c === 200 && str_contains($body, 'Tom Team') && !str_contains($body, 'teams/create') && !str_contains($body, "teams/edit/$tomId"), 'a Manager sees the teams without add or edit buttons', (string) $c);
foreach ([$manager => 'Manager', $annie => 'Agent'] as $who => $label) {
    $codes = [
        $request($as($who), 'teams/create')[0], $request($as($who), "teams/edit/$tomId")[0],
        $request($as($who), 'teams/store', ['name' => 'Sneaky'])[0], $request($as($who), "teams/update/$tomId", ['name' => 'Sneaky'])[0],
        $request($as($who), "teams/delete/$tomId", [])[0],
    ];
    ok($codes === [403, 403, 403, 403, 403] && $teamCount() === 2 && $value("SELECT name FROM teams WHERE id=$tomId") === 'Tom Team', "$label cannot add, edit or delete a team", implode(',', $codes));
}
[$c] = $request($as($annie), 'teams');
ok($c === 403, 'an Agent cannot open Teams', (string) $c);
$chongId = (int) $value("SELECT id FROM teams WHERE name='Chong'");
$inTeams = static fn () => (string) $value("SELECT COALESCE(GROUP_CONCAT(team_id ORDER BY team_id), '') FROM user_teams WHERE user_id=$annie");
$save = static fn (int $who, array $extra) => $request($as($who), "agents/updateAgent/$annie", ['name' => 'Agent Annie', 'email' => 'annie@example.test', 'role_id' => (string) $role('Agent'), 'status' => 'active'] + $extra);
$both = implode(',', [min($tomId, $chongId), max($tomId, $chongId)]);
$save($adminId, ['team_ids' => [(string) $tomId, (string) $chongId]]);
ok($inTeams() === $both, 'Admin puts one agent in both teams', $inTeams());
[, $body] = $request($as($adminId), 'agents');
ok(str_contains($body, 'Chong, Tom Team'), 'the Agents list shows every team of the person');
[, $body] = $request($as($adminId), 'teams');
ok(substr_count($body, '>Agent Annie</span>') === 2, 'and the person is listed under each team');
[, $body] = $request($as($adminId), "agents/edit/$annie");
ok(substr_count($body, 'name="team_ids[]"') === 2 && substr_count($body, 'checked>') === 2 && str_contains($body, 'id="allTeams"'), 'the form has a box per team, both ticked, and All teams');
$save($manager, ['team_ids' => []]);
ok($inTeams() === $both, 'a Manager cannot change anyone\'s teams', $inTeams());
$request($as($adminId), "teams/delete/$tomId", []);
ok($teamCount() === 2, 'a team with members is not deleted');
$save($adminId, ['team_ids' => [(string) $chongId, '99999']]);
ok($inTeams() === (string) $chongId, 'unticking removes a team; a made-up team is ignored', $inTeams());
$save($adminId, []);
ok($inTeams() === '', 'no boxes ticked means no team', $inTeams());
$server->exec("UPDATE users SET team_id=$chongId WHERE id=$annie");
$migrate = static function () use ($server, $root) { $s = $server->query(file_get_contents($root . '/database/migrations/004_user_teams.sql')); while ($s->nextRowset()) {} $s->closeCursor(); };
$migrate();
ok($inTeams() === (string) $chongId && $value("SELECT team_id FROM users WHERE id=$annie") === null, 'update 004 moves an old single team across');
$server->exec("DELETE FROM user_teams WHERE user_id=$annie");
$migrate();
ok($inTeams() === '', 'running it again does not bring back a removed team', $inTeams());
$server->exec('RENAME TABLE user_teams TO user_teams_off');
$codes = [$request($as($adminId), 'agents')[0], $request($as($adminId), "agents/edit/$annie")[0], $request($as($adminId), 'teams')[0], $save($adminId, ['team_ids' => [(string) $tomId]])[0], $request($as($annie), 'dashboard')[0]];
ok(!array_filter($codes, static fn ($c) => $c >= 400 || $c === 0), 'files uploaded before update 004 do not break the site', implode(',', $codes));
$server->exec('RENAME TABLE user_teams_off TO user_teams');
$request($as($adminId), "teams/delete/$tomId", []);
ok($teamCount() === 1, 'an empty one can be deleted by Admin');

echo "\n== Quotations are private between teams ==\n";
$now = date('Y-m-d H:i:s');
$mkQ = static fn (string $company, string $no) => $add('job_quotations', ['company' => $company, 'quotation_no' => $no, 'client_name' => "Client $no", 'invoice_no' => "INV-$no", 'first_seen_at' => $now, 'synced_at' => $now]);
$qTom = $mkQ('CST-Tom', 'QT-TOM-1');
$qChong = $mkQ('CST-Chong', 'QT-CHG-1');
$qOpen = $mkQ('Amarad', 'QT-AMA-1');
$request($as($adminId), 'teams/store', ['name' => 'Tom']);
$tomId = (int) $value("SELECT id FROM teams WHERE name='Tom'");
$server->exec("INSERT INTO user_teams (user_id, team_id) VALUES ($manager, $tomId), ($annie, $tomId), ($bob, $chongId)");
$seen = static function (int $who, string $path = 'quotations') use ($request, $as): string {
    [$c, $body] = $request($as($who), $path);
    preg_match_all('/QT-(TOM|CHG|AMA)-1(?=\s*<div)/', $body, $m);
    sort($m[1]);
    return $c === 200 ? implode(',', $m[1]) : "HTTP $c";
};
$request($as($adminId), "teams/update/$tomId", ['name' => 'Tom', 'companies' => ['CST-Tom']]);
$request($as($adminId), "teams/update/$chongId", ['name' => 'Chong', 'companies' => ['CST-Chong', 'Made-Up']]);
ok((string) $value('SELECT GROUP_CONCAT(company ORDER BY company) FROM team_companies') === 'CST-Chong,CST-Tom', 'Admin ticks each team\'s company; a made-up one is ignored');
ok($seen($manager) === 'AMA,CHG,TOM' && $seen($adminId) === 'AMA,CHG,TOM', 'Admin and Manager still see every company', $seen($manager));
ok($seen($manager, 'quotations?company=CST-Chong') === 'CHG' && $seen($adminId, 'quotations?company=CST-Tom') === 'TOM', 'and can filter by company');
[, $body] = $request($as($manager), "deals/create?quotation=$qChong");
ok(str_contains($body, 'QT-CHG-1'), 'a Manager can "Log deal" for either team');
[, $body] = $request($as($annie), "deals/create?quotation=$qChong");
ok(!str_contains($body, 'QT-CHG') && !str_contains($body, 'Client QT'), 'an Agent cannot pull in another team\'s quotation');
[, $body] = $request($as($annie), 'deals/quotations?q=QT', null, true);
ok(str_contains($body, 'CST-Tom') && str_contains($body, 'Amarad') && !str_contains($body, 'CST-Chong'), 'the deal form lookup does not ask the other team\'s database', $body);
[, $body] = $request($as($bob), 'deals/quotations?q=QT', null, true);
ok(str_contains($body, 'CST-Chong') && !str_contains($body, 'CST-Tom'), 'and the other way round', $body);
[, $body] = $request($as($manager), 'deals/quotations?q=QT', null, true);
ok(str_contains($body, 'CST-Chong') && str_contains($body, 'CST-Tom'), 'a Manager\'s lookup asks both', $body);
$dealCount = static fn () => (int) $value('SELECT COUNT(*) FROM deals');
$before = $dealCount();
[, $body] = $request($as($annie), 'deals/store', ['client_name' => 'ZZA-X', 'product_service' => 'QT-CHG-1', 'deal_value' => '5']);
ok($dealCount() === $before && str_contains($body, 'belongs to another team'), 'another team\'s quotation number cannot be logged by hand');
$request($as($annie), 'deals/store', ['client_name' => 'ZZA-OWN', 'product_service' => 'QT-TOM-1', 'deal_value' => '5']);
ok($dealCount() === $before + 1, 'the team\'s own quotation can');
[, $body] = $request($as($annie), 'deals');
ok(str_contains($body, 'INV-QT-TOM-1'), 'with its invoice number shown');
$server->exec("DELETE FROM user_teams WHERE user_id=$annie");
[, $body] = $request($as($annie), 'deals');
ok(!str_contains($body, 'INV-QT-TOM-1'), 'leaving the team hides the imported details again');
[, $body] = $request($as($annie), 'deals/quotations?q=QT', null, true);
ok(str_contains($body, 'Amarad') && !str_contains($body, 'CST-Tom') && !str_contains($body, 'CST-Chong'), 'an Agent in no team looks up only companies open to all', $body);
$server->exec("INSERT INTO user_teams (user_id, team_id) VALUES ($annie, $tomId), ($annie, $chongId)");
[, $body] = $request($as($annie), 'deals/quotations?q=QT', null, true);
ok(str_contains($body, 'CST-Tom') && str_contains($body, 'CST-Chong'), 'an Agent in both teams looks up both', $body);
$server->exec('RENAME TABLE team_companies TO team_companies_off');
$codes = [$request($as($manager), 'quotations')[0], $request($as($adminId), 'teams')[0], $request($as($adminId), "teams/edit/$tomId")[0], $request($as($bob), 'deals')[0]];
ok(!array_filter($codes, static fn ($c) => $c !== 200), 'files uploaded before update 005 do not break the site', implode(',', $codes));
$server->exec('RENAME TABLE team_companies_off TO team_companies');

echo "\n== Quotation dropdown on the deal form ==\n";
$pick = static function (int $who, string $q = '') use ($request, $as): array {
    [, $body] = $request($as($who), 'deals/quotations?q=' . $q);
    $data = json_decode($body, true);
    $nos = array_column($data['items'] ?? [], 'quotation_no');
    sort($nos);
    return $nos;
};
$mkQ('CST-Tom', 'QT-TOM-2');
$mkQ('CST-Chong', 'QT-CHG-2');
$server->exec("DELETE FROM user_teams WHERE user_id=$annie");
$server->exec("INSERT INTO user_teams (user_id, team_id) VALUES ($annie, $tomId)");
ok($pick($annie) === ['QT-AMA-1', 'QT-TOM-2'], 'clicking the box lists the free quotations of the Agent\'s teams (no typing)', implode(',', $pick($annie)));
ok($pick($manager) === ['QT-AMA-1', 'QT-CHG-1', 'QT-CHG-2', 'QT-TOM-2'], 'a Manager is offered every company\'s free quotations', implode(',', $pick($manager)));
ok($pick($annie, 'CHG') === [] && $pick($annie, 'T') !== [], 'typing does not reveal another team\'s quotation');
[, $body] = $request($as($annie), 'deals/create');
ok(str_contains($body, 'id="quotation_toggle"'), 'the deal form has the dropdown even before any live connection is set up');

echo "\n== Agent: the Quotations page ==\n";
$qTaken = $mkQ('CST-Tom', 'QT-TOM-3');
$qMine = $mkQ('CST-Tom', 'QT-TOM-4');
$add('deals', ['agent_id' => $bob, 'client_name' => 'ZZB-SECRET', 'product_service' => 'QT-TOM-3', 'deal_value' => 1, 'closing_date' => $today, 'status' => 'Pending']);
$mine = $add('deals', ['agent_id' => $annie, 'client_name' => 'ZZA-MINE', 'product_service' => 'QT-TOM-4', 'deal_value' => 1, 'closing_date' => $today, 'status' => 'Pending']);
[$c, $body] = $request($as($annie), 'quotations');
ok($c === 200 && str_contains($body, 'QT-TOM-2') && str_contains($body, 'QT-AMA-1') && !str_contains($body, 'QT-CHG'), 'an Agent sees the quotations of their team and the open ones', (string) $c);
ok(str_contains($body, 'Already logged') && !str_contains($body, 'Agent Bob') && !str_contains($body, 'ZZB-SECRET') && !preg_match("/quotation=$qTaken\"/", $body), 'a taken one says "Already logged" without saying whose');
ok(str_contains($body, "deals/edit/$mine\"") && !preg_match("/quotation=$qMine\"/", $body), 'their own deal is still linked');
ok(str_contains($body, 'deals/create?quotation=') && !str_contains($body, 'quotations/sync') && preg_match('#href="[^"]*/quotations"#', $body) === 1, 'with "Log deal", the menu link, and no "Update now"');
$free = (int) $value("SELECT id FROM job_quotations WHERE quotation_no='QT-TOM-2'");
[, $body] = $request($as($annie), "deals/create?quotation=$free");
ok(str_contains($body, 'value="QT-TOM-2"') && str_contains($body, 'value="Client QT-TOM-2"'), '"Log deal" opens the form filled in');
[, $body] = $request($as($annie), 'quotations?company=CST-Chong');
ok(!str_contains($body, 'QT-CHG'), 'choosing the other team\'s company by address shows nothing');
[, $body] = $request($as($manager), 'quotations');
ok(str_contains($body, 'Agent Bob') && str_contains($body, 'QT-CHG-1'), 'a Manager still sees who logged it, and every company');

echo "\n== Signed out ==\n";
foreach (['dashboard', 'deals', 'incentives/ledger', "agents/view/$bob", "payouts/export/$batch", 'quotations', 'deals/quotations?q=ZZ'] as $path) {
    [$c, $body] = $request([], $path);
    ok($c === 302 && !$seesBob($body), "/$path goes to sign-in", (string) $c);
}

echo "\n== Changes apply at once, even to someone already signed in ==\n";
$server->exec("UPDATE users SET role_id=" . $role('Agent') . " WHERE id=$manager");
[$c, $body] = $request($as($manager, 'Manager'), 'incentives/ledger');
ok($c === 200 && !$seesBob($body), 'a Manager changed to Agent no longer sees others\' fees', "$c " . implode(',', $seesBob($body)));
[$c] = $request($as($manager, 'Manager'), "agents/view/$bob");
ok($c === 403, 'and loses the Manager pages', (string) $c);
$server->exec("UPDATE users SET status='inactive' WHERE id=$annie");
[$c, $body] = $request($as($annie, 'Agent'), 'incentives/ledger');
ok($c === 302 && !str_contains($body, '111.11'), 'a deactivated user is signed out', (string) $c);
$server->exec("DELETE FROM users WHERE id=$manager");
[$c] = $request(['user_id' => $manager, 'user_role' => 'Manager', 'user' => []], 'payouts');
ok($c === 302, 'so is a deleted one', (string) $c);

$server->exec('DROP DATABASE ' . DB_NAME);
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
