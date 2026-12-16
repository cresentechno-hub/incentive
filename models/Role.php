<?php

/**
 * User roles and what each one may do.
 *
 * What a person may do is a list of permissions (MODULES below), checked everywhere with Auth::allows().
 *  - Admin always has every permission.
 *  - Manager and Agent are built in: their permissions are fixed here (MANAGER, AGENT) and cannot be changed.
 *  - Every other role is made by an Admin under Roles: the permissions ticked for it are stored in roles.permissions.
 * Creating and editing users and managing roles stay Admin-only: they could be used to hand out more access.
 */
class Role extends BaseModel
{
    protected static string $table = 'roles';

    public const BUILT_IN = ['Admin', 'Manager', 'Agent'];

    /** module => [title, [permission key => [label, what it lets the person do]]] */
    public const MODULES = [
        'dashboard' => ['Dashboard', [
            'dashboard.own'   => ['My dashboard', 'Own deals, earnings and trend for the month.'],
            'dashboard.all'   => ['Company dashboard', 'Totals for everyone, top agents, sales trend, recent deals and the audit log.'],
        ]],
        'deals' => ['Deals', [
            'deals.view_own'  => ['See own deals', 'The deals logged for this person.'],
            'deals.view_all'  => ["See everyone's deals", 'Every deal, with the agent filter.'],
            'deals.create'    => ['Log a deal', 'Log a new deal. It belongs to the person logging it, unless they may also choose the agent.'],
            'deals.assign'    => ['Choose the agent', 'Pick which agent a deal belongs to when logging or editing it.'],
            'deals.edit_own'  => ['Edit own deals', 'Change own deals until they are Approved; after that they are locked.'],
            'deals.edit_all'  => ['Edit any deal', 'Change any deal at any status, Approved and Paid included.'],
            'deals.approve'   => ['Approve / reject deals', 'Approve or reject a Pending deal.'],
            'deals.delete'    => ['Delete deals', 'Remove a deal permanently.'],
        ]],
        'quotations' => ['Quotations', [
            'quotations.view'         => ['See quotations', 'Open the Quotations page.'],
            'quotations.all_teams'    => ["See other teams' quotations", 'Also see quotations of companies that are private to other teams. Without it, only the person\'s own teams (and companies no team has claimed) show.'],
            'quotations.sync'         => ['Update now', 'Fetch the latest quotations from the Job Order system straight away.'],
            'quotations.payment_date' => ['Enter payment dates', 'Enter or clear the date a client paid. The payment-date incentive is worked out from it.'],
            'quotations.delete'       => ['Delete quotations', 'Remove a quotation from the list for good (the daily import does not bring it back). Not possible while a deal still uses it.'],
        ]],
        'review' => ['Manager Review', [
            'review.view'     => ['Open Manager Review', 'The list of deals waiting for review, and each deal\'s review page.'],
            'review.edit'     => ['Correct deals', 'Change the deal, its date, agent and notes, and set this deal\'s own payment-date %.'],
            'review.approve'  => ['Approve / reject', 'Save & Approve a deal and its payment incentive, or reject.'],
        ]],
        'rules' => ['Incentive rules', [
            'rules.view'          => ['See rules', 'The list of incentive rules.'],
            'rules.payment_rates' => ['Change payment-date %', 'Edit the two payment-date percentages (paid within / after the number of days).'],
            'rules.create'        => ['Add rules', 'Create a new rule.'],
            'rules.edit'          => ['Edit rules', 'Change any rule, plus the payment-date days and its on/off switch.'],
            'rules.delete'        => ['Delete rules', 'Remove a rule.'],
        ]],
        'calculate' => ['Calculate', [
            'calculate.run'   => ['Run calculation', 'Open Calculate and calculate the incentives of a period.'],
        ]],
        'ledger' => ['Incentive ledger', [
            'ledger.own'      => ['See own incentives', 'The incentive amounts earned by this person.'],
            'ledger.all'      => ["See everyone's incentives", 'Every agent\'s incentive amounts, with the agent filter.'],
            'ledger.approve'  => ['Approve / reject incentives', 'Approve or reject pending incentive amounts, in the Ledger and on Quotations.'],
        ]],
        'payouts' => ['Payouts', [
            'payouts.view'      => ['See payout batches', 'The batch list and each batch.'],
            'payouts.create'    => ['Create batches', 'Put approved incentives into a new payout batch.'],
            'payouts.complete'  => ['Mark a batch paid', 'Complete a draft batch: its incentives become Paid.'],
            'payouts.cancel'    => ['Cancel batches', 'Cancel a draft batch and free its incentives.'],
            'payouts.export'    => ['Export CSV', 'Download a batch as a CSV file.'],
        ]],
        'agents' => ['Users', [
            'agents.view'     => ['See users', 'The user list and each user\'s details, bank details included.'],
        ]],
        'teams' => ['Teams', [
            'teams.view'      => ['See teams', 'The team list and members.'],
            'teams.create'    => ['Add teams', 'Create a team.'],
            'teams.edit'      => ['Edit teams', 'Rename a team, change its manager and its private quotation companies.'],
            'teams.delete'    => ['Delete teams', 'Remove a team that has no members.'],
        ]],
    ];

