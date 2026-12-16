<?php
/**
 * Permissions: every page and every data limit, for every kind of role, through the real router.
 *   php tests/test-permissions.php
 * Uses a throw-away database (incentive_perm_test); the incentive_system database is never touched.
 */
if (PHP_SAPI !== 'cli') { exit; }
define('MAIL_DRIVER', 'log');
define('STORAGE_PATH', sys_get_temp_dir() . '/incentive-tests');
@mkdir(STORAGE_PATH, 0700, true);

const DB_NAME = 'incentive_perm_test';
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
define('BASE_PATH', $root);
require $root . '/bootstrap.php';

/** Many requests at once (child output goes to files: a full pipe would stall the child). */
$parallel = static function (array $jobs) use ($as): array {
    $out = []; $queue = $jobs; $running = [];
    while ($queue || $running) {
        while ($queue && count($running) < 8) {
            $k = array_key_first($queue);
            [$user, $path, $post] = $queue[$k];
            unset($queue[$k]);
            $req = base64_encode(json_encode(['session' => $as($user), 'method' => 'POST', 'path' => $path, 'post' => $post]));
            $file = (string) tempnam(STORAGE_PATH, 'perm');
            $proc = proc_open([PHP_BINARY, __FILE__, '--request', $req], [0 => ['pipe', 'r'], 1 => ['file', $file, 'w'], 2 => ['file', $file . '.err', 'w']], $pipes);
            fclose($pipes[0]);
            $running[$k] = [$proc, $file];
        }
        foreach ($running as $k => [$proc, $file]) {
            if (!proc_get_status($proc)['running']) {
                proc_close($proc);
                $res = json_decode((string) file_get_contents($file), true);
                $out[$k] = $res ? (int) $res['status'] : 0;
                @unlink($file);
                @unlink($file . '.err');
                unset($running[$k]);
            }
        }
        usleep(2000);
    }
    return $out;
};
$count = static fn (string $re, string $s): int => (int) preg_match_all($re, $s);
$mkRole = static fn (string $name, array $perms) => $add('roles', ['name' => $name, 'is_system' => 0, 'permissions' => Role::encode(Role::clean($perms))]);

echo "== The permission list ==\n";
$keys = Role::keys();
ok(count($keys) === 37 && count($keys) === count(array_unique($keys)), '37 permissions, none twice', (string) count($keys));
$unknown = [];
foreach (Role::PAGES as $page => $perms) { foreach ($perms as $p) { if (!in_array($p, $keys, true)) { $unknown[] = "$page:$p"; } } }
foreach ([...Role::MANAGER, ...Role::AGENT, ...array_keys(Role::IMPLIES), ...array_merge(...array_values(Role::IMPLIES))] as $p) { if (!in_array($p, $keys, true)) { $unknown[] = $p; } }
ok($unknown === [], 'every key used in PAGES, MANAGER, AGENT and IMPLIES exists', implode(' ', $unknown));
$controllers = ['agents' => 'AgentController', 'deals' => 'DealController', 'incentives' => 'IncentiveController', 'payouts' => 'PayoutController',
    'quotations' => 'QuotationController', 'review' => 'ReviewController', 'teams' => 'TeamController'];
