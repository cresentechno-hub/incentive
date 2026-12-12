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
        <div class="form-text">For information only. Access comes from team membership, set under Agents.</div>
      </div>

      <div class="mb-4">
        <span class="form-label fw-medium d-block mb-2">Private quotations</span>
        <?php if (!QuotationAccess::available()): ?>
        <div class="form-text">Import database/migrations/005_team_companies.sql to use this.</div>
        <?php elseif (!$companies): ?>
        <div class="form-text">No Job Order company is configured yet.</div>
        <?php else: ?>
        <?php foreach ($companies as $i => $c): ?>
        <div class="form-check">
          <input type="checkbox" class="form-check-input" name="companies[]" id="company<?= $i ?>" value="<?= e($c) ?>"
                 <?= in_array($c, $ticked, true) ? 'checked' : '' ?>>
          <label class="form-check-label" for="company<?= $i ?>"><?= e($c) ?></label>
        </div>
        <?php endforeach; ?>
        <div class="form-text">Among Agents, quotations of a ticked company are seen only by this team (and any other team that ticks it). Admin and Manager see all.
          A company ticked on no team is seen by everyone.</div>
        <?php endif; ?>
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
