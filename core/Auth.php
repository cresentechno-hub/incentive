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
    /** Any role that is not Admin, Manager or Agent: it can open only what its permissions allow. */
    public static function isLimited(): bool
    {
        $role = self::role();
        return $role !== '' && !in_array($role, Role::BUILT_IN, true);
    }

    /**
     * A feature permission such as 'quotations.payment_date'. Admin has them all; Manager and Agent have none of
     * these (their access is built in); a limited role has what Admin ticked for it under Roles.
     */
    public static function allows(string $permission): bool
    {
        if (self::isAdmin()) {
            return true;
        }
        if (!self::isLimited()) {
            return false;
        }
        return in_array($permission, Role::allowed(self::user()['role_permissions'] ?? null), true);
    }

    /** The only pages a limited role may open: the sign-in pages, Help, and what its permissions give. */
    public static function limitedPages(): array
    {
        $pages = ['dashboard/index', 'help/index', 'logout/logout', 'login/login', 'login/index'];
        if (self::allows('quotations.view') || self::allows('quotations.payment_date')) {
            $pages[] = 'quotations/index';
        }
        if (self::allows('quotations.payment_date')) {
            $pages[] = 'quotations/paymentDate';
        }
        return $pages;
    }

    public static function can(string ...$roles): bool
    {
        return in_array(self::role(), $roles, true);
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
     * Require authentication and optionally enforce allowed roles.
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

    /** Require a feature permission (see allows()). Exits with 403 on failure. */
    public static function requirePermission(string $permission): void
    {
        if (!self::check()) {
            redirect('login');
        }
        if (!self::allows($permission)) {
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