    /** What an Admin alone can do, whatever is ticked: it could be used to hand out more access. */
    public const ADMIN_ONLY = [
        'Create and edit users (their role, status and password)',
        'Add, change and remove roles',
    ];

    /** The built-in Manager and Agent: fixed. */
    public const MANAGER = [
        'dashboard.all',
        'deals.view_all', 'deals.create', 'deals.assign', 'deals.edit_all', 'deals.approve',
        'quotations.view', 'quotations.all_teams', 'quotations.sync',
        'review.view', 'review.edit', 'review.approve',
        'rules.view', 'rules.payment_rates',
        'calculate.run',
        'ledger.all', 'ledger.approve',
        'payouts.view', 'payouts.create', 'payouts.export',
        'agents.view',
        'teams.view',
    ];
    public const AGENT = [
        'dashboard.own',
        'deals.view_own', 'deals.create', 'deals.edit_own',
        'quotations.view',
        'ledger.own',
    ];

    /** Ticking the key also ticks one of these (the first is added), because the page would otherwise be unreachable. */
    public const IMPLIES = [
        'deals.create'            => ['deals.view_own', 'deals.view_all'],
        'deals.edit_own'          => ['deals.view_own', 'deals.view_all'],
        'deals.edit_all'          => ['deals.view_all'],
        'deals.approve'           => ['deals.view_all'],
        'deals.delete'            => ['deals.view_own', 'deals.view_all'],
        'quotations.all_teams'    => ['quotations.view'],
        'quotations.sync'         => ['quotations.view'],
        'quotations.payment_date' => ['quotations.view'],
        'quotations.delete'       => ['quotations.view'],
        'review.edit'             => ['review.view'],
        'review.approve'          => ['review.view'],
        'rules.payment_rates'     => ['rules.view'],
        'rules.create'            => ['rules.view'],
        'rules.edit'              => ['rules.payment_rates'],
        'rules.delete'            => ['rules.view'],
        'ledger.approve'          => ['ledger.all'],
        'payouts.create'          => ['payouts.view'],
        'payouts.complete'        => ['payouts.view'],
        'payouts.cancel'          => ['payouts.view'],
        'payouts.export'          => ['payouts.view'],
        'teams.create'            => ['teams.view'],
        'teams.edit'              => ['teams.view'],
        'teams.delete'            => ['teams.view'],
    ];

    /**
     * Every page of the program: 'controller/action' => the permissions that open it (any one will do).
     * An empty list means Admin only. A page that is not listed here is closed to everyone but Admin,
     * so a page added later stays shut until it is listed. (Dashboard, Help and sign-in are open to everyone signed in.)
     */
    public const PAGES = [
        'deals/index'                   => ['deals.view_own', 'deals.view_all'],
        'deals/create'                  => ['deals.create'],
        'deals/store'                   => ['deals.create'],
        'deals/quotations'              => ['deals.create', 'deals.edit_own', 'deals.edit_all'],
        'deals/edit'                    => ['deals.edit_own', 'deals.edit_all'],
        'deals/update'                  => ['deals.edit_own', 'deals.edit_all'],
        'deals/approve'                 => ['deals.approve'],
        'deals/reject'                  => ['deals.approve'],
        'deals/delete'                  => ['deals.delete'],
        'quotations/index'              => ['quotations.view'],
        'quotations/paymentDate'        => ['quotations.payment_date'],
        'quotations/sync'               => ['quotations.sync'],
        'quotations/delete'             => ['quotations.delete'],
        'review/index'                  => ['review.view'],
        'review/open'                   => ['review.view'],
        'review/save'                   => ['review.edit'],
        'review/reject'                 => ['review.approve'],
        'incentives/index'              => ['rules.view'],
        'incentives/rules'              => ['rules.view'],
        'incentives/paymentRates'       => ['rules.payment_rates'],
        'incentives/createRule'         => ['rules.create'],
        'incentives/storeRule'          => ['rules.create'],
        'incentives/editRule'           => ['rules.edit'],
        'incentives/updateRule'         => ['rules.edit'],
        'incentives/deleteRule'         => ['rules.delete'],
        'incentives/calculate'          => ['calculate.run'],
        'incentives/process'            => ['calculate.run'],
        'incentives/ledger'             => ['ledger.own', 'ledger.all'],
        'incentives/approveIncentive'   => ['ledger.approve'],
        'incentives/rejectIncentive'    => ['ledger.approve'],
        'payouts/index'                 => ['payouts.view'],
        'payouts/view'                  => ['payouts.view'],
        'payouts/create'                => ['payouts.create'],
        'payouts/store'                 => ['payouts.create'],
        'payouts/complete'              => ['payouts.complete'],
        'payouts/cancel'                => ['payouts.cancel'],
        'payouts/export'                => ['payouts.export'],
        'agents/index'                  => ['agents.view'],
        'agents/view'                   => ['agents.view'],
        'agents/create'                 => [],
        'agents/store'                  => [],
        'agents/edit'                   => [],
        'agents/updateAgent'            => [],
        'teams/index'                   => ['teams.view'],
        'teams/create'                  => ['teams.create'],
        'teams/store'                   => ['teams.create'],
        'teams/edit'                    => ['teams.edit'],
        'teams/update'                  => ['teams.edit'],
        'teams/delete'                  => ['teams.delete'],
    ];

