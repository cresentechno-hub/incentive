<?php

class Team extends BaseModel
{
    protected static string $table = 'teams';

    /** False until migration 004 is imported; team membership is then simply not shown. */
    public static function available(): bool
    {
        static $ok = null;
        if ($ok === null) {
            $ok = Database::fetch("SHOW TABLES LIKE 'user_teams'") !== null;
        }
        return $ok;
    }

    /** @return int[] the teams this user is in */
    public static function idsForUser(int $userId): array
    {
        if (!self::available()) {
            return [];
        }
        return array_map('intval', array_column(Database::fetchAll('SELECT team_id FROM user_teams WHERE user_id = ?', [$userId]), 'team_id'));
    }

    /** @return array<int, string> user id => "Chong, Tom" */
    public static function namesByUser(): array
    {
        if (!self::available()) {
            return [];
        }
        $rows = Database::fetchAll(
            "SELECT ut.user_id, GROUP_CONCAT(t.name ORDER BY t.name SEPARATOR ', ') AS names
             FROM user_teams ut JOIN teams t ON t.id = ut.team_id GROUP BY ut.user_id"
        );
        return array_column($rows, 'names', 'user_id');
    }

    /** Replaces the user's teams. @param int[] $teamIds */
    public static function setForUser(int $userId, array $teamIds): void
    {
        if (!self::available()) {
            return;
        }
        Database::beginTransaction();
        try {
            Database::query('DELETE FROM user_teams WHERE user_id = ?', [$userId]);
            foreach ($teamIds as $teamId) {
                Database::query('INSERT INTO user_teams (user_id, team_id) VALUES (?, ?)', [$userId, $teamId]);
            }
            Database::commit();
        } catch (Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    public static function hasMembers(int $teamId): bool
    {
        return self::available() && Database::fetch('SELECT user_id FROM user_teams WHERE team_id = ? LIMIT 1', [$teamId]) !== null;
    }

    /** Every team with its manager and member names. */
    public static function getAllWithMembers(): array
    {
        $teams = Database::fetchAll(
            'SELECT t.*, m.name AS manager_name FROM teams t LEFT JOIN users m ON m.id = t.manager_id ORDER BY t.name'
        );
        $members = [];
        $rows = self::available() ? Database::fetchAll(
            'SELECT ut.team_id, u.name, u.status FROM user_teams ut JOIN users u ON u.id = ut.user_id ORDER BY u.name'
        ) : [];
        foreach ($rows as $u) {
            $members[(int)$u['team_id']][] = $u;
        }
        foreach ($teams as &$t) {
            $t['members'] = $members[(int)$t['id']] ?? [];
            $t['companies'] = QuotationAccess::forTeam((int)$t['id']);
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
