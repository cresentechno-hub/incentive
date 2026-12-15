<?php $pageTitle = 'Teams'; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h4 class="fw-bold mb-0">Teams</h4>
  <?php if (Auth::allows('teams.create')): ?>
  <a href="<?= url('teams/create') ?>" class="btn btn-primary">
    <i class="bi bi-plus-circle me-1"></i> Add Team
  </a>
  <?php endif; ?>
</div>

<div class="card shadow-sm">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead class="table-light">
          <tr><th>Team</th><th>Manager</th><th>Members</th><th>Private quotations</th><?php if (Auth::allowsAny('teams.edit', 'teams.delete')): ?><th>Actions</th><?php endif; ?></tr>
        </thead>
        <tbody>
        <?php foreach ($teams as $t): ?>
        <tr>
          <td class="fw-medium text-nowrap"><?= e($t['name']) ?></td>
          <td><?= e($t['manager_name'] ?? '—') ?></td>
          <td>
            <?php if (!$t['members']): ?>
            <span class="text-muted">No members yet</span>
            <?php else: ?>
            <?php foreach ($t['members'] as $m): ?>
            <span class="badge <?= $m['status'] === 'active' ? 'bg-light text-dark border' : 'bg-secondary' ?>"><?= e($m['name']) ?><?= $m['status'] === 'active' ? '' : ' (inactive)' ?></span>
            <?php endforeach; ?>
            <?php endif; ?>
          </td>
          <td><?= $t['companies'] ? e(implode(', ', $t['companies'])) : '<span class="text-muted">None</span>' ?></td>
          <?php if (Auth::allowsAny('teams.edit', 'teams.delete')): ?>
          <td>
            <div class="d-flex gap-1">
              <?php if (Auth::allows('teams.edit')): ?>
              <a href="<?= url('teams/edit/' . $t['id']) ?>" class="btn btn-sm btn-outline-secondary py-0 px-2" title="Edit">
                <i class="bi bi-pencil"></i>
              </a>
              <?php endif; ?>
              <?php if (!$t['members'] && Auth::allows('teams.delete')): ?>
              <form method="POST" action="<?= url('teams/delete/' . $t['id']) ?>">
                <?= Security::csrfField() ?>
                <button class="btn btn-sm btn-outline-danger py-0 px-2" title="Delete"><i class="bi bi-trash"></i></button>
              </form>
              <?php endif; ?>
            </div>
          </td>
          <?php endif; ?>
        </tr>
        <?php endforeach; ?>
        <?php if (!$teams): ?>
        <tr><td colspan="5" class="text-center text-muted py-4">No teams yet.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div class="card-footer text-muted small">
    <?php $open = array_udiff(QuotationAccess::knownCompanies(), array_merge([], ...array_column($teams, 'companies')), 'strcasecmp'); ?>
    <?php if ($open): ?><div>Seen by every Agent (ticked on no team): <strong><?= e(implode(', ', $open)) ?></strong></div><?php endif; ?>
    To put someone in a team, edit them under <a href="<?= url('agents') ?>">Agents</a> and tick their Teams. A person can be in several.
  </div>
</div>