    /** Pages every signed-in person may open. */
    public const OPEN_PAGES = ['dashboard/index', 'help/index', 'logout/logout', 'login/login', 'login/index'];

    /** @return string[] every permission key */
    public static function keys(): array
    {
        $keys = [];
        foreach (self::MODULES as [, $perms]) {
            array_push($keys, ...array_keys($perms));
        }
        return $keys;
    }

    /** label and help of one permission */
    public static function label(string $key): array
    {
        foreach (self::MODULES as [, $perms]) {
            if (isset($perms[$key])) {
                return $perms[$key];
            }
        }
        return [$key, ''];
    }

    /** The permissions a role has: fixed for the built-in roles, the stored ticks for any other. */
    public static function permissionsOf(string $name, ?string $json): array
    {
        return match ($name) {
            'Admin'   => self::keys(),
            'Manager' => self::MANAGER,
            'Agent'   => self::AGENT,
            default   => self::allowed($json),
        };
    }

    /** Does a person in this role (Admin ones are not asked) hold at least one of these permissions? */
    public static function pageAllowed(string $page): bool
    {
        if (in_array($page, self::OPEN_PAGES, true)) {
            return true;
        }
        foreach (self::PAGES[$page] ?? [] as $permission) {
            if (Auth::allows($permission)) {
                return true;
            }
        }
        return false;
    }

    /** The roles module needs migration 009; until it is imported the page only says so. */
    public static function available(): bool
    {
        try {
            return Database::fetch("SHOW COLUMNS FROM `roles` LIKE 'is_system'") !== null;
        } catch (Throwable) {
            return false;
        }
    }

    public static function isBuiltIn(array $role): bool
    {
        return in_array($role['name'], self::BUILT_IN, true);
    }

    public static function listing(): array
    {
        $rows = Database::fetchAll(
            'SELECT r.*, (SELECT COUNT(*) FROM users u WHERE u.role_id = r.id) AS users FROM roles r ORDER BY r.id'
        );
        foreach ($rows as &$r) {
            $r['allow'] = self::permissionsOf($r['name'], $r['permissions'] ?? null);
        }
        return $rows;
    }

    /** @return string[] the permission keys stored in a role's JSON, known ones only */
    public static function allowed(?string $json): array
    {
        $data = json_decode((string) $json, true);
        $list = is_array($data) && is_array($data['allow'] ?? null) ? $data['allow'] : [];
        return array_values(array_intersect(self::keys(), array_map('strval', $list)));
    }

    /** The ticked boxes that exist, plus what they need (see IMPLIES). In catalogue order. */
    public static function clean(mixed $posted): array
    {
        $keys = array_values(array_intersect(self::keys(), is_array($posted) ? array_map('strval', $posted) : []));
        do {
            $before = count($keys);
            foreach ($keys as $key) {
                $needs = self::IMPLIES[$key] ?? [];
                if ($needs && !array_intersect($needs, $keys)) {
                    $keys[] = $needs[0];
                }
            }
        } while (count($keys) !== $before);
        return array_values(array_intersect(self::keys(), $keys));
    }

    /** What clean() added on top of what was ticked, as labels, for the "also ticked" message. */
    public static function added(array $posted, array $cleaned): array
    {
        $ticked = array_map('strval', $posted);
        return array_map(static fn (string $k): string => self::label($k)[0], array_values(array_diff($cleaned, $ticked)));
    }

    public static function encode(array $keys): string
    {
        return json_encode(['allow' => array_values($keys)]);
    }

    public static function nameError(string $name, int $exceptId): ?string
    {
        if (mb_strlen($name) < 2 || mb_strlen($name) > 50) {
            return 'Role name must be 2-50 characters.';
        }
        if (!preg_match('/^[\p{L}\p{N}][\p{L}\p{N} .&()\/\-]*$/u', $name)) {
            return 'Use letters, numbers, spaces and . & ( ) / - in the role name.';
        }
        // compared the way the database compares (not case or accent sensitive), so it can never hit the unique index
        if (Database::fetch('SELECT id FROM roles WHERE name = ? AND id <> ? LIMIT 1', [$name, $exceptId])) {
            return 'There is already a role with that name.';
        }
        return null;
    }

    public static function userCount(int $id): int
    {
        return (int) (Database::fetch('SELECT COUNT(*) AS n FROM users WHERE role_id = ?', [$id])['n'] ?? 0);
    }
}
