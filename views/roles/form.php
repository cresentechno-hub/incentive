<?php $isEdit = !empty($role['id']); ?>
<?php $pageTitle = $isEdit ? 'Edit Role' : 'Add Role'; ?>

<div class="row justify-content-center">
<div class="col-lg-6">

<div class="d-flex align-items-center gap-2 mb-3">
  <a href="<?= url('roles') ?>" class="btn btn-sm btn-outline-secondary">
    <i class="bi bi-arrow-left"></i>
  </a>
  <h4 class="fw-bold mb-0"><?= $pageTitle ?></h4>
</div>

<?php if (!empty($errors)): ?>
<div class="alert alert-danger py-2">
  <ul class="mb-0 ps-3">
    <?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?>
  </ul>
</div>
<?php endif; ?>

<div class="card shadow-sm">
  <div class="card-body">
    <form method="POST" action="<?= $isEdit ? url('roles/update/' . $role['id']) : url('roles/store') ?>">
      <?= Security::csrfField() ?>

      <div class="mb-3">
        <label class="form-label fw-medium" for="name">Role Name <span class="text-danger">*</span></label>
        <input type="text" id="name" name="name" class="form-control" value="<?= e($role['name'] ?? '') ?>"
               required minlength="2" maxlength="50">
      </div>

      <div class="mb-4">
        <label class="form-label fw-medium" for="description">What it is for</label>
        <input type="text" id="description" name="description" class="form-control" value="<?= e($role['description'] ?? '') ?>"
               maxlength="255" placeholder="e.g. Sees quotations and enters payment dates">
      </div>

      <div class="mb-4">
        <span class="form-label fw-medium d-block mb-2">What this role may open</span>
        <?php foreach (Role::PERMISSIONS as $key => [$label, $help]): ?>
        <?php $domId = 'perm_' . str_replace('.', '_', $key); ?>
        <div class="form-check mb-2">
          <input type="checkbox" class="form-check-input" name="perms[]" id="<?= $domId ?>" value="<?= e($key) ?>"
                 <?= in_array($key, $ticked, true) ? 'checked' : '' ?>>
          <label class="form-check-label" for="<?= $domId ?>"><strong><?= e($label) ?></strong>
            <span class="d-block small text-muted"><?= e($help) ?></span></label>
        </div>
        <?php endforeach; ?>
        <div class="form-text">Everyone with a role can also read the Help page. Anything not ticked here is closed to this role: deals, agents, the ledger, payouts and rules.
          Entering payment dates needs "See quotations", so that is ticked for you.</div>
      </div>

      <div class="d-flex gap-2">
        <button type="submit" class="btn btn-primary px-4">
          <i class="bi bi-floppy me-1"></i> <?= $isEdit ? 'Update' : 'Add Role' ?>
        </button>
        <a href="<?= url('roles') ?>" class="btn btn-outline-secondary">Cancel</a>
      </div>
    </form>
  </div>
</div>

</div>
</div>
