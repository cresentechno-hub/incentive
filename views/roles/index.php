<?php $pageTitle = 'Roles'; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h4 class="fw-bold mb-0">Roles</h4>
  <?php if ($ready): ?>
  <a href="<?= url('roles/create') ?>" class="btn btn-primary">
    <i class="bi bi-plus-circle me-1"></i> Add Role
  </a>
  <?php endif; ?>
</div>

<?php if (!$ready): ?>
<div class="alert alert-warning">
  Roles can be managed once <strong>database/migrations/009_roles_module.sql</strong> is imported (phpMyAdmin &gt; the incentive database &gt; Import).
</div>
<?php else: ?>
<?php $total = count(Role::keys()); ?>
<div class="card shadow-sm">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover mb-0 align-middle">
        <thead class="table-light">
          <tr><th>Role</th><th>What it is for</th><th>Access</th><th class="text-center">Users</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach ($roles as $r): ?>
        <?php $builtIn = Role::isBuiltIn($r); ?>
        <tr>
          <td class="fw-medium text-nowrap">
            <span class="badge bg-<?= match ($r['name']) { 'Admin' => 'danger', 'Manager' => 'primary', 'Agent' => 'secondary', default => 'success' } ?>"><?= e($r['name']) ?></span>
            <?php if ($builtIn): ?><span class="badge bg-light text-muted border ms-1">Built in</span><?php endif; ?>
          </td>
          <td class="small"><?= e($r['description'] ?? '') !== '' ? e($r['description']) : '<span class="text-muted">—</span>' ?></td>
          <td class="small">
            <div class="fw-medium"><?= count($r['allow']) ?> of <?= $total ?> permissions</div>
            <?php foreach (Role::MODULES as $module => [$title, $perms]): ?>
            <?php $n = count(array_intersect(array_keys($perms), $r['allow'])); ?>
            <?php if ($n): ?><span class="badge bg-light text-dark border"><?= e($title) ?> <?= $n ?>/<?= count($perms) ?></span><?php endif; ?>
            <?php endforeach; ?>
            <?php if (!$r['allow']): ?><span class="text-muted">Help page only</span><?php endif; ?>
          </td>
          <td class="text-center"><?= (int) $r['users'] ?></td>
          <td>
            <div class="d-flex gap-1">
              <a href="<?= url('roles/view/' . $r['id']) ?>" class="btn btn-sm btn-outline-primary py-0 px-2" title="See what it can do">
                <i class="bi bi-eye"></i>
              </a>
              <?php if (!$builtIn): ?>
              <a href="<?= url('roles/edit/' . $r['id']) ?>" class="btn btn-sm btn-outline-secondary py-0 px-2" title="Edit">
                <i class="bi bi-pencil"></i>
              </a>
              <?php if ((int) $r['users'] === 0): ?>
              <form method="POST" action="<?= url('roles/delete/' . $r['id']) ?>"
                    onsubmit="return confirm('Remove the role <?= e(addslashes($r['name'])) ?>?');">
                <?= Security::csrfField() ?>
                <button class="btn btn-sm btn-outline-danger py-0 px-2" title="Remove"><i class="bi bi-trash"></i></button>
              </form>
              <?php endif; ?>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div class="card-footer text-muted small">
    Admin, Manager and Agent are built in: their access is fixed, but you can look at it (eye icon) and copy it into a new role with Add Role.
    A role you add can open only the pages you tick for it. A role that still has users cannot be removed: give those users another role under <a href="<?= url('agents') ?>">Agents</a> first.
  </div>
</div>
<?php endif; ?>