$missing = []; $stale = [];
foreach ($controllers as $slug => $class) {
    foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $m) {
        if ($m->class === $class && !$m->isStatic() && !isset(Role::PAGES["$slug/{$m->name}"])) { $missing[] = "$slug/{$m->name}"; }
    }
}
foreach (array_keys(Role::PAGES) as $page) {
    [$slug, $act] = explode('/', $page);
    if (!isset($controllers[$slug]) || !method_exists($controllers[$slug], $act)) { $stale[] = $page; }
}
ok($missing === [], 'every public controller method is listed in Role::PAGES (an unlisted page is closed to all but Admin)', implode(' ', $missing));
ok($stale === [], 'and every listed page is a real method', implode(' ', $stale));
ok(!array_filter(array_keys(Role::PAGES), static fn (string $p): bool => str_starts_with($p, 'roles/')), 'the Roles pages are not delegable');
$source = '';
foreach (['controllers', 'views', 'models', 'core', 'helpers'] as $dir) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$dir", FilesystemIterator::SKIP_DOTS)) as $f) {
        if ($f->getExtension() === 'php' && $f->getFilename() !== 'Role.php') { $source .= file_get_contents($f->getPathname()); }
    }
}
$dead = array_filter($keys, static fn (string $k): bool => !str_contains($source, "'$k'"));
ok($dead === [], 'every permission is checked somewhere in the program', implode(' ', $dead));
ok(Role::clean(['deals.approve']) === ['deals.view_all', 'deals.approve'], 'approving deals brings "see everyone\'s deals"', json_encode(Role::clean(['deals.approve'])));
ok(Role::clean(['rules.edit']) === ['rules.view', 'rules.payment_rates', 'rules.edit'], 'editing rules brings the rates and the list', json_encode(Role::clean(['rules.edit'])));
ok(Role::clean(['nonsense', 'deals.view_own', 'deals.view_own']) === ['deals.view_own'], 'unknown and repeated keys are dropped');
ok(Role::clean('x') === [] && Role::clean(null) === [], 'anything but a list gives nothing');
$sameSet = static fn (array $a, array $b): bool => (static function () use ($a, $b) { sort($a); sort($b); return $a === $b; })();
ok($sameSet(Role::clean(Role::MANAGER), Role::MANAGER) && $sameSet(Role::clean(Role::AGENT), Role::AGENT), 'the Manager and Agent sets already include everything they need');

// ── people and data ──
$perm = [
    'Seller'     => ['dashboard.own', 'deals.view_own', 'deals.create', 'deals.edit_own', 'ledger.own', 'quotations.view'],
    'Lead'       => ['dashboard.all', 'deals.view_all', 'deals.create', 'deals.assign', 'deals.edit_all', 'deals.approve', 'deals.delete', 'ledger.all', 'ledger.approve', 'quotations.view', 'quotations.all_teams'],
    'Peeker'     => ['deals.view_all'],
    'LedgerView' => ['ledger.all'],
    'QViewer'    => ['quotations.view'],
    'QAll'       => ['quotations.view', 'quotations.all_teams'],
    'QDel'       => ['quotations.view', 'quotations.delete'],
    'RateSetter' => ['rules.payment_rates'],
    'RuleEditor' => ['rules.edit'],
    'RuleDel'    => ['rules.delete'],
    'RuleAll'    => ['rules.view', 'rules.create', 'rules.edit', 'rules.delete'],
    'Rev1'       => ['review.edit'],
    'Rev2'       => ['review.edit', 'review.approve'],
    'TeamView'   => ['teams.view'],
    'TeamEdit'   => ['teams.edit'],
    'TeamAll'    => ['teams.create', 'teams.edit', 'teams.delete'],
    'PayView'    => ['payouts.view'],
    'PayAll'     => ['payouts.create', 'payouts.complete', 'payouts.cancel', 'payouts.export'],
    'AgentView'  => ['agents.view'],
    'DashOwn'    => ['dashboard.own'],
    'DashAll'    => ['dashboard.all'],
    'NoDash'     => ['deals.view_own'],
    'CalcOnly'   => ['calculate.run'],
];
$people = [];
foreach ($perm as $name => $perms) {
    $mkRole($name, $perms);
    $people[$name] = $mkUser("Person $name", $name, strtolower($name));
}
$sally = $mkUser('Sally Seller', 'Seller', 'sally');
$lena = $people['Lead'];
$sellerRoleId = $role('Seller');
$today = (string) $value('SELECT CURDATE()');
$period = date('Y-m');
$mkDeal = static fn (int $agent, string $client, string $quotationNo, string $status) => $add('deals', ['agent_id' => $agent, 'client_name' => $client, 'product_service' => $quotationNo, 'deal_value' => 1000, 'closing_date' => $today, 'status' => $status]);
$ds1 = $mkDeal($sally, 'ZZ-SALLY-PEND', 'QS-1', 'Pending');
$ds2 = $mkDeal($sally, 'ZZ-SALLY-APPR', 'QS-2', 'Approved');
$db1 = $mkDeal($bob, 'ZZ-BOB-PEND', 'QB-1', 'Pending');
$db2 = $mkDeal($bob, 'ZZ-BOB-APPR', 'QB-2', 'Approved');
$mkQ = static fn (string $no, string $company) => $add('job_quotations', ['company' => $company, 'quotation_no' => $no, 'client_name' => "Client $no", 'quotation_value' => 1000, 'created_date' => $today, 'first_seen_at' => date('Y-m-d H:i:s'), 'synced_at' => date('Y-m-d H:i:s')]);
$mkQ('QS-1', 'CO-B'); $mkQ('QB-1', 'CO-B'); $mkQ('QN-1', 'CO-B'); $mkQ('QA-1', 'CO-A');
$team = $add('teams', ['name' => 'Team A']);
$add('team_companies', ['team_id' => $team, 'company' => 'CO-A']);
$rule = (int) $value("SELECT id FROM incentive_rules WHERE rule_type <> 'payment' ORDER BY id LIMIT 1");
$mkInc = static fn (int $agent, int $deal, float $amount) => $add('agent_incentives', ['agent_id' => $agent, 'deal_id' => $deal, 'rule_id' => $rule, 'earned_amount' => $amount, 'status' => 'pending', 'payout_period' => $period]);
$incS = $mkInc($sally, $ds2, 11.11);
$incB = $mkInc($bob, $db2, 22.22);
$get = static fn (string $who, string $path) => $request($people[$who] ?? $who, $path);

