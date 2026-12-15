<?php
/**
 * Roles module and limited roles, through the real router.
 *   php tests/test-roles.php
 * Uses a throw-away database (incentive_roles_test); the incentive_system database is never touched.
 */
if (PHP_SAPI !== 'cli') { exit; }
define('MAIL_DRIVER', 'log');
define('STORAGE_PATH', sys_get_temp_dir() . '/incentive-tests');
@mkdir(STORAGE_PATH, 0700, true);

const DB_NAME = 'incentive_roles_test';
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
$today = (string) $value('SELECT CURDATE()');          // the app judges dates by the database clock
$day = static fn (int $ago) => date('Y-m-d', strtotime("$today -$ago days"));
$q1 = $add('job_quotations', ['company' => 'CST', 'quotation_no' => 'Q-ONE', 'client_name' => 'Client One', 'quotation_value' => 10000, 'created_date' => $day(10), 'first_seen_at' => date('Y-m-d H:i:s'), 'synced_at' => date('Y-m-d H:i:s')]);
$payDate = static fn () => $value("SELECT payment_date FROM job_quotations WHERE id=$q1");
$roleCount = static fn () => (int) $value('SELECT COUNT(*) FROM roles');
$perms = static fn (string $name) => json_decode((string) $value("SELECT permissions FROM roles WHERE name='$name'"), true)['allow'] ?? null;

echo "== Upgrade from the database that has the Finance role ==\n";
$server->exec("ALTER TABLE roles MODIFY name ENUM('Admin','Manager','Agent','Finance') NOT NULL, DROP COLUMN description, DROP COLUMN is_system");
$server->exec("UPDATE roles SET permissions='{\"quotations\": [\"read\",\"payment_date\"]}' WHERE name='Finance'");
[$c, $b] = $request($admin, 'roles');
ok($c === 200 && str_contains($b, '009_roles_module.sql') && !str_contains($b, 'Add Role'), 'before 009 the page only says to import it', (string) $c);
$before = $roleCount();
$request($admin, 'roles/store', ['name' => 'Early', 'perms' => ['quotations.view']]);
ok($roleCount() === $before, 'and nothing can be added yet');
$run('migrations/008_finance_role.sql');
ok($roleCount() === $before, '008 changes nothing when it is already in');
$run('migrations/009_roles_module.sql');
$run('migrations/009_roles_module.sql');
$type = (string) $value("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='roles' AND COLUMN_NAME='name'");
ok($type === 'varchar', '009 turns the role name into free text and is safe to run twice', $type);
ok((int) $value("SELECT SUM(is_system) FROM roles WHERE name IN ('Admin','Manager','Agent')") === 3 && (int) $value("SELECT is_system FROM roles WHERE name='Finance'") === 0, 'Admin, Manager and Agent are built in; Finance is not');
ok($perms('Finance') === ['quotations.view', 'quotations.payment_date'], 'Finance keeps its access in the new format', json_encode($perms('Finance')));
ok(str_contains((string) $value("SELECT description FROM roles WHERE name='Admin'"), 'Full access'), 'the built-in roles get a description');

