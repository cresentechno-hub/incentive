<?php

/**
 * User roles. Admin, Manager and Agent are built in: what they may do is fixed in the program.
 * Every other role is a "limited" role: it can open only the pages its permissions allow (see Auth::limitedPages()).
 */
class Role extends BaseModel
{
    protected static string $table = 'roles';

    public const BUILT_IN = ['Admin', 'Manager', 'Agent'];

    /** permission key => [label, what it lets the person do] */
    public const PERMISSIONS = [
        'quotations.view'         => ['See quotations', 'Open the Quotations page and see every quotation. Deals, agents and incentive amounts stay hidden.'],
        'quotations.payment_date' => ['Enter payment dates', 'Enter or clear the date a client paid on a quotation. The payment-date incentive is worked out from it.'],
    ];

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
            $r['allow'] = self::allowed($r['permissions'] ?? null);
        }
        return $rows;
    }

    /** @return string[] the permission keys stored in a role's JSON, known ones only */
    public static function allowed(?string $json): array
    {
        $data = json_decode((string) $json, true);
        $list = is_array($data) && is_array($data['allow'] ?? null) ? $data['allow'] : [];
        return array_values(array_intersect(array_keys(self::PERMISSIONS), array_map('strval', $list)));
    }

    /** The ticked boxes that exist. Entering payment dates needs seeing the quotations, so that is added. */
    public static function clean(mixed $posted): array
    {
        $keys = array_values(array_intersect(array_keys(self::PERMISSIONS), is_array($posted) ? array_map('strval', $posted) : []));
        if (in_array('quotations.payment_date', $keys, true) && !in_array('quotations.view', $keys, true)) {
            array_unshift($keys, 'quotations.view');
        }
        return $keys;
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