echo "\n== Seeing deals, ledger and quotations ==\n";
[$c, $b] = $request($sally, 'deals');
ok($c === 200 && str_contains($b, 'ZZ-SALLY-PEND') && str_contains($b, 'ZZ-SALLY-APPR') && !str_contains($b, 'ZZ-BOB-'), '"see own deals" shows only the person\'s own', (string) $c);
ok(!str_contains($b, 'name="agent_id"'), 'and no agent filter');
[$c, $b] = $request($lena, 'deals');
ok($c === 200 && str_contains($b, 'ZZ-SALLY-PEND') && str_contains($b, 'ZZ-BOB-APPR') && str_contains($b, 'name="agent_id"'), '"see everyone\'s deals" shows all, with the agent filter');
[$c, $b] = $get('Peeker', 'deals');
ok($c === 200 && str_contains($b, 'ZZ-BOB-PEND') && !str_contains($b, 'deals/edit/') && !str_contains($b, 'deals/approve/') && !str_contains($b, 'deals/delete/') && !str_contains($b, 'deals/create'), 'a view-only role has no edit, approve, delete or log links');
[$c, $b] = $request($sally, 'incentives/ledger');
ok($c === 200 && str_contains($b, 'ZZ-SALLY-APPR') && !str_contains($b, 'ZZ-BOB-') && !str_contains($b, 'approveIncentive') && !str_contains($b, 'name="agent_id"'), '"see own incentives": own rows only, nothing to approve');
[$c, $b] = $get('LedgerView', 'incentives/ledger');
ok($c === 200 && str_contains($b, 'ZZ-SALLY-APPR') && str_contains($b, 'ZZ-BOB-APPR') && !str_contains($b, 'approveIncentive'), '"see everyone\'s incentives": all rows, but nothing to approve without that permission');
[$c, $b] = $request($lena, 'incentives/ledger');
ok(str_contains($b, 'approveIncentive/' . $incS) && str_contains($b, 'rejectIncentive/' . $incB), 'with "approve incentives" the approve and reject buttons show');
[$c, $b] = $get('QViewer', 'quotations');
ok($c === 200 && str_contains($b, 'QN-1') && !str_contains($b, 'QA-1') && !str_contains($b, '<th>Deal</th>') && !str_contains($b, 'Log deal') && !str_contains($b, 'Sally Seller'), 'quotations only: a quotation private to another team is hidden, and there are no deals or agents', (string) $c);
[$c, $b] = $get('QAll', 'quotations');
ok(str_contains($b, 'QN-1') && str_contains($b, 'QA-1'), '"see other teams\' quotations" shows it');
[$c, $b] = $request($sally, 'quotations');
ok(str_contains($b, 'QN-1') && !str_contains($b, 'QA-1') && str_contains($b, '<th>Deal</th>') && str_contains($b, 'Log deal') && str_contains($b, 'Sally Seller') && !str_contains($b, 'Agent Bob'), 'a seller sees the Deal column with only own deals, and may log a deal');
[$c, $b] = $request($lena, 'quotations');
ok(str_contains($b, 'QA-1') && str_contains($b, 'Sally Seller') && str_contains($b, 'Agent Bob'), 'a lead sees everyone\'s deals there');
[$c, $b] = $request($sally, 'dashboard');
ok($c === 200 && str_contains($b, 'My Deals') && !str_contains($b, 'Recent Deals'), '"my dashboard" shows the personal one');
[$c, $b] = $get('DashAll', 'dashboard');
ok($c === 200 && str_contains($b, 'Recent Deals'), '"company dashboard" shows the company one');
[$c, $b] = $get('NoDash', 'dashboard');
ok($c !== 403 && trim($b) === '', 'with no dashboard permission the person is sent on to their first page', "$c " . substr($b, 0, 60));

