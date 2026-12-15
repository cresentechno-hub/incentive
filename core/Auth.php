<?php

class Auth
{
    /** User id already re-checked against the database during this request. */
    private static ?int $verified = null;

    /**
     * Signed in AND the account is still active. The role is re-read from the database on every request, so a role
     * change, deactivation or deletion applies at once - not only after the person next signs in.
     */
    public static function check(): bool
    {
        $id = Session::get('user_id');
        if ($id === null) {
            return false;
        }
        if (self::$verified !== (int)$id) {
            $user = User::findWithRole((int)$id);
            if (!$user || $user['status'] !== 'active') {
                self::logout();
                return false;
            }
            unset($user['password_hash']);
            Session::set('user_role', $user['role_name']);
            Session::set('user', $user);
            self::$verified = (int)$id;
        }
        return true;
    }

    public static function user(): ?array
    {
        return Session::get('user');
    }

    public static function id(): ?int
    {
        return Session::get('user_id');
    }

    public static function role(): string
    {
        return Session::get('user_role', '');
    }

    public static function is(string $role): bool
    {
        return self::role() === $role;
    }

    public static function isAdmin(): bool   { return self::is('Admin'); }
    public static function isManager(): bool { return self::is('Manager'); }
    public static function isAgent(): bool   { return self::is('Agent'); }

    /** Is the person in one of these roles (by name)? Prefer allows(): what a person may do is a permission, not a name. */
    public static function can(string ...$roles): bool
    {
        return in_array(self::role(), $roles, true);
    }

    /**
     * May the person do this (a key of Role::MODULES, e.g. 'deals.approve')? Admin may do everything; Manager and Agent
     * have the fixed sets in Role; any other role has what an Admin ticked for it under Roles.
     */
    public static function allows(string $permission): bool
    {
        if (self::isAdmin()) {
            return true;
        }
        $role = self::role();
        if ($role === '') {
            return false;
        }
        return in_array($permission, Role::permissionsOf($role, self::user()['role_permissions'] ?? null), true);
    }

    /** Does the person hold at least one of these? */
    public static function allowsAny(string ...$permissions): bool
    {
        foreach ($permissions as $permission) {
            if (self::allows($permission)) {
                return true;
            }
        }
        return false;
    }

    /** Where to send a person who has no dashboard: the first page they may open. */
    public static function firstPage(): string
    {
        foreach ([
            'deals' => ['deals.view_own', 'deals.view_all'], 'quotations' => ['quotations.view'],
            'incentives/ledger' => ['ledger.own', 'ledger.all'], 'review' => ['review.view'],
            'incentives/rules' => ['rules.view'], 'incentives/calculate' => ['calculate.run'],
            'payouts' => ['payouts.view'], 'agents' => ['agents.view'], 'teams' => ['teams.view'],
        ] as $page => $permissions) {
            if (self::allowsAny(...$permissions)) {
                return $page;
            }
        }
        return 'help';
    }

    public static function login(array $user): void
    {
        Session::regenerate();
        Session::set('user_id',   (int)$user['id']);
        Session::set('user_role', $user['role_name']);
        Session::set('user',      $user);
    }

    public static function logout(): void
    {
        Session::destroy();
        session_start();
    }

    /**
     * Require authentication and optionally enforce allowed roles (by name; prefer requirePermission()).
     * Exits on failure.
     */
    public static function require(string ...$roles): void
    {
        if (!self::check()) {
            redirect('login');
        }

        if (!empty($roles) && !self::can(...$roles)) {
            self::deny();
        }
    }

    /** Require signed in AND at least one of these permissions. Exits with 403 on failure. */
    public static function requirePermission(string ...$permissions): void
    {
        if (!self::check()) {
            redirect('login');
        }
        if (!self::allowsAny(...$permissions)) {
            self::deny();
        }
    }

    private static function deny(): never
    {
        http_response_code(403);
        render('errors/403');
        exit;
    }
}
