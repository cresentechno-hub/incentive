<?php $pageTitle = 'Incentive Rules'; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h4 class="fw-bold mb-0">Incentive Rules</h4>
  <div class="d-flex gap-2">
    <?php if (Auth::allows('calculate.run')): ?>
    <a href="<?= url('incentives/calculate') ?>" class="btn btn-outline-primary">
      <i class="bi bi-calculator me-1"></i> Run Calculation
    </a>
    <?php endif; ?>
    <?php if (Auth::allows('rules.create')): ?>
    <a href="<?= url('incentives/createRule') ?>" class="btn btn-primary">
      <i class="bi bi-plus-circle me-1"></i> New Rule
    </a>
    <?php endif; ?>
  </div>
</div>

<?php if (count($paymentRules) === 2): [$early, $late] = $paymentRules; ?>
<div class="card shadow-sm mb-3">
  <div class="card-body">
    <h6 class="fw-bold mb-1">Payment-date incentive</h6>
    <p class="small text-muted mb-3">Days are counted from the order posting date to the payment date entered on the
      <a href="<?= url('quotations') ?>">Quotations</a> page. Each one must be approved by a Manager.</p>
    <form method="POST" action="<?= url('incentives/paymentRates') ?>" class="row g-3 align-items-end">
      <?= Security::csrfField() ?>
      <div class="col-auto">
        <label class="form-label small mb-1" for="days">Days</label>
        <input type="number" id="days" name="days" class="form-control form-control-sm" style="width:6rem" min="1" max="3650"
               value="<?= (int) $early['max_threshold'] ?>" <?= Auth::allows('rules.edit') ? '' : 'disabled' ?>>
      </div>
      <div class="col-auto">
        <label class="form-label small mb-1" for="rate_early">Paid within those days (%)</label>
        <input type="number" id="rate_early" name="rate_early" class="form-control form-control-sm" step="0.01" min="0.01" max="100"
               value="<?= PaymentIncentive::percent((float) $early['rate_value']) ?>" required>
      </div>
      <div class="col-auto">
        <label class="form-label small mb-1" for="rate_late">Paid later (%)</label>
        <input type="number" id="rate_late" name="rate_late" class="form-control form-control-sm" step="0.01" min="0.01" max="100"
               value="<?= PaymentIncentive::percent((float) $late['rate_value']) ?>" required>
      </div>
      <?php if (Auth::allows('rules.edit')): ?>
      <div class="col-auto">
        <div class="form-check">
          <input type="checkbox" class="form-check-input" id="pay_active" name="is_active" <?= $early['is_active'] ? 'checked' : '' ?>>
          <label class="form-check-label small" for="pay_active">Switched on</label>
        </div>
      </div>
      <?php endif; ?>
      <?php if (Auth::allows('rules.payment_rates')): ?>
      <div class="col-auto"><button class="btn btn-sm btn-primary">Save rates</button></div>
      <?php endif; ?>
    </form>
  </div>
</div>
<?php endif; ?>

<div class="card shadow-sm">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead class="table-light">
          <tr>
            <th>Name</th>
            <th>Type</th>
            <th>Rate</th>
            <th>Min Threshold</th>
            <th>Max Threshold</th>
            <th>Active Period</th>
            <th>Status</th>
            <?php if (Auth::allowsAny('rules.edit', 'rules.delete')): ?><th>Actions</th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($rules as $r): ?>
        <tr>
          <td>
            <div class="fw-medium"><?= e($r['name']) ?></div>
            <?php if ($r['description']): ?>
            <small class="text-muted"><?= e($r['description']) ?></small>
            <?php endif; ?>
          </td>
          <td>
            <span class="badge bg-<?= match($r['rule_type']){
              'flat'=>'info', 'percentage'=>'primary', 'tier'=>'warning', default=>'secondary'
            } ?>">
              <?= e($r['rule_type']) ?>
            </span>
          </td>
          <td class="fw-semibold">
            <?php if ($r['rule_type'] === 'flat'): ?>
              <?= money($r['rate_value']) ?>
            <?php else: ?>
              <?= number_format($r['rate_value'], 2) ?>%
            <?php endif; ?>
          </td>
          <?php if ($r['rule_type'] === 'payment'): ?>
          <td><?= (int) $r['min_threshold'] ?> days</td>
          <td><?= $r['max_threshold'] !== null ? (int) $r['max_threshold'] . ' days' : '<span class="text-muted">&infin;</span>' ?></td>
          <?php else: ?>
          <td><?= money($r['min_threshold']) ?></td>
          <td><?= $r['max_threshold'] !== null ? money($r['max_threshold']) : '<span class="text-muted">&infin;</span>' ?></td>
          <?php endif; ?>
          <td style="font-size:.82rem">
            <?= e($r['start_date']) ?>
            <?= $r['end_date'] ? ' — ' . e($r['end_date']) : ' (ongoing)' ?>
          </td>
          <td>
            <span class="badge bg-<?= $r['is_active'] ? 'success' : 'secondary' ?>">
              <?= $r['is_active'] ? 'Active' : 'Inactive' ?>
            </span>
          </td>
          <?php if (Auth::allowsAny('rules.edit', 'rules.delete') && $r['rule_type'] === 'payment'): ?>
          <td class="small text-muted">Set above</td>
          <?php elseif (Auth::allowsAny('rules.edit', 'rules.delete')): ?>
          <td>
            <div class="d-flex gap-1">
              <?php if (Auth::allows('rules.edit')): ?>
              <a href="<?= url('incentives/editRule/' . $r['id']) ?>"
                 class="btn btn-sm btn-outline-secondary py-0 px-2">
                <i class="bi bi-pencil"></i>
              </a>
              <?php endif; ?>
              <?php if (Auth::allows('rules.delete')): ?>
              <form method="POST" action="<?= url('incentives/deleteRule/' . $r['id']) ?>">
                <?= Security::csrfField() ?>
                <button class="btn btn-sm btn-outline-danger py-0 px-2">
                  <i class="bi bi-trash"></i>
                </button>
              </form>
              <?php endif; ?>
            </div>
          </td>
          <?php endif; ?>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($rules)): ?>
        <tr>
          <td colspan="8" class="text-center text-muted py-4">
            <i class="bi bi-sliders fs-4 d-block mb-1"></i>No incentive rules defined yet.
          </td>
        </tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div class="card-footer text-muted small"><?= count($rules) ?> rule(s) total.</div>
</div>