echo "\n== Only Admin manages roles ==\n";
$count = $roleCount();
$bad = [];
foreach (['a Manager' => $manager, 'an Agent' => $annie, 'a Finance user' => $finance] as $who => $user) {
    foreach (['roles', 'roles/create', 'roles/edit/' . $role('Finance')] as $path) {
        [$c] = $request($user, $path);
        if ($c !== 403) { $bad[] = "$who $path:$c"; }
    }
    foreach (['roles/store' => ['name' => 'Sneaky', 'perms' => ['quotations.view']], 'roles/update/' . $role('Finance') => ['name' => 'Sneaky'], 'roles/delete/' . $role('Finance') => []] as $path => $data) {
        [$c] = $request($user, $path, $data);
        if ($c !== 403) { $bad[] = "$who $path:$c"; }
    }
}
ok($bad === [] && $roleCount() === $count && (string) $value("SELECT name FROM roles WHERE id=" . $role('Finance')) === 'Finance', 'Manager, Agent and Finance get 403 and change nothing', implode(' ', $bad));
[$c, $b] = $request($admin, 'roles');
ok($c === 200 && str_contains($b, 'Finance') && str_contains($b, 'Built in') && str_contains($b, 'Add Role'), 'Admin sees the list');
[$c, $b] = $request($admin, 'roles/create');
ok($c === 200 && str_contains($b, 'name="perms[]"') && str_contains($b, 'Enter payment dates'), 'and the add form');
[, $b] = $request($admin, 'quotations');
ok(str_contains($b, '/roles"'), 'the Roles link is in the Admin menu');
[, $b] = $request($manager, 'quotations');
ok(!str_contains($b, '/roles"'), 'and not in a Manager menu');

echo "\n== Adding roles ==\n";
$request($admin, 'roles/store', ['name' => '  Auditor  ', 'description' => 'Looks only', 'perms' => ['quotations.view', 'bogus.key']]);
ok($perms('Auditor') === ['quotations.view'] && (int) $value("SELECT is_system FROM roles WHERE name='Auditor'") === 0, 'Admin adds a role; unknown permission keys are dropped');
ok((string) $value("SELECT description FROM roles WHERE name='Auditor'") === 'Looks only', 'with its description');
$request($admin, 'roles/store', ['name' => 'Cashier', 'perms' => ['quotations.payment_date']]);
ok($perms('Cashier') === ['quotations.view', 'quotations.payment_date'], 'entering payment dates brings "see quotations" with it', json_encode($perms('Cashier')));
$request($admin, 'roles/store', ['name' => 'Nobody']);
ok($perms('Nobody') === [], 'a role can have no access at all');
$count = $roleCount();
foreach (['auditor', 'AUDITOR', 'Admin', 'agent', 'X', str_repeat('a', 51), '<b>Bold</b>', '-dash', ''] as $name) {
    $request($admin, 'roles/store', ['name' => $name, 'perms' => ['quotations.view']]);
}
ok($roleCount() === $count, 'duplicate, built-in, too short, too long and odd names are refused');
[, $b] = $request($admin, 'roles/store', ['name' => 'Auditor']);
ok(str_contains($b, 'already a role'), 'with a message');
ok((int) $value("SELECT COUNT(*) FROM audit_log WHERE action='ROLE_CREATED'") === 3, 'each new role is in the audit log');

echo "\n== What a limited role can and cannot do ==\n";
$aud = $mkUser('Auditor Al', 'Auditor', 'al');
$cash = $mkUser('Cashier Cy', 'Cashier', 'cy');
$none = $mkUser('Nobody Ned', 'Nobody', 'ned');
[$c, $b] = $request($aud, 'quotations');
ok($c === 200 && str_contains($b, 'Q-ONE') && !str_contains($b, 'name="payment_date"'), 'a "see quotations" role sees them without a payment-date box', (string) $c);
[$c] = $request($aud, "quotations/paymentDate/$q1", ['payment_date' => $day(2)]);
ok($c === 403 && $payDate() === null, 'and cannot enter a payment date', (string) $c);
[$c, $b] = $request($cash, 'quotations');
ok($c === 200 && str_contains($b, 'name="payment_date"'), 'the "enter payment dates" role gets the box');
$request($cash, "quotations/paymentDate/$q1", ['payment_date' => $day(2)]);
ok($payDate() === $day(2), 'and can save a date');
$request($cash, "quotations/paymentDate/$q1", ['payment_date' => '']);
ok($payDate() === null, 'or clear it');
$request($manager, "quotations/paymentDate/$q1", ['payment_date' => $day(2)]);
ok($payDate() === null, 'a Manager still cannot');
$request($admin, "quotations/paymentDate/$q1", ['payment_date' => $day(2)]);
ok($payDate() === $day(2), 'Admin still can');
[$c, $b] = $request($manager, 'quotations');
ok(str_contains($b, date('d M Y', strtotime($day(2)))) && !str_contains($b, 'name="payment_date"'), 'a Manager sees the date but has no box');

