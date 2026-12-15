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
    public static function isFinance(): bool { return self::is('Finance'); }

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
            http_response_code(403);
            render('errors/403');
            exit;
        }
    }
}