echo "\n== Menu follows the permissions ==\n";
$link = static fn (string $b, string $p): bool => (bool) preg_match('#class="nav-link[^"]*"\s+href="[^"]*/' . preg_quote($p, '#') . '"#', $b);   // sidebar menu entries only
[, $b] = $get('TeamView', 'teams');
$found = fn (string $b) => implode(',', array_filter(['dashboard', 'agents', 'teams', 'roles', 'deals', 'quotations', 'incentives/rules', 'review', 'incentives/calculate', 'incentives/ledger', 'payouts'], fn ($p) => $link($b, $p)));
ok($found($b) === 'teams', 'a "see teams" role has only the Teams link', $found($b));
[, $b] = $get('CalcOnly', 'incentives/calculate');
ok($found($b) === 'incentives/calculate' && str_contains($b, 'Incentives'), 'a "run calculation" role has Calculate under Incentives and nothing else', $found($b));
[, $b] = $request($sally, 'quotations');
ok($link($b, 'deals') && $link($b, 'quotations') && $link($b, 'incentives/ledger') && $link($b, 'dashboard') && !$link($b, 'agents') && !$link($b, 'payouts') && !$link($b, 'roles'), 'a seller sees Dashboard, Deals, Quotations and Ledger only');
[, $b] = $request($manager, 'quotations');
ok($link($b, 'agents') && $link($b, 'teams') && $link($b, 'review') && $link($b, 'payouts') && $link($b, 'incentives/rules') && !$link($b, 'roles'), 'the Manager menu is as before, without Roles');