$closed = ['deals', 'deals/create', 'deals/edit/1', 'deals/quotations?q=x', 'incentives', 'incentives/ledger', 'incentives/rules', 'incentives/calculate', 'agents', 'agents/create', 'teams', 'review', 'payouts', 'roles', 'roles/create', 'quotations/sync', 'nonsense/page'];
foreach (['Auditor' => $aud, 'Cashier' => $cash, 'Nobody' => $none] as $label => $user) {
    $bad = [];
    foreach ($closed as $path) {
        [$c] = $request($user, $path);
        if ($c !== 403 && $c !== 404) { $bad[] = "$path:$c"; }
    }
    foreach (['deals/store' => ['client_name' => 'x', 'deal_value' => '1'], 'deals/approve/1' => [], 'deals/delete/1' => [], 'incentives/process' => ['period' => date('Y-m')], 'payouts/store' => [], 'agents/store' => [], 'roles/store' => ['name' => 'Zed'], 'review/save/1' => []] as $path => $data) {
        [$c] = $request($user, $path, $data);
        if ($c !== 403) { $bad[] = "POST $path:$c"; }
    }
    ok($bad === [], "$label: every other page and action is refused", implode(' ', $bad));
}
foreach (['Auditor' => $aud, 'Cashier' => $cash, 'Nobody' => $none] as $label => $user) {
    [$c] = $request($user, 'help');
    [$c2] = $request($user, 'dashboard');
    ok($c === 200 && $c2 !== 403, "$label can read Help and is sent on from the dashboard", "$c $c2");
}
[$c] = $request($none, 'quotations');
ok($c === 403, 'a role with nothing ticked cannot open Quotations');
[, $b] = $request($cash, 'quotations');
$links = [];
foreach (['incentives/ledger', 'agents', 'deals', 'payouts', 'review', 'incentives/rules', 'teams', 'roles'] as $link) {
    if (preg_match('#href="[^"]*/' . preg_quote($link, '#') . '"#', $b)) { $links[] = $link; }
}
ok($links === [], 'the menu shows none of the closed pages', implode(' ', $links));
ok(!str_contains($b, 'Log deal') && !str_contains($b, 'Payment incentive:'), 'and no deals or incentives on Quotations');

echo "\n== Changing a role ==\n";
$request($admin, 'roles/update/' . $role('Auditor'), ['name' => 'Auditor', 'description' => 'Looks only', 'perms' => ['quotations.view', 'quotations.payment_date']]);
$request($aud, "quotations/paymentDate/$q1", ['payment_date' => $day(3)]);
ok($payDate() === $day(3), 'ticking "enter payment dates" applies at once to the people who have the role');
$request($admin, 'roles/update/' . $role('Auditor'), ['name' => 'Auditor', 'perms' => []]);
[$c1] = $request($aud, 'quotations');
[$c2] = $request($aud, "quotations/paymentDate/$q1", ['payment_date' => $day(4)]);
ok($c1 === 403 && $c2 === 403 && $payDate() === $day(3), 'and unticking everything closes it at once', "$c1 $c2");
$request($admin, 'roles/update/' . $role('Auditor'), ['name' => 'Reviewer', 'perms' => ['quotations.view']]);
[$c] = $request($aud, 'quotations');
ok($c === 200 && (string) $value("SELECT name FROM roles WHERE id=" . $role('Reviewer')) === 'Reviewer', 'a role can be renamed and its people keep their access');
ok($value("SELECT description FROM roles WHERE name='Reviewer'") === null, 'an emptied description is stored as empty');
$request($admin, 'roles/update/' . $role('Reviewer'), ['name' => 'cashier', 'perms' => ['quotations.view']]);
ok((string) $value("SELECT name FROM roles WHERE id=" . $role('Reviewer')) === 'Reviewer', 'renaming onto another role is refused');
[$c, $b] = $request($admin, 'roles/edit/' . $role('Reviewer'));
ok($c === 200 && str_contains($b, 'value="Reviewer"') && preg_match('/id="perm_quotations_view"[^>]*checked/', $b) === 1 && preg_match('/id="perm_quotations_payment_date"[^>]*checked/', $b) !== 1, 'the edit form shows what is ticked');
foreach (['Admin', 'Manager', 'Agent'] as $built) {
    $id = $role($built);
    $request($admin, "roles/update/$id", ['name' => 'Hacked', 'perms' => ['quotations.view']]);
    $request($admin, "roles/delete/$id", []);
    [$c] = $request($admin, "roles/edit/$id");
    ok((string) $value("SELECT name FROM roles WHERE id=$id") === $built && $c !== 200, "$built cannot be changed, opened for editing or removed");
}

