<?php $isEdit = !empty($team['id']); ?>
<?php $pageTitle = $isEdit ? 'Edit Team' : 'Add Team'; ?>

<div class="row justify-content-center">
<div class="col-lg-5">

<div class="d-flex align-items-center gap-2 mb-3">
  <a href="<?= url('teams') ?>" class="btn btn-sm btn-outline-secondary">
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
    <form method="POST" action="<?= $isEdit ? url('teams/update/' . $team['id']) : url('teams/store') ?>">
      <?= Security::csrfField() ?>

      <div class="mb-3">
        <label class="form-label fw-medium">Team Name <span class="text-danger">*</span></label>
        <input type="text" name="name" class="form-control" value="<?= e($team['name'] ?? '') ?>"
               required minlength="2" maxlength="100">
      </div>

      <div class="mb-4">
        <label class="form-label fw-medium">Manager</label>
        <select name="manager_id" class="form-select">
          <option value="">None</option>
          <?php foreach ($managers as $m): ?>
          <option value="<?= (int)$m['id'] ?>" <?= (int)($team['manager_id'] ?? 0) === (int)$m['id'] ? 'selected' : '' ?>>
            <?= e($m['name']) ?> (<?= e($m['role_name']) ?>)
          </option>
          <?php endforeach; ?>
        </select>
        <div class="form-text">For information only: it does not change who can see what.</div>
      </div>

      <div class="d-flex gap-2">
        <button type="submit" class="btn btn-primary px-4">
          <i class="bi bi-floppy me-1"></i> <?= $isEdit ? 'Update' : 'Create Team' ?>
        </button>
        <a href="<?= url('teams') ?>" class="btn btn-outline-secondary">Cancel</a>
      </div>
    </form>
  </div>
</div>

</div>
</div>