echo "\n== Deals: what changing them needs ==\n";
$post = static fn (int $who, string $path, array $data) => $request($who, $path, $data);
$sellerForm = ['client_name' => 'ZZ-SALLY-EDIT', 'product_service' => 'QS-1', 'deal_value' => '500', 'agent_id' => (string) $bob];
[$c] = $request($sally, "deals/edit/$db1");
ok($c === 403, 'a seller cannot open someone else\'s deal', (string) $c);
[$c, $b] = $request($sally, "deals/edit/$ds1");
ok($c === 200 && str_contains($b, 'ZZ-SALLY-PEND') && !str_contains($b, 'name="agent_id"'), 'but can open their own, without the agent choice');
$post($sally, "deals/update/$ds1", $sellerForm);
ok($value("SELECT client_name FROM deals WHERE id=$ds1") === 'ZZ-SALLY-EDIT' && (int) $value("SELECT agent_id FROM deals WHERE id=$ds1") === $sally, 'edits their own deal; the agent they typed is ignored');
$post($sally, "deals/update/$ds2", ['client_name' => 'ZZ-HACK', 'product_service' => 'QS-2', 'deal_value' => '500']);
ok($value("SELECT client_name FROM deals WHERE id=$ds2") === 'ZZ-SALLY-APPR', 'an Approved deal is locked for "edit own deals"');
$post($sally, "deals/update/$db1", ['client_name' => 'ZZ-HACK', 'product_service' => 'QB-1', 'deal_value' => '500']);
ok($value("SELECT client_name FROM deals WHERE id=$db1") === 'ZZ-BOB-PEND', 'and someone else\'s deal cannot be changed');
$post($sally, 'deals/store', ['client_name' => 'ZZ-SALLY-NEW', 'deal_value' => '900', 'agent_id' => (string) $bob]);
ok((int) $value("SELECT agent_id FROM deals WHERE client_name='ZZ-SALLY-NEW'") === $sally, 'a new deal belongs to the person logging it, whoever they type');
[$c1] = $post($sally, "deals/approve/$ds1", []);
[$c2] = $post($sally, "deals/delete/$ds1", []);
ok($c1 === 403 && $c2 === 403 && $value("SELECT status FROM deals WHERE id=$ds1") === 'Pending', 'a seller can neither approve nor delete');
[$c, $b] = $request($lena, 'deals/create');
ok($c === 200 && str_contains($b, 'name="agent_id"') && str_contains($b, 'Agent Bob'), '"choose the agent" shows the agent drop-down');
$post($lena, 'deals/store', ['client_name' => 'ZZ-LEAD-NEW', 'deal_value' => '800', 'agent_id' => (string) $bob]);
$lnew = (int) $value("SELECT id FROM deals WHERE client_name='ZZ-LEAD-NEW'");
ok($lnew > 0 && (int) $value("SELECT agent_id FROM deals WHERE id=$lnew") === $bob, 'a lead logs a deal for the agent they choose');
$post($lena, "deals/update/$db2", ['client_name' => 'ZZ-BOB-APPR2', 'product_service' => 'QB-2', 'deal_value' => '1000', 'agent_id' => (string) $bob]);
ok($value("SELECT client_name FROM deals WHERE id=$db2") === 'ZZ-BOB-APPR2', '"edit any deal" changes an Approved deal');
$post($lena, "deals/update/$ds1", array_merge($sellerForm, ['agent_id' => (string) $annie]));
ok((int) $value("SELECT agent_id FROM deals WHERE id=$ds1") === $annie, 'and moves a deal to another agent');
$post($lena, "deals/update/$ds1", array_merge($sellerForm, ['agent_id' => (string) $sally]));
$post($lena, "deals/approve/$db1", []);
ok($value("SELECT status FROM deals WHERE id=$db1") === 'Approved', '"approve deals" approves');
$post($lena, "deals/delete/$lnew", []);
ok((int) $value("SELECT COUNT(*) FROM deals WHERE id=$lnew") === 0, '"delete deals" deletes');
$post($people['Peeker'], "deals/delete/$ds1", []);
ok((int) $value("SELECT COUNT(*) FROM deals WHERE id=$ds1") === 1, 'and a view-only role cannot');
[$c1] = $post($sally, "incentives/approveIncentive/$incS", []);
ok($c1 === 403 && $value("SELECT status FROM agent_incentives WHERE id=$incS") === 'pending', 'a seller cannot approve an incentive');
$post($lena, "incentives/approveIncentive/$incS", []);
$post($lena, "incentives/rejectIncentive/$incB", []);
ok($value("SELECT status FROM agent_incentives WHERE id=$incS") === 'approved' && $value("SELECT status FROM agent_incentives WHERE id=$incB") === 'rejected', '"approve incentives" approves and rejects');

echo "\n== Rules, review, teams, payouts, users ==\n";
$rates = static fn (): array => Database::fetchAll("SELECT rate_value, max_threshold FROM incentive_rules WHERE rule_type='payment' ORDER BY min_threshold");
$days0 = (int) $rates()[0]['max_threshold'];
[$c, $b] = $get('RateSetter', 'incentives/rules');
ok($c === 200 && str_contains($b, 'name="rate_early"') && str_contains($b, 'Save rates') && $count('#id="days"[^>]*disabled#', $b) === 1 && !str_contains($b, 'createRule') && !str_contains($b, 'editRule/') && !str_contains($b, 'deleteRule/'), '"change payment-date %": the % boxes, days locked, no rule buttons');
$post($people['RateSetter'], 'incentives/paymentRates', ['rate_early' => '3', 'rate_late' => '1', 'days' => '45', 'is_active' => '1']);
ok((float) $rates()[0]['rate_value'] === 3.0 && (float) $rates()[1]['rate_value'] === 1.0 && (int) $rates()[0]['max_threshold'] === $days0, 'it saves the two % but cannot change the days');
$post($people['RuleEditor'], 'incentives/paymentRates', ['rate_early' => '3', 'rate_late' => '1', 'days' => '45', 'is_active' => '1']);
ok((int) $rates()[0]['max_threshold'] === 45, '"edit rules" can change the days too');
[$c, $b] = $get('RuleDel', 'incentives/rules');
ok($c === 200 && str_contains($b, 'deleteRule/') && !str_contains($b, 'editRule/') && !str_contains($b, 'createRule'), '"delete rules" alone shows only the delete button');
[$c, $b] = $get('RuleAll', 'incentives/rules');
ok(str_contains($b, 'createRule') && str_contains($b, 'editRule/') && str_contains($b, 'deleteRule/'), 'all three rule permissions show all three');

