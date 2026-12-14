<?php $pageTitle = 'Manager Review'; ?>

<div class="d-flex justify-content-between align-items-center mb-3 gap-2 flex-wrap">
  <h4 class="fw-bold mb-0">Manager Review <span class="text-muted fs-6">check and approve before Calculate</span></h4>
  <a href="<?= url('incentives/calculate') ?>" class="btn btn-primary">
    <i class="bi bi-calculator me-1"></i> Go to Calculate
  </a>
</div>

<div class="card shadow-sm mb-3">
  <div class="card-body py-2">
    <form class="row g-2" method="GET" action="<?= url('review') ?>">
      <div class="col-auto">
        <select name="show" class="form-select form-select-sm" aria-label="Show">
          <option value="todo" <?= $filters['show'] === 'todo' ? 'selected' : '' ?>>Waiting for approval</option>
          <option value="all"  <?= $filters['show'] === 'all' ? 'selected' : '' ?>>All deals</option>
        </select>
      </div>
      <div class="col-auto">
        <input type="month" name="period" class="form-control form-control-sm" value="<?= e($filters['period']) ?>" aria-label="Month of the deal date">
      </div>
      <div class="col-auto">
        <select name="agent_id" class="form-select form-select-sm" style="min-width:160px" aria-label="Agent">
          <option value="">All Agents</option>
          <?php foreach ($agents as $a): ?>
          <option value="<?= $a['id'] ?>" <?= (int) $filters['agent_id'] === (int) $a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-auto">
        <button class="btn btn-sm btn-secondary">Filter</button>
        <a href="<?= url('review') ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
      </div>
    </form>
  </div>
</div>

<div class="card shadow-sm">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th>Deal</th>
            <th>Agent</th>
            <th>Deal Date</th>
            <th class="text-end">Deal Value</th>
            <th>Payment Date</th>
            <th class="text-end">Rate</th>
            <th class="text-end">Payment Incentive</th>
            <th>Status</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
        <tr>
          <td>
            <div class="fw-medium">#<?= (int) $r['id'] ?> <?= e($r['client_name']) ?></div>
            <div class="small text-muted"><?= e($r['product_service']) ?></div>
          </td>
          <td><?= e($r['agent_name']) ?></td>
          <td class="text-nowrap"><?= e(date('d M Y', strtotime($r['closing_date']))) ?></td>
          <td class="text-end text-nowrap"><?= money((float) $r['deal_value']) ?></td>
          <td class="text-nowrap">
            <?php if ($r['days'] !== null): ?>
            <?= e(date('d M Y', strtotime($r['quotation']['payment_date']))) ?>
            <div class="small text-muted"><?= (int) $r['days'] ?> days after posting</div>
            <?php else: ?>
            <span class="text-muted">not entered</span>
            <?php endif; ?>
          </td>
          <td class="text-end text-nowrap">
            <?php if ($r['rate'] !== null): ?>
            <?= PaymentIncentive::percent($r['rate']) ?>%
            <?php if ($r['own_rate'] !== null): ?><div class="small text-muted">set for this deal</div><?php endif; ?>
            <?php else: ?>&mdash;<?php endif; ?>
          </td>
          <td class="text-end text-nowrap">
            <?php if ($r['entry']): ?>
            <?= money((float) $r['entry']['earned_amount']) ?>
            <div><span class="badge bg-<?= statusBadge($r['entry']['status']) ?>"><?= e($r['entry']['status']) ?></span></div>
            <?php else: ?>&mdash;<?php endif; ?>
          </td>
          <td><span class="badge bg-<?= statusBadge($r['status']) ?>"><?= e($r['status']) ?></span></td>
          <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= url('review/open/' . $r['id']) ?>">Open</a></td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?>
        <tr>
          <td colspan="9" class="text-center text-muted py-4">
            <i class="bi bi-check2-circle fs-4 d-block mb-1"></i><?= $filters['show'] === 'todo' ? 'Nothing is waiting for approval.' : 'No deals found.' ?>
          </td>
        </tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div class="card-footer text-muted small">
    <?= count($rows) ?> deal(s).<?= count($rows) >= $limit ? ' Only the first ' . (int) $limit . ' are shown: filter by month or agent.' : '' ?>
  </div>
</div>