echo "\n== Giving a role to a user ==\n";
$request($admin, 'agents/store', ['role_id' => $role('Cashier'), 'name' => 'Cashier Gia', 'email' => 'gia@example.test', 'username' => 'gia', 'password' => 'Passw0rd!x']);
ok((string) $value("SELECT r.name FROM users u JOIN roles r ON r.id=u.role_id WHERE u.username='gia'") === 'Cashier', 'Admin gives the new role to a new user');
[, $b] = $request($admin, 'agents');
ok(str_contains($b, 'Cashier Gia') && str_contains($b, 'Cashier'), 'and the user list shows it');
[, $b] = $request($admin, 'agents/create');
ok(str_contains($b, 'Cashier') && str_contains($b, 'Reviewer'), 'the role is in the user form drop-down');

echo "\n== Removing a role ==\n";
$count = $roleCount();
$request($admin, 'roles/delete/' . $role('Reviewer'), []);
ok($roleCount() === $count && (string) $value("SELECT name FROM roles WHERE id=" . $role('Reviewer')) === 'Reviewer', 'a role that still has a user is not removed');
$request($admin, 'roles/delete/' . $role('Nobody'), []);
$server->exec("DELETE FROM users WHERE id=$none");
ok($roleCount() === $count && (int) $value("SELECT COUNT(*) FROM roles WHERE name='Nobody'") === 1, 'a role with a user is kept (the user was only removed afterwards)');
$request($admin, 'roles/delete/' . $role('Nobody'), []);
ok($roleCount() === $count - 1 && (int) $value("SELECT COUNT(*) FROM roles WHERE name='Nobody'") === 0, 'a role with no users is removed');
$server->exec("UPDATE users SET role_id=" . $role('Agent') . " WHERE id=$aud");
$request($admin, 'roles/delete/' . $role('Reviewer'), []);
ok((int) $value("SELECT COUNT(*) FROM roles WHERE name='Reviewer'") === 0, 'after its user is given another role it can go');
ok((int) $value("SELECT COUNT(*) FROM audit_log WHERE action='ROLE_UPDATED'") >= 3 && (int) $value("SELECT COUNT(*) FROM audit_log WHERE action='ROLE_DELETED'") === 2, 'updates and removals are in the audit log');
$server->exec("UPDATE users SET role_id=" . $role('Agent') . " WHERE id=$finance");
$request($admin, 'roles/delete/' . $role('Finance'), []);
ok((int) $value("SELECT COUNT(*) FROM roles WHERE name='Finance'") === 0, 'Finance is an ordinary role and can be removed too');
$run('migrations/008_finance_role.sql');
$run('migrations/009_roles_module.sql');
ok((int) $value("SELECT COUNT(*) FROM roles WHERE name='Finance'") === 0, 'importing 008 or 009 again does not bring a removed role back');

$server->exec('DROP DATABASE ' . DB_NAME);
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