$dr1 = $mkDeal($bob, 'ZZ-REV-1', 'QR-1', 'Pending');
$dr2 = $mkDeal($bob, 'ZZ-REV-2', 'QR-2', 'Pending');
$revForm = static fn (string $client, string $no) => ['client_name' => $client, 'product_service' => $no, 'deal_value' => '700', 'agent_id' => (string) $bob, 'rate' => '', 'payment_date' => '', 'closing_date' => '', 'notes' => '', 'action' => 'approve'];
$post($people['Rev1'], "review/save/$dr1", $revForm('ZZ-REV-1B', 'QR-1'));
ok($value("SELECT client_name FROM deals WHERE id=$dr1") === 'ZZ-REV-1B' && $value("SELECT status FROM deals WHERE id=$dr1") === 'Pending', '"correct deals" saves the corrections, but "Save & Approve" does not approve');
$post($people['Rev2'], "review/save/$dr2", $revForm('ZZ-REV-2B', 'QR-2'));
ok($value("SELECT status FROM deals WHERE id=$dr2") === 'Approved', 'with "approve / reject" it does');
[$c1] = $post($people['Rev1'], "review/reject/$dr1", []);
ok($c1 === 403 && $value("SELECT status FROM deals WHERE id=$dr1") === 'Pending', 'and rejecting needs it too');

[, $b] = $get('TeamView', 'teams');
ok(str_contains($b, 'Team A') && !str_contains($b, 'teams/create') && !str_contains($b, 'teams/edit/') && !str_contains($b, 'teams/delete/'), '"see teams" has no add, edit or delete');
[, $b] = $get('TeamEdit', 'teams');
ok(str_contains($b, 'teams/edit/') && !str_contains($b, 'teams/delete/') && !str_contains($b, 'teams/create'), '"edit teams" shows the edit button only');
[, $b] = $get('TeamAll', 'teams');
ok(str_contains($b, 'teams/create') && str_contains($b, 'teams/edit/') && str_contains($b, 'teams/delete/'), 'all three show all three');
[, $b] = $get('PayView', 'payouts');
ok(!str_contains($b, 'payouts/create'), '"see payout batches" has no New Batch button');
[, $b] = $get('PayAll', 'payouts');
ok(!str_contains($b, 'payouts/create') === false, 'but "create batches" has it');
[$c, $b] = $get('AgentView', 'agents');
ok($c === 200 && str_contains($b, 'Sally Seller') && !str_contains($b, 'agents/create') && !str_contains($b, 'agents/edit/'), '"see users" lists them with no way to add or edit');
[$c] = $post($people['AgentView'], 'agents/store', ['role_id' => $role('Admin'), 'name' => 'Sneaky', 'email' => 'sneaky@example.test', 'password' => 'Passw0rd!x']);
ok($c === 403 && (int) $value("SELECT COUNT(*) FROM users WHERE name='Sneaky'") === 0, 'creating users stays Admin only');

