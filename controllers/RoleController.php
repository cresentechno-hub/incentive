<?php

/** Roles: Admin adds, changes and removes the roles a user can be given. Admin, Manager and Agent are built in and fixed. */
class RoleController
{
    public function index(mixed $id = null): void
    {
        Auth::require('Admin');
        $ready = Role::available();
        $roles = $ready ? Role::listing() : [];
        render('roles/index', compact('roles', 'ready'));
    }

    public function create(mixed $id = null): void
    {
        Auth::require('Admin');
        $this->guard();
        $this->form(null, Role::allowed(null));
    }

    public function store(mixed $id = null): void
    {
        Auth::require('Admin');
        Security::requireCsrf();
        $this->guard();

        [$data, $perms, $errors] = $this->input(0);
        if ($errors) {
            $this->form($data, $perms, $errors);
            return;
        }
        $roleId = Role::insert($data + ['is_system' => 0, 'permissions' => Role::encode($perms)]);
        AuditLog::record('ROLE_CREATED', 'roles', $roleId, [], $data + ['allow' => $perms]);
        Session::flash('success', 'Role "' . $data['name'] . '" added. You can now give it to a user under Agents.');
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

        [$data, $perms, $errors] = $this->input((int) $id);
        if ($errors) {
            $this->form(['id' => $role['id']] + $data, $perms, $errors);
            return;
        }
        AuditLog::record('ROLE_UPDATED', 'roles', (int) $id,
            ['name' => $role['name'], 'description' => $role['description'], 'allow' => Role::allowed($role['permissions'])],
            $data + ['allow' => $perms]);
        Role::update((int) $id, $data + ['permissions' => Role::encode($perms)]);
        Session::flash('success', 'Role updated. It applies to everyone with this role straight away.');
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
        render('roles/form', ['role' => $role, 'ticked' => $ticked, 'errors' => $errors]);
    }

    /** @return array{0: array{name: string, description: ?string}, 1: string[], 2: string[]} */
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
        return [['name' => $name, 'description' => $description === '' ? null : $description], Role::clean($_POST['perms'] ?? []), $errors];
    }
}
