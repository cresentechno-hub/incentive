<?php $pageTitle = 'Quotations'; ?>
<?php
$canDate = Auth::allows('quotations.payment_date');   // Admin, and roles given that permission
$staff = Auth::allowsAny('deals.view_own', 'deals.view_all');   // the Deal column (and its filters) need a deals permission
$seeIncentive = Auth::allowsAny('ledger.own', 'ledger.all');
$seeDates = Auth::allowsAny('quotations.payment_date', 'quotations.all_teams', 'deals.view_all');   // otherwise only on quotations of the person's own deals
$pageUrl = static fn (int $p): string => url('quotations') . '?' . http_build_query(
    array_filter(['search' => $filters['search'], 'show' => $filters['show'], 'company' => $filters['company']], 'strlen') + ['page' => $p]
);
?>

<div class="d-flex justify-content-between align-items-center mb-3 gap-2 flex-wrap">
  <h4 class="fw-bold mb-0">Quotations <span class="text-muted fs-6">from the Job Order system</span></h4>
  <?php if ($ready && $configured && Auth::allows('quotations.sync')): ?>
  <form method="POST" action="<?= url('quotations/sync') ?>">
    <?= Security::csrfField() ?>
    <button class="btn btn-outline-primary"><i class="bi bi-arrow-repeat me-1"></i> Update now</button>
  </form>
  <?php endif; ?>
</div>

<?php if (!$ready || !$configured): ?>
<div class="alert alert-info">
  The daily import is not set up yet<?= !$ready ? ' (the quotations table is missing)' : ' (no Job Order system is configured)' ?>.
  See <code>deploy/QUOTATION_SYNC.md</code>.
</div>
<?php endif; ?>

<?php if ($status): ?>
<p class="small text-muted mb-2">
  Last updated:
  <?php foreach ($status as $s): ?>
  <?php $old = strtotime($s['last_sync']) < time() - 2 * 86400; ?>
  <span class="me-3 <?= $old ? 'text-danger' : '' ?>">
    <strong><?= e($s['company']) ?></strong> <?= e(date('d M Y H:i', strtotime($s['last_sync']))) ?>
    (<?= (int) $s['n'] ?>)<?= $old && Auth::allows('quotations.sync') ? ' - more than 2 days ago, check the daily job' : '' ?>
  </span>
  <?php endforeach; ?>
</p>
<?php endif; ?>

<div class="card shadow-sm mb-3">
  <div class="card-body py-2">
    <form class="row g-2" method="GET" action="<?= url('quotations') ?>">
      <div class="col-auto">
        <input type="text" name="search" class="form-control form-control-sm"
               placeholder="Quotation / client / invoice…" value="<?= e($filters['search']) ?>">
      </div>
      <div class="col-auto">
        <select name="company" class="form-select form-select-sm" aria-label="Company">
          <option value="">All companies</option>
          <?php foreach ($companies as $c): ?>
          <option value="<?= e($c) ?>" <?= $filters['company'] === $c ? 'selected' : '' ?>><?= e($c) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-auto">
        <select name="show" class="form-select form-select-sm">
          <option value="">All quotations</option>
          <?php if ($staff): ?>
          <option value="open"   <?= $filters['show'] === 'open' ? 'selected' : '' ?>>No deal yet</option>
          <option value="logged" <?= $filters['show'] === 'logged' ? 'selected' : '' ?>>Has a deal</option>
          <?php endif; ?>
          <?php if ($payments && Auth::allows('ledger.approve')): ?>
          <option value="approve" <?= $filters['show'] === 'approve' ? 'selected' : '' ?>>Payment incentive to approve</option>
          <?php endif; ?>
        </select>
      </div>
      <div class="col-auto">
        <button class="btn btn-sm btn-secondary">Filter</button>
        <a href="<?= url('quotations') ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
      </div>
    </form>
  </div>
</div>