echo "\n== Deleting quotations ==\n";
$qd1 = $mkQ('QD-1', 'CO-B');            // nothing uses it
$qd2 = $mkQ('QD-2', 'CO-B');            // a Pending deal uses it
$qd3 = $mkQ('QD-3', 'CO-A');            // private to Team A
$qd4 = $mkQ('QD-4', 'CO-B');            // only a Rejected deal used it
$mkDeal($bob, 'ZZ-QD-2', 'QD-2', 'Pending');
$mkDeal($bob, 'ZZ-QD-4', 'QD-4', 'Rejected');
$gone = static fn (int $id): bool => $value("SELECT removed_at FROM job_quotations WHERE id=$id") !== null;
$link = static fn (string $b, int $id): bool => str_contains($b, 'quotations/delete/' . $id . '"');
[, $b] = $get('QViewer', 'quotations');
ok(!str_contains($b, 'quotations/delete/'), 'without "delete quotations" there is no delete button');
[, $b] = $get('QAll', 'quotations');
ok(!str_contains($b, 'quotations/delete/'), 'seeing other teams\' quotations does not give it either');
[, $b] = $get('QDel', 'quotations');
ok($link($b, $qd1) && $link($b, $qd4) && !$link($b, $qd2) && !str_contains($b, 'QD-3'), 'with it: a button on a free quotation, none where a deal uses it, nothing on a private one');
[$c] = $post($people['QViewer'], "quotations/delete/$qd1", []);
ok($c === 403 && !$gone($qd1), 'a role without the permission is refused');
$get('QDel', "quotations/delete/$qd1");
ok(!$gone($qd1), 'opening the address without posting changes nothing');
$post($people['QDel'], "quotations/delete/$qd1", []);
ok($gone($qd1) && $value("SELECT deleted_at FROM job_quotations WHERE id=$qd1") !== null && (int) $value("SELECT deleted_by FROM job_quotations WHERE id=$qd1") === $people['QDel'], 'delete hides the quotation and records who and when');
ok((int) $value("SELECT COUNT(*) FROM audit_log WHERE action='QUOTATION_DELETED' AND record_id=$qd1") === 1, 'and writes the audit log');
[, $b] = $get('QDel', 'quotations');
ok(!str_contains($b, 'QD-1') && str_contains($b, 'QD-2'), 'it is gone from the list');
$post($people['QDel'], "quotations/delete/$qd2", []);
ok(!$gone($qd2), 'a quotation a deal uses cannot be deleted');
$post($people['QDel'], "quotations/delete/$qd3", []);
ok(!$gone($qd3), 'nor one private to another team that the person cannot see');
$post($people['QDel'], "quotations/delete/$qd4", []);
ok($gone($qd4), 'a quotation whose only deal was rejected can be');
$post($people['QDel'], "quotations/delete/$qd1", []);
ok((int) $value("SELECT COUNT(*) FROM audit_log WHERE action='QUOTATION_DELETED' AND record_id=$qd1") === 1, 'deleting twice does nothing more');
[$c] = $post($lena, "quotations/delete/$qd3", []);
ok($c === 403 && !$gone($qd3), 'a Lead who was not given the permission is refused, whatever else they may do');
echo "\n== The Roles screens ==\n";
$managerId = $role('Manager');
[$c, $b] = $request($admin, 'roles/create');
ok($c === 200 && $count('/name="perms\[\]"/', $b) === 37 && $count('/name="perms\[\]"[^>]*\bchecked\b/', $b) === 0, 'Add Role lists all 37 permissions, none ticked');
foreach (Role::MODULES as [$title]) { if (!str_contains($b, '<strong>' . $title . '</strong>')) { $c = 0; } }
ok($c === 200, 'grouped under all 10 modules');
[$c, $b] = $request($admin, "roles/view/$managerId");
ok($c === 200 && $count('/name="perms\[\]"[^>]*\bchecked\b/', $b) === count(Role::MANAGER) && $count('/name="perms\[\]"[^>]*\bdisabled\b/', $b) === 37, 'a built-in role can be looked at: its ticks, all locked');
[$c, $b] = $request($admin, "roles/create?from=$managerId");
ok($count('/name="perms\[\]"[^>]*\bchecked\b/', $b) === count(Role::MANAGER) && $count('/name="perms\[\]"[^>]*\bdisabled\b/', $b) === 0, 'Add Role can start from Manager: its ticks copied, all changeable');
[$c, $b] = $request($admin, 'roles/create?from=' . $role('Admin'));
ok($count('/name="perms\[\]"[^>]*\bchecked\b/', $b) === 37, 'or from Admin: everything ticked');
[$c, $b] = $request($admin, "roles/edit/$managerId");
ok(!str_contains($b, 'name="perms[]"'), 'a built-in role cannot be opened for editing');
$request($admin, 'roles/store', ['name' => 'Clerk', 'perms' => ['deals.approve', 'rules.edit']]);
ok((function () use ($value) { $a = json_decode((string) $value("SELECT permissions FROM roles WHERE name='Clerk'"), true)['allow'] ?? []; return $a === ['deals.view_all', 'deals.approve', 'rules.view', 'rules.payment_rates', 'rules.edit']; })(), 'Admin ticks "approve deals" and "edit rules": what they need is ticked too');
[$c, $b] = $request($admin, 'roles');
ok($c === 200 && str_contains($b, 'Clerk') && str_contains($b, '5 of 37 permissions') && str_contains($b, 'Deals 2/8') && str_contains($b, 'Incentive rules 3/5'), 'the list shows each role\'s permissions per module');

