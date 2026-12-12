<?php

class Team extends BaseModel
{
    protected static string $table = 'teams';

    /** Every team with its manager and member names. */
    public static function getAllWithMembers(): array
    {
        $teams = Database::fetchAll(
            'SELECT t.*, m.name AS manager_name FROM teams t LEFT JOIN users m ON m.id = t.manager_id ORDER BY t.name'
        );
        $members = [];
        foreach (Database::fetchAll('SELECT team_id, name, status FROM users WHERE team_id IS NOT NULL ORDER BY name') as $u) {
            $members[(int)$u['team_id']][] = $u;
        }
        foreach ($teams as &$t) {
            $t['members'] = $members[(int)$t['id']] ?? [];
        }
        unset($t);
        return $teams;
    }

    public static function nameTaken(string $name, int $exceptId = 0): bool
    {
        return Database::fetch('SELECT id FROM teams WHERE name = ? AND id <> ? LIMIT 1', [$name, $exceptId]) !== null;
    }

    /** Active Admins and Managers, who can be named as a team's manager. */
    public static function possibleManagers(): array
    {
        return Database::fetchAll(
            "SELECT u.id, u.name, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id
             WHERE r.name IN ('Admin','Manager') AND u.status = 'active' ORDER BY u.name"
        );
    }
}