<div class="card shadow-sm">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead class="table-light">
          <tr>
            <th>Quotation No</th>
            <th>Client</th>
            <th>Invoice No</th>
            <th>Created</th>
            <th class="text-end">Value</th>
            <?php if ($payments): ?><th>Payment Date</th><?php endif; ?>
            <?php if ($staff): ?><th>Deal</th><?php endif; ?>
            <?php if ($canDelete): ?><th class="text-end"></th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($list['rows'] as $q): ?>
        <tr>
          <td class="fw-medium">
            <?= e($q['quotation_no']) ?>
            <div class="small text-muted"><?= e($q['company']) ?></div>
          </td>
          <td>
            <?= e($q['client_name']) ?>
            <?php if (stripos($q['stage_name'], 'cancel') !== false): ?>
            <span class="badge bg-danger"><?= e($q['stage_name']) ?></span>
            <?php endif; ?>
          </td>
          <td><?= $q['invoice_no'] !== '' ? e($q['invoice_no']) : '<span class="text-muted">—</span>' ?></td>
          <td class="text-nowrap"><?= $q['created_date'] ? e(date('d M Y', strtotime($q['created_date']))) : '—' ?></td>
          <td class="text-end text-nowrap"><?= money((float) $q['quotation_value']) ?></td>
          <?php if ($payments): ?>
          <td class="text-nowrap">
            <?php if ($canDate): ?>
            <form method="POST" action="<?= url('quotations/paymentDate/' . $q['id']) ?>" class="d-flex gap-1">
              <?= Security::csrfField() ?>
              <input type="date" name="payment_date" class="form-control form-control-sm" style="width:9.5rem"
                     value="<?= e($q['payment_date'] ?? '') ?>" min="<?= e($q['created_date'] ?? '') ?>" aria-label="Payment date">
              <button class="btn btn-sm btn-outline-secondary py-0 px-2" title="Save payment date"><i class="bi bi-check-lg"></i></button>
            </form>
            <?php elseif ($q['payment_date'] && ($seeDates || $q['deals'])): ?>
            <?= e(date('d M Y', strtotime($q['payment_date']))) ?>
            <?php else: ?>
            <span class="text-muted">&mdash;</span>
            <?php endif; ?>
            <?php if ($q['payment_date'] && $q['created_date'] && ($seeDates || $q['deals'])): ?>
            <div class="small text-muted"><?= PaymentIncentive::days($q['created_date'], $q['payment_date']) ?> days after posting</div>
            <?php endif; ?>
          </td>
          <?php endif; ?>
          <?php if ($staff): ?>
          <td>
            <?php foreach ($q['deals'] as $d): ?>
            <div class="text-nowrap">
              <?php if (Deal::canEdit($d)): ?>
              <a href="<?= url('deals/edit/' . $d['id']) ?>">#<?= (int) $d['id'] ?> <?= e($d['agent_name']) ?></a>
              <?php else: ?>
              #<?= (int) $d['id'] ?> <?= e($d['agent_name']) ?>
              <?php endif; ?>
              <span class="badge bg-<?= statusBadge($d['status']) ?>"><?= e($d['status']) ?></span>
            </div>
            <?php if ($seeIncentive && ($p = $d['payment'])): ?>
            <div class="small text-nowrap mb-1">
              Payment incentive: <?= PaymentIncentive::percent((float) $p['rate_value']) ?>% = <strong><?= money((float) $p['earned_amount']) ?></strong>
              <span class="badge bg-<?= statusBadge($p['status']) ?>"><?= e($p['status']) ?></span>
            </div>
            <?php if ($p['status'] === 'pending' && Auth::allows('ledger.approve')): ?>
            <div class="d-flex gap-1 mb-1">
              <form method="POST" action="<?= url('incentives/approveIncentive/' . $p['id']) ?>" class="d-flex gap-1">
                <?= Security::csrfField() ?>
                <div class="input-group input-group-sm" style="width:7.5rem">
                  <input type="number" name="rate" class="form-control" step="0.01" min="0.01" max="100" required
                         value="<?= PaymentIncentive::percent((float) $p['rate_value']) ?>" aria-label="Rate in percent">
                  <span class="input-group-text">%</span>
                </div>
                <button class="btn btn-sm btn-success py-0">Approve</button>
              </form>
              <form method="POST" action="<?= url('incentives/rejectIncentive/' . $p['id']) ?>">
                <?= Security::csrfField() ?>
                <button class="btn btn-sm btn-outline-danger py-0">Reject</button>
              </form>
            </div>
            <?php endif; ?>
            <?php endif; ?>
            <?php endforeach; ?>
            <?php if (!$q['taken'] && Auth::allows('deals.create')): ?>
            <a class="btn btn-sm btn-outline-primary py-0" href="<?= url('deals/create') ?>?quotation=<?= (int) $q['id'] ?>">Log deal</a>
            <?php elseif ($q['taken'] && !array_filter($q['deals'], static fn ($d) => $d['status'] !== 'Rejected')): ?>
            <span class="badge bg-secondary">Already logged</span>
            <?php endif; ?>
          </td>
          <?php endif; ?>
          <?php if ($canDelete): ?>
          <td class="text-end">
            <?php if ($q['taken']): ?>
            <span class="text-muted small text-nowrap" title="Reject or delete its deal first">has a deal</span>
            <?php else: ?>
            <form method="POST" action="<?= url('quotations/delete/' . $q['id']) ?>"
                  onsubmit="return confirm('Delete quotation <?= e(addslashes($q['quotation_no'])) ?>? It will not come back with the daily update.');">
              <?= Security::csrfField() ?>
              <button class="btn btn-sm btn-outline-danger py-0 px-2" title="Delete this quotation"><i class="bi bi-trash"></i></button>
            </form>
            <?php endif; ?>
          </td>
          <?php endif; ?>
        </tr>
        <?php endforeach; ?>
        <?php if (!$list['rows']): ?>
        <tr>
          <td colspan="<?= 5 + ($payments ? 1 : 0) + ($staff ? 1 : 0) + ($canDelete ? 1 : 0) ?>" class="text-center text-muted py-4">
            <i class="bi bi-inbox fs-4 d-block mb-1"></i>No quotations found.
          </td>
        </tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div class="card-footer d-flex justify-content-between align-items-center small text-muted">
    <span><?= (int) $list['total'] ?> quotation(s)</span>
    <?php if ($list['pages'] > 1): ?>
    <span>
      <?php if ($list['page'] > 1): ?><a class="me-2" href="<?= e($pageUrl($list['page'] - 1)) ?>">&laquo; Previous</a><?php endif; ?>
      Page <?= (int) $list['page'] ?> of <?= (int) $list['pages'] ?>
      <?php if ($list['page'] < $list['pages']): ?><a class="ms-2" href="<?= e($pageUrl($list['page'] + 1)) ?>">Next &raquo;</a><?php endif; ?>
    </span>
    <?php endif; ?>
  </div>
</div>
