<?php $isEdit = !empty($role['id']); ?>
<?php $readonly = !empty($readonly); ?>
<?php $pageTitle = $readonly ? 'Role access' : ($isEdit ? 'Edit Role' : 'Add Role'); ?>

<div class="row justify-content-center">
<div class="col-xl-9">

<div class="d-flex align-items-center gap-2 mb-3">
  <a href="<?= url('roles') ?>" class="btn btn-sm btn-outline-secondary">
    <i class="bi bi-arrow-left"></i>
  </a>
  <h4 class="fw-bold mb-0"><?= $readonly ? e($role['name']) . ' <span class="text-muted fs-6">access</span>' : $pageTitle ?></h4>
</div>

<?php if (!empty($errors)): ?>
<div class="alert alert-danger py-2">
  <ul class="mb-0 ps-3">
    <?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?>
  </ul>
</div>
<?php endif; ?>

<?php if ($readonly): ?>
<div class="alert alert-secondary py-2 small">
  <?php if (Role::isBuiltIn($role)): ?>
  <strong><?= e($role['name']) ?></strong> is built in: its access is fixed and cannot be changed. This is what it can do.
  <?php else: ?>
  This is what <strong><?= e($role['name']) ?></strong> can do. <a href="<?= url('roles/edit/' . $role['id']) ?>">Edit it</a>.
  <?php endif; ?>
  To make a similar role, use <a href="<?= url('roles/create') ?>?from=<?= (int) $role['id'] ?>">Add Role starting from <?= e($role['name']) ?></a>.
</div>
<?php elseif (!$isEdit && !empty($templates)): ?>
<div class="small mb-3">
  <span class="text-muted">Start from:</span>
  <a href="<?= url('roles/create') ?>" class="btn btn-sm btn-outline-secondary py-0">Nothing</a>
  <?php foreach ($templates as $tpl): ?>
  <a href="<?= url('roles/create') ?>?from=<?= (int) $tpl['id'] ?>" class="btn btn-sm btn-outline-secondary py-0"><?= e($tpl['name']) ?></a>
  <?php endforeach; ?>
  <span class="text-muted">copies that role's ticks; change them as you like.</span>
</div>
<?php endif; ?>

<form method="POST" action="<?= $isEdit ? url('roles/update/' . $role['id']) : url('roles/store') ?>">
  <?= Security::csrfField() ?>

  <?php if (!$readonly): ?>
  <div class="card shadow-sm mb-3">
    <div class="card-body">
      <div class="row g-3">
        <div class="col-md-5">
          <label class="form-label fw-medium" for="name">Role Name <span class="text-danger">*</span></label>
          <input type="text" id="name" name="name" class="form-control" value="<?= e($role['name'] ?? '') ?>"
                 required minlength="2" maxlength="50">
        </div>
        <div class="col-md-7">
          <label class="form-label fw-medium" for="description">What it is for</label>
          <input type="text" id="description" name="description" class="form-control" value="<?= e($role['description'] ?? '') ?>"
                 maxlength="255" placeholder="e.g. Sees quotations and enters payment dates">
        </div>
      </div>
    </div>
  </div>
  <?php elseif (!empty($role['description'])): ?>
  <p class="text-muted"><?= e($role['description']) ?></p>
  <?php endif; ?>

  <div class="row g-3">
    <?php foreach (Role::MODULES as $module => [$title, $perms]): ?>
    <?php $on = count(array_intersect(array_keys($perms), $ticked)); ?>
    <div class="col-lg-6">
      <div class="card shadow-sm h-100">
        <div class="card-header bg-transparent d-flex justify-content-between align-items-center py-2">
          <strong><?= e($title) ?></strong>
          <span class="badge bg-<?= $on ? 'primary' : 'light text-muted border' ?>"><?= $on ?> of <?= count($perms) ?></span>
        </div>
        <div class="card-body py-2">
          <?php foreach ($perms as $key => [$label, $help]): ?>
          <?php $domId = 'perm_' . str_replace('.', '_', $key); ?>
          <div class="form-check py-1">
            <input type="checkbox" class="form-check-input" name="perms[]" id="<?= $domId ?>" value="<?= e($key) ?>"
                   <?= in_array($key, $ticked, true) ? 'checked' : '' ?> <?= $readonly ? 'disabled' : '' ?>>
            <label class="form-check-label" for="<?= $domId ?>"><strong><?= e($label) ?></strong>
              <span class="d-block small text-muted"><?= e($help) ?></span></label>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

  <div class="card shadow-sm mt-3">
    <div class="card-body py-2 small">
      <strong>Always Admin only</strong> (cannot be given to any other role, as they could be used to hand out more access):
      <?= e(implode('; ', Role::ADMIN_ONLY)) ?>.
      <div class="text-muted mt-1">Everyone can read the Help page. Ticking a permission also ticks what it needs (for example, approving deals needs seeing everyone's deals).</div>
    </div>
  </div>

  <?php if (!$readonly): ?>
  <div class="d-flex gap-2 mt-3">
    <button type="submit" class="btn btn-primary px-4">
      <i class="bi bi-floppy me-1"></i> <?= $isEdit ? 'Update' : 'Add Role' ?>
    </button>
    <a href="<?= url('roles') ?>" class="btn btn-outline-secondary">Cancel</a>
  </div>
  <?php endif; ?>
</form>

</div>
</div>
