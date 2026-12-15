<?php

class AgentController
{
    public function index(mixed $id = null): void
    {
        Auth::requirePermission('agents.view');
        $agents = User::getAllWithRoles();
        $period = Security::sanitize($_GET['period'] ?? currentPeriod());
        $teamNames = Team::namesByUser();
        render('agents/index', compact('agents', 'period', 'teamNames'));
    }

    public function view(mixed $id = null): void
    {
        Auth::requirePermission('agents.view');
        $agent   = User::findWithRole((int)$id);
        if (!$agent) { redirect('agents'); }

        $period  = Security::sanitize($_GET['period'] ?? currentPeriod());
        $summary = User::getAgentSummary((int)$id, $period);
        $deals   = Deal::getAgentDeals((int)$id, ['period' => $period]);
        $ledger  = AgentIncentive::getLedger(['agent_id' => (int)$id, 'period' => $period]);

        render('agents/view', compact('agent', 'summary', 'deals', 'ledger', 'period'));
    }

    public function create(mixed $id = null): void
    {
        Auth::require('Admin');
        $roles = User::getRoles();
        $teams = User::getTeams();
        render('agents/form', ['agent' => null, 'roles' => $roles, 'teams' => $teams, 'teamIds' => []]);
    }

    public function store(mixed $id = null): void
    {
        Auth::require('Admin');
        Security::requireCsrf();

        $errors = $this->validate($_POST);
        if (!empty($errors)) {
            render('agents/form', [
                'agent'  => $_POST,
                'roles'  => User::getRoles(),
                'teams'  => User::getTeams(),
                'teamIds' => $this->teamIds($_POST),
                'errors' => $errors,
            ]);
            return;
        }

        $userId = User::insert([
            'role_id'       => Security::int($_POST['role_id']),
            'name'          => Security::sanitize($_POST['name']),
            'email'         => Security::email($_POST['email']),
            'username'      => $this->username($_POST),
            'password_hash' => password_hash((string)$_POST['password'], PASSWORD_BCRYPT),
            'status'        => 'active',
        ] + $this->details($_POST));

        $teamIds = $this->teamIds($_POST);
        Team::setForUser($userId, $teamIds);
        AuditLog::record('USER_CREATED', 'users', $userId, [], ['teams' => $teamIds]);
        Session::flash('success', 'User account created.');
        redirect('agents');
    }

    public function edit(mixed $id = null): void
    {
        Auth::require('Admin');
        $agent = User::findWithRole((int)$id);
        if (!$agent) { redirect('agents'); }

        $roles = User::getRoles();
        $teams = User::getTeams();
        $teamIds = Team::idsForUser((int)$id);
        render('agents/form', compact('agent', 'roles', 'teams', 'teamIds'));
    }

    public function updateAgent(mixed $id = null): void
    {
        Auth::require('Admin');
        Security::requireCsrf();

        $agent = User::find((int)$id);
        if (!$agent) { redirect('agents'); }

        $errors = $this->validate($_POST, (int)$id, false);
        if (!empty($errors)) {
            render('agents/form', [
                'agent'  => array_merge($agent, $_POST),
                'roles'  => User::getRoles(),
                'teams'  => User::getTeams(),
                'teamIds' => $this->teamIds($_POST),
                'errors' => $errors,
            ]);
            return;
        }

        $updates = [
            'role_id'  => Security::int($_POST['role_id']),
            'name'     => Security::sanitize($_POST['name']),
            'email'    => Security::email($_POST['email']),
            'username' => $this->username($_POST),
            'status'   => in_array($_POST['status'] ?? '', ['active', 'inactive']) ? $_POST['status'] : 'active',
        ] + $this->details($_POST);
        if (!empty($_POST['password'])) {
            $updates['password_hash'] = password_hash((string)$_POST['password'], PASSWORD_BCRYPT);
        }

        $teamIds = $this->teamIds($_POST);
        AuditLog::record('USER_UPDATED', 'users', (int)$id,
            $this->forAudit($agent) + ['teams' => Team::idsForUser((int)$id)],
            $this->forAudit($updates) + ['teams' => $teamIds]);
        User::update((int)$id, $updates);
        Team::setForUser((int)$id, $teamIds);
        Session::flash('success', 'User updated.');
        redirect('agents');
    }

    /** The ticked teams that really exist. */
    private function teamIds(array $data): array
    {
        $ticked = is_array($data['team_ids'] ?? null) ? array_map('intval', $data['team_ids']) : [];
        return array_values(array_intersect(array_map('intval', array_column(User::getTeams(), 'id')), $ticked));
    }

    /** Trimmed username, or null when left blank (blank must be NULL, not '', for the UNIQUE index). */
    private function username(array $data): ?string
    {
        $u = trim((string)($data['username'] ?? ''));
        return $u === '' ? null : $u;
    }

    /** Optional personal and bank details: column => [label, pattern, what is allowed]. */
    private const DETAILS = [
        'ic_no'           => ['IC No', '/^[A-Za-z0-9 \-]{5,20}$/', '5-20 letters, numbers, spaces or dashes'],
        'contact_no'      => ['Contact No', '/^[0-9+() \-]{7,20}$/', '7-20 numbers, spaces, + ( ) or dashes'],
        'address'         => ['Address', '/^.{1,500}$/us', 'up to 500 characters'],
        'bank_name'       => ['Bank', '/^[A-Za-z0-9][A-Za-z0-9 .&()\'\/\-]{1,99}$/', '2-100 letters or numbers'],
        'bank_account_no' => ['Account No', '/^[0-9][0-9 \-]{4,29}$/', '5-30 numbers, spaces or dashes'],
    ];

    /** The detail fields as stored: trimmed, and NULL when left blank. */
    private function details(array $data): array
    {
        $out = [];
        foreach (array_keys(self::DETAILS) as $field) {
            $v = Security::sanitize($data[$field] ?? '');
            $out[$field] = $v === '' ? null : str_replace("\r\n", "\n", $v);
        }
        return $out;
    }

    /** The audit trail records that details changed, without keeping password hashes or full IC / account numbers. */
    private function forAudit(array $row): array
    {
        unset($row['password_hash']);
        foreach (['ic_no', 'bank_account_no'] as $field) {
            if (!empty($row[$field])) {
                $row[$field] = '****' . substr($row[$field], -4);
            }
        }
        return $row;
    }

    private function validate(array $data, ?int $ignoreId = null, bool $requirePassword = true): array
    {
        $errors = [];
        foreach ($this->details($data) as $field => $value) {
            [$label, $pattern, $allowed] = self::DETAILS[$field];
            if ($value !== null && !preg_match($pattern, $value)) {
                $errors[] = "$label must be $allowed.";
            }
        }
        if (empty(trim($data['name'] ?? ''))) {
            $errors[] = 'Name is required.';
        }
        if (!Security::validateEmail($data['email'] ?? '')) {
            $errors[] = 'Valid email is required.';
        }

        $username = $this->username($data);
        if ($username !== null) {
            if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
                $errors[] = 'Username must be 3-50 characters: letters, numbers, dot, dash or underscore.';
            } elseif (User::usernameTaken($username, $ignoreId)) {
                $errors[] = 'That username is already taken.';
            }
        }

        $password = (string)($data['password'] ?? '');
        if ($password === '') {
            if ($requirePassword) {
                $errors[] = 'Password is required.';
            }
        } elseif (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
        }
        return $errors;
    }
}
