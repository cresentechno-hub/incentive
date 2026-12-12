<?php $pageTitle = $agent ? 'Edit User' : 'Add User'; ?>
<?php $isEdit   = !empty($agent['id']); ?>

<div class="row justify-content-center">
<div class="col-lg-6">

<div class="d-flex align-items-center gap-2 mb-3">
  <a href="<?= url('agents') ?>" class="btn btn-sm btn-outline-secondary">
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
    <form method="POST"
          action="<?= $isEdit ? url('agents/updateAgent/' . $agent['id']) : url('agents/store') ?>">
      <?= Security::csrfField() ?>

      <div class="mb-3">
        <label class="form-label fw-medium">Full Name <span class="text-danger">*</span></label>
        <input type="text" name="name" class="form-control"
               value="<?= e($agent['name'] ?? '') ?>" required maxlength="100">
      </div>

      <div class="row g-3 mb-3">
        <div class="col-sm-6">
          <label class="form-label fw-medium">IC No</label>
          <input type="text" name="ic_no" class="form-control" value="<?= e($agent['ic_no'] ?? '') ?>"
                 maxlength="20" autocomplete="off" placeholder="IC or passport no">
        </div>
        <div class="col-sm-6">
          <label class="form-label fw-medium">Contact No</label>
          <input type="tel" name="contact_no" class="form-control" value="<?= e($agent['contact_no'] ?? '') ?>"
                 maxlength="20" autocomplete="off" placeholder="e.g. 012-345 6789">
        </div>
      </div>

      <div class="mb-3">
        <label class="form-label fw-medium">Address</label>
        <textarea name="address" class="form-control" rows="3" maxlength="500"><?= e($agent['address'] ?? '') ?></textarea>
      </div>

      <div class="row g-3 mb-3">
        <div class="col-sm-6">
          <label class="form-label fw-medium">Bank</label>
          <input type="text" name="bank_name" class="form-control" value="<?= e($agent['bank_name'] ?? '') ?>"
                 maxlength="100" list="banks" autocomplete="off" placeholder="Choose or type">
          <datalist id="banks">
            <?php foreach (['Maybank', 'CIMB Bank', 'Public Bank', 'RHB Bank', 'Hong Leong Bank', 'AmBank', 'Bank Islam', 'Bank Rakyat', 'Bank Muamalat', 'BSN', 'Affin Bank', 'Alliance Bank', 'OCBC Bank', 'UOB', 'HSBC', 'Standard Chartered'] as $bank): ?>
            <option value="<?= e($bank) ?>"></option>
            <?php endforeach; ?>
          </datalist>
        </div>
        <div class="col-sm-6">
          <label class="form-label fw-medium">Account No</label>
          <input type="text" name="bank_account_no" class="form-control" value="<?= e($agent['bank_account_no'] ?? '') ?>"
                 maxlength="30" inputmode="numeric" autocomplete="off">
        </div>
      </div>

      <div class="mb-3">
        <label class="form-label fw-medium">Email <span class="text-danger">*</span></label>
        <input type="email" name="email" class="form-control"
               value="<?= e($agent['email'] ?? '') ?>" required>
      </div>

      <div class="mb-3">
        <label class="form-label fw-medium">Username</label>
        <input type="text" name="username" class="form-control"
               value="<?= e($agent['username'] ?? '') ?>" maxlength="50"
               pattern="[A-Za-z0-9._\-]{3,50}" autocomplete="off"
               placeholder="Optional - lets this user sign in without an email">
        <div class="form-text">3-50 characters: letters, numbers, dot, dash, underscore. Must be unique.</div>
      </div>

      <div class="mb-3">
        <label class="form-label fw-medium">
          Password <?= $isEdit ? '' : '<span class="text-danger">*</span>' ?>
        </label>
        <input type="password" name="password" class="form-control"
               <?= $isEdit ? '' : 'required' ?> minlength="8"
               placeholder="<?= $isEdit ? 'Leave blank to keep current password' : 'Min. 8 characters' ?>">
      </div>

      <div class="row g-3 mb-3">
        <div class="col-sm-6">
          <label class="form-label fw-medium">Role <span class="text-danger">*</span></label>
          <select name="role_id" class="form-select" required>
            <option value="">Select Role…</option>
            <?php foreach ($roles as $r): ?>
            <option value="<?= $r['id'] ?>"
              <?= (string)($agent['role_id'] ?? '') === (string)$r['id'] ? 'selected' : '' ?>>
              <?= e($r['name']) ?>
            </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-sm-6">
          <span class="form-label fw-medium d-block mb-2">Teams</span>
          <?php if (!Team::available()): ?>
          <div class="form-text">Import database/migrations/004_user_teams.sql to use teams.</div>
          <?php elseif (!$teams): ?>
          <div class="form-text">No teams yet.</div>
          <?php else: ?>
          <?php if (count($teams) > 1): ?>
          <div class="form-check border-bottom pb-1 mb-1">
            <input type="checkbox" class="form-check-input" id="allTeams">
            <label class="form-check-label fw-medium" for="allTeams">All teams</label>
          </div>
          <?php endif; ?>
          <?php foreach ($teams as $t): ?>
          <div class="form-check">
            <input type="checkbox" class="form-check-input team-box" name="team_ids[]" id="team<?= (int)$t['id'] ?>"
                   value="<?= (int)$t['id'] ?>" <?= in_array((int)$t['id'], $teamIds, true) ? 'checked' : '' ?>>
            <label class="form-check-label" for="team<?= (int)$t['id'] ?>"><?= e($t['name']) ?></label>
          </div>
          <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>

      <?php if ($isEdit): ?>
      <div class="mb-4">
        <label class="form-label fw-medium">Status</label>
        <select name="status" class="form-select">
          <option value="active"   <?= ($agent['status'] ?? '') === 'active'   ? 'selected' : '' ?>>Active</option>
          <option value="inactive" <?= ($agent['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Inactive</option>
        </select>
      </div>
      <?php endif; ?>

      <div class="d-flex gap-2">
        <button type="submit" class="btn btn-primary px-4">
          <i class="bi bi-floppy me-1"></i> <?= $isEdit ? 'Update' : 'Create User' ?>
        </button>
        <a href="<?= url('agents') ?>" class="btn btn-outline-secondary">Cancel</a>
      </div>
    </form>
  </div>
</div>

</div>
</div>

<script>
(function () {
  var all = document.getElementById('allTeams');
  if (!all) return;
  var boxes = Array.prototype.slice.call(document.querySelectorAll('.team-box'));
  function sync() { all.checked = boxes.every(function (b) { return b.checked; }); }
  all.addEventListener('change', function () { boxes.forEach(function (b) { b.checked = all.checked; }); });
  boxes.forEach(function (b) { b.addEventListener('change', sync); });
  sync();
})();
</script>