echo "\n== Migration 010 ==\n";
$mkRole('Old1', []);
$server->exec("UPDATE roles SET permissions='{\"allow\": [\"quotations.view\"]}' WHERE name='Old1'");
$mkRole('Old2', []);
$server->exec("UPDATE roles SET permissions='{\"allow\": [\"deals.view_own\"]}' WHERE name='Old2'");
$managerJson = (string) $value("SELECT permissions FROM roles WHERE name='Manager'");
$run('migrations/010_role_permissions_detail.sql');
$run('migrations/010_role_permissions_detail.sql');
ok(json_decode((string) $value("SELECT permissions FROM roles WHERE name='Old1'"), true)['allow'] === ['quotations.view', 'quotations.all_teams'], 'a role that could see quotations keeps seeing every company\'s, once, however often 010 runs');
ok(json_decode((string) $value("SELECT permissions FROM roles WHERE name='Old2'"), true)['allow'] === ['deals.view_own'] && (string) $value("SELECT permissions FROM roles WHERE name='Manager'") === $managerJson, 'other roles, built-in ones included, are untouched');

echo "\n== Every page, for every kind of role ==\n";
$paths = [];
foreach (array_keys(Role::PAGES) as $page) {
    [$slug, $act] = explode('/', $page);
    $paths[$page] = $act === 'index' ? $slug : "$slug/$act/999";
}
$extra = ['roles' => 'roles', 'roles/create' => 'roles/create', 'roles/view' => 'roles/view/1', 'roles/edit' => 'roles/edit/999', 'roles/store' => 'roles/store', 'roles/delete' => 'roles/delete/999'];
$kinds = ['Admin' => [$admin, null], 'Manager' => [$manager, Role::MANAGER], 'Agent' => [$annie, Role::AGENT]];
$mx = $mkRole('MX-none', []);
$kinds['MX-none'] = [$mkUser('Person MX-none', 'MX-none', 'mxnone'), []];
$mkRole('MX-all', $keys);
$kinds['MX-all'] = [$mkUser('Person MX-all', 'MX-all', 'mxall'), $keys];
foreach (Role::MODULES as $module => [$title, $modulePerms]) {
    $mkRole("MX-$module", array_keys($modulePerms));
    $kinds["MX-$module"] = [$mkUser("Person MX-$module", "MX-$module", "mx$module"), Role::clean(array_keys($modulePerms))];
}
$jobs = [];
foreach ($kinds as $label => [$user]) {
    foreach ($paths + $extra as $page => $path) { $jobs["$label|$page"] = [$user, $path, []]; }
    $jobs["$label|nonsense"] = [$user, 'nonsense/page', []];
}
$t0 = microtime(true);
$status = $parallel($jobs);
$bad = [];
foreach ($kinds as $label => [, $held]) {
    foreach ($paths + $extra as $page => $path) {
        $s = $status["$label|$page"];
        $allowed = $held === null ? true : (bool) array_intersect(Role::PAGES[$page] ?? [], $held);   // Admin opens everything
        if ($allowed && ($s === 403 || $s === 500 || $s === 0)) { $bad[] = "$label opens $page: $s"; }
        if (!$allowed && $s !== 403) { $bad[] = "$label must not open $page: $s"; }
    }
    if ($status["$label|nonsense"] !== 404) { $bad[] = "$label nonsense: " . $status["$label|nonsense"]; }
}
ok($bad === [], count($jobs) . ' requests (' . round(microtime(true) - $t0) . 's): a page is refused exactly when no permission for it is held', implode(' | ', array_slice($bad, 0, 12)));

$server->exec('DROP DATABASE ' . DB_NAME);
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
