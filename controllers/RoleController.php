<?php

/**
 * Roles: Admin adds, changes and removes the roles a user can be given, and ticks per module what each may do.
 * Admin, Manager and Agent are built in and fixed (their ticks can be looked at, and copied into a new role).
 */
class RoleController
{
    public function index(mixed $id = null): void
    {
        Auth::require('Admin');
        $ready = Role::available();
        $roles = $ready ? Role::listing() : [];
        render('roles/index', compact('roles', 'ready'));
    }

    /** What a role may do, module by module, read-only. Works for the built-in roles too. */
    public function view(mixed $id = null): void
    {
        Auth::require('Admin');
        $role = Role::find((int) $id);
        if (!$role) {
            redirect('roles');
        }
        render('roles/form', [
            'role' => $role, 'ticked' => Role::permissionsOf($role['name'], $role['permissions'] ?? null),
            'errors' => [], 'readonly' => true, 'templates' => [],
        ]);
    }

    public function create(mixed $id = null): void
    {
        Auth::require('Admin');
        $this->guard();

        // "Start from ...": copy the ticks of an existing role into the empty form
        $from = Role::find((int) ($_GET['from'] ?? 0));
        $this->form(null, $from ? Role::permissionsOf($from['name'], $from['permissions'] ?? null) : []);
    }

    public function store(mixed $id = null): void
    {
        Auth::require('Admin');
        Security::requireCsrf();
        $this->guard();

        [$data, $perms, $errors, $added] = $this->input(0);
        if ($errors) {
            $this->form($data, $perms, $errors);
            return;
        }
        $roleId = Role::insert($data + ['is_system' => 0, 'permissions' => Role::encode($perms)]);
        AuditLog::record('ROLE_CREATED', 'roles', $roleId, [], $data + ['allow' => $perms]);
        Session::flash('success', 'Role "' . $data['name'] . '" added with ' . count($perms) . ' permission(s). You can now give it to a user under Agents.'
            . ($added ? ' Also ticked because they need it: ' . implode(', ', $added) . '.' : ''));
        redirect('roles');
    }

    public function edit(mixed $id = null): void
    {
        Auth::require('Admin');
        $this->guard();
        $role = $this->editable((int) $id);
        $this->form($role, Role::allowed($role['permissions']));
    }

    public function update(mixed $id = null): void
    {
        Auth::require('Admin');
        Security::requireCsrf();
        $this->guard();
        $role = $this->editable((int) $id);

        [$data, $perms, $errors, $added] = $this->input((int) $id);
        if ($errors) {
            $this->form(['id' => $role['id']] + $data, $perms, $errors);
            return;
        }
        AuditLog::record('ROLE_UPDATED', 'roles', (int) $id,
            ['name' => $role['name'], 'description' => $role['description'], 'allow' => Role::allowed($role['permissions'])],
            $data + ['allow' => $perms]);
        Role::update((int) $id, $data + ['permissions' => Role::encode($perms)]);
        Session::flash('success', 'Role updated. It applies to everyone with this role straight away.'
            . ($added ? ' Also ticked because they need it: ' . implode(', ', $added) . '.' : ''));
        redirect('roles');
    }

    public function delete(mixed $id = null): void
    {
        Auth::require('Admin');
        Security::requireCsrf();
        $this->guard();

        $role = Role::find((int) $id);
        if (!$role) {
            redirect('roles');
        }
        if (Role::isBuiltIn($role)) {
            Session::flash('warning', $role['name'] . ' is a built-in role and cannot be removed.');
        } elseif (($n = Role::userCount((int) $id)) > 0) {
            Session::flash('warning', "$n user(s) still have the role \"{$role['name']}\". Give them another role under Agents first.");
        } else {
            Role::delete((int) $id);
            AuditLog::record('ROLE_DELETED', 'roles', (int) $id, ['name' => $role['name'], 'allow' => Role::allowed($role['permissions'])]);
            Session::flash('success', 'Role "' . $role['name'] . '" removed.');
        }
        redirect('roles');
    }

    /** Stops every change until migration 009 is imported. */
    private function guard(): void
    {
        if (!Role::available()) {
            Session::flash('warning', 'Import database/migrations/009_roles_module.sql first.');
            redirect('roles');
        }
    }

    /** A role that exists and is not built in; anything else goes back to the list. */
    private function editable(int $id): array
    {
        $role = Role::find($id);
        if (!$role) {
            redirect('roles');
        }
        if (Role::isBuiltIn($role)) {
            Session::flash('warning', $role['name'] . ' is a built-in role. Its access is fixed and cannot be changed.');
            redirect('roles');
        }
        return $role;
    }

    private function form(?array $role, array $ticked, array $errors = []): void
    {
        render('roles/form', [
            'role' => $role, 'ticked' => $ticked, 'errors' => $errors, 'readonly' => false,
            'templates' => empty($role['id']) ? Role::listing() : [],
        ]);
    }

    /** @return array{0: array{name: string, description: ?string}, 1: string[], 2: string[], 3: string[]} data, permissions, errors, what was ticked for them */
    private function input(int $exceptId): array
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', (string) ($_POST['name'] ?? '')));
        $description = trim((string) ($_POST['description'] ?? ''));
        $errors = [];

        if ($error = Role::nameError($name, $exceptId)) {
            $errors[] = $error;
        }
        if (mb_strlen($description) > 255) {
            $errors[] = 'The description can be 255 characters at most.';
        }
        $posted = is_array($_POST['perms'] ?? null) ? $_POST['perms'] : [];
        $perms = Role::clean($posted);
        return [['name' => $name, 'description' => $description === '' ? null : $description], $perms, $errors, Role::added($posted, $perms)];
    }
}
