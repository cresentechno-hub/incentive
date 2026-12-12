<?php

/** Teams: Admin and Manager can look; only Admin can add, edit or delete. */
class TeamController
{
    public function index(mixed $id = null): void
    {
        Auth::require('Admin', 'Manager');
        $teams = Team::getAllWithMembers();
        render('teams/index', compact('teams'));
    }

    public function create(mixed $id = null): void
    {
        Auth::require('Admin');
        $this->form(null);
    }

    public function store(mixed $id = null): void
    {
        Auth::require('Admin');
        Security::requireCsrf();

        [$data, $errors] = $this->input(0);
        if ($errors) {
            $this->form($data, $errors);
            return;
        }
        $teamId = Team::insert($data);
        AuditLog::record('TEAM_CREATED', 'teams', $teamId, [], $data);
        Session::flash('success', 'Team created.');
        redirect('teams');
    }

    public function edit(mixed $id = null): void
    {
        Auth::require('Admin');
        $team = Team::find((int)$id);
        if (!$team) { redirect('teams'); }
        $this->form($team);
    }

    public function update(mixed $id = null): void
    {
        Auth::require('Admin');
        Security::requireCsrf();

        $team = Team::find((int)$id);
        if (!$team) { redirect('teams'); }

        [$data, $errors] = $this->input((int)$id);
        if ($errors) {
            $this->form(['id' => $team['id']] + $data, $errors);
            return;
        }
        Team::update((int)$id, $data);
        AuditLog::record('TEAM_UPDATED', 'teams', (int)$id, $team, $data);
        Session::flash('success', 'Team updated.');
        redirect('teams');
    }

    public function delete(mixed $id = null): void
    {
        Auth::require('Admin');
        Security::requireCsrf();

        $team = Team::find((int)$id);
        if ($team) {
            if (Database::fetch('SELECT id FROM users WHERE team_id = ? LIMIT 1', [(int)$id])) {
                Session::flash('warning', 'That team still has members. Move them to another team first.');
            } else {
                Team::delete((int)$id);
                AuditLog::record('TEAM_DELETED', 'teams', (int)$id, $team);
                Session::flash('success', 'Team deleted.');
            }
        }
        redirect('teams');
    }

    private function form(?array $team, array $errors = []): void
    {
        render('teams/form', ['team' => $team, 'managers' => Team::possibleManagers(), 'errors' => $errors]);
    }

    /** @return array{0: array{name: string, manager_id: ?int}, 1: string[]} */
    private function input(int $exceptId): array
    {
        $name = Security::sanitize($_POST['name'] ?? '');
        $managerId = Security::int($_POST['manager_id'] ?? 0);
        $errors = [];

        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $errors[] = 'Team name must be 2-100 characters.';
        } elseif (Team::nameTaken($name, $exceptId)) {
            $errors[] = 'There is already a team with that name.';
        }
        if ($managerId && !in_array($managerId, array_map('intval', array_column(Team::possibleManagers(), 'id')), true)) {
            $errors[] = 'Choose an active Admin or Manager as team manager.';
        }
        return [['name' => $name, 'manager_id' => $managerId ?: null], $errors];
    }
}
