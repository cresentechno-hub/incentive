<?php
$pageTitle = 'Review Deal #' . (int) $deal['id'];
$q = $payment['quotation'];
$entry = $payment['entry'];
$locked = $payment['locked'];
$rejectLabel = $deal['status'] === 'Pending' ? 'Reject deal'
    : ($entry && $entry['status'] === 'pending' && !$locked ? 'Reject payment incentive' : null);
$othersTotal = array_sum(array_column($others, 'amount'));
?>

<div class="d-flex align-items-center gap-2 mb-3">
  <a href="<?= url('review') ?>" class="btn btn-sm btn-outline-secondary" aria-label="Back to Manager Review"><i class="bi bi-arrow-left"></i></a>
  <h4 class="fw-bold mb-0">Deal #<?= (int) $deal['id'] ?></h4>
  <span class="badge bg-<?= statusBadge($deal['status']) ?>"><?= e($deal['status']) ?></span>
</div>

<?php foreach ($errors as $err): ?>
<div class="alert alert-danger py-2"><?= e($err) ?></div>
<?php endforeach; ?>

<div class="row g-3">
  <div class="col-lg-7">
    <div class="card shadow-sm">
      <div class="card-body">
        <form method="POST" action="<?= url('review/save/' . $deal['id']) ?>" class="row g-3">
          <?= Security::csrfField() ?>
          <div class="col-md-6">
            <label class="form-label" for="agent_id">Agent</label>
            <select id="agent_id" name="agent_id" class="form-select">
              <?php if (!in_array((int) $deal['agent_id'], array_map('intval', array_column($agents, 'id')), true)): ?>
              <option value="<?= (int) $deal['agent_id'] ?>" selected><?= e($deal['agent_name']) ?></option>
              <?php endif; ?>
              <?php foreach ($agents as $a): ?>
              <option value="<?= $a['id'] ?>" <?= (int) $deal['agent_id'] === (int) $a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="client_name">Client</label>
            <input id="client_name" name="client_name" class="form-control" value="<?= e($deal['client_name']) ?>" required>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="product_service">Quotation No</label>
            <input id="product_service" name="product_service" class="form-control" value="<?= e($deal['product_service']) ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label" for="deal_value">Deal Value (RM)</label>
            <input type="number" id="deal_value" name="deal_value" class="form-control" step="0.01" min="0.01" value="<?= e($deal['deal_value']) ?>" required>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="closing_date">Deal Date</label>
            <input type="date" id="closing_date" name="closing_date" class="form-control" value="<?= e($deal['closing_date']) ?>" required>
            <div class="form-text">Calculate picks the deal up in this month.</div>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="payment_date">Payment Date</label>
            <input type="date" id="payment_date" name="payment_date" class="form-control"
                   value="<?= e($q['payment_date'] ?? '') ?>" min="<?= e($q['created_date'] ?? '') ?>" <?= !$q || $locked || !Auth::allows('quotations.payment_date') ? 'disabled' : '' ?>>
            <div class="form-text">
              <?php if (!$q): ?>No imported quotation with this number.
              <?php elseif (!$q['created_date']): ?>The quotation has no posting date yet.
              <?php else: ?>Posted <?= e(date('d M Y', strtotime($q['created_date']))) ?><?= $payment['days'] !== null ? ', paid ' . (int) $payment['days'] . ' days later' : '' ?>.
              <?php endif; ?>
              <?php if ($q && !Auth::allows('quotations.payment_date')): ?>Entered on the Quotations page by whoever has payment-date access.<?php endif; ?>
            </div>
          </div>
          <?php if ($canRate): ?>
          <div class="col-md-6">
            <label class="form-label" for="rate">Payment-date rate for this deal (%)</label>
            <input type="number" id="rate" name="rate" class="form-control" step="0.01" min="0.01" max="100"
                   value="<?= $payment['own_rate'] !== null ? PaymentIncentive::percent($payment['own_rate']) : '' ?>"
                   placeholder="<?= $payment['default_rate'] !== null ? 'Default ' . PaymentIncentive::percent($payment['default_rate']) : 'Default' ?>" <?= $locked ? 'disabled' : '' ?>>
            <div class="form-text">Leave empty to use the default for the number of days.</div>
          </div>
          <?php endif; ?>
          <div class="col-12">
            <label class="form-label" for="notes">Notes</label>
            <textarea id="notes" name="notes" class="form-control" rows="2"><?= e($deal['notes'] ?? '') ?></textarea>
          </div>
          <div class="col-12 d-flex gap-2 flex-wrap">
            <?php if (in_array($deal['status'], ['Pending', 'Approved', 'Paid'], true)): ?>
            <button class="btn btn-success" name="action" value="approve"><i class="bi bi-check-lg me-1"></i>Save &amp; Approve</button>
            <?php endif; ?>
            <button class="btn btn-outline-primary" name="action" value="save">Save</button>
          </div>
        </form>
        <?php if ($rejectLabel): ?>
        <form method="POST" action="<?= url('review/reject/' . $deal['id']) ?>" class="mt-3 border-top pt-3"
              onsubmit="return confirm('<?= e($rejectLabel) ?> #<?= (int) $deal['id'] ?>?')">
          <?= Security::csrfField() ?>
          <button class="btn btn-sm btn-outline-danger"><?= e($rejectLabel) ?></button>
        </form>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="card shadow-sm mb-3">
      <div class="card-body">
        <h6 class="fw-bold">Payment-date incentive</h6>
        <?php if ($entry): ?>
        <div class="fs-4 fw-bold text-success"><?= money((float) $entry['earned_amount']) ?></div>
        <div class="small text-muted"><?= e($entry['calculation_notes']) ?></div>
        <span class="badge bg-<?= statusBadge($entry['status']) ?>"><?= e($entry['status']) ?></span>
        <?php if ($locked): ?><div class="small text-muted mt-2">In a payout batch or paid: the date and rate can no longer be changed.</div><?php endif; ?>
        <?php elseif ($payment['days'] !== null && $payment['rate'] !== null): ?>
        <div class="fs-4 fw-bold"><?= money(round((float) $deal['deal_value'] * $payment['rate'] / 100, 2)) ?></div>
        <div class="small text-muted"><?= PaymentIncentive::percent($payment['rate']) ?>% once the deal is approved.</div>
        <?php else: ?>
        <div class="small text-muted">Enter the payment date to work it out.</div>
        <?php endif; ?>
      </div>
    </div>

    <div class="card shadow-sm">
      <div class="card-body">
        <h6 class="fw-bold">Other rules</h6>
        <?php if ($calculated): ?>
        <div class="small text-muted mb-1">Already calculated (changes here do not alter these):</div>
        <?php foreach ($calculated as $l): ?>
        <div class="d-flex justify-content-between small"><span><?= e($l['rule_name']) ?> <span class="badge bg-<?= statusBadge($l['status']) ?>"><?= e($l['status']) ?></span></span><span><?= money((float) $l['earned_amount']) ?></span></div>
        <?php endforeach; ?>
        <?php endif; ?>
        <?php if ($others && $deal['status'] !== 'Rejected'): ?>
        <div class="small text-muted <?= $calculated ? 'mt-2' : '' ?> mb-1">Calculate will add, on top of the payment-date incentive:</div>
        <?php foreach ($others as $o): ?>
        <div class="d-flex justify-content-between small"><span><?= e($o['name']) ?></span><span><?= money($o['amount']) ?></span></div>
        <?php endforeach; ?>
        <div class="d-flex justify-content-between small fw-bold border-top mt-1 pt-1"><span>Total</span><span><?= money($othersTotal) ?></span></div>
        <?php elseif (!$calculated): ?>
        <div class="small text-muted">No other rule applies to this deal.</div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
