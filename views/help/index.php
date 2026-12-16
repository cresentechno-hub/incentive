<?php $pageTitle = 'Help'; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h4 class="fw-bold mb-0"><i class="bi bi-question-circle me-2 text-primary"></i>Help &amp; User Guide</h4>
</div>
<p class="text-muted mb-4">A quick reference for every module in the Incentive Management System.</p>

<!-- ── Role Overview ─────────────────────────────────────── -->
<div class="card shadow-sm mb-4">
  <div class="card-body">
    <h5 class="fw-bold mb-3"><i class="bi bi-shield-check me-2 text-primary"></i>Role Overview</h5>
    <p class="text-muted small">Three roles are built in (Admin, Manager, Agent) and Admin can add more under Roles, choosing exactly what each may do, module by module. Each role sees only the pages it needs. An Agent sees only their own deals and incentive fees; only a role ticked "See everyone's deals" / "See everyone's incentives" (Admin and Manager) sees everyone's. Changing a user's role or setting them Inactive takes effect immediately, even if they are signed in.</p>
    <div class="table-responsive">
      <table class="table table-bordered table-sm mb-0">
        <thead class="table-light">
          <tr><th>Role</th><th>What they can do</th><th>Pages visible</th></tr>
        </thead>
        <tbody>
          <tr>
            <td><span class="badge bg-danger">Admin</span></td>
            <td>Full access — create/edit/delete agents, deals, rules, batches, and view all audit logs.</td>
            <td>Dashboard, Agents, Teams, Deals, Quotations, Rules, Calculate, Ledger, Payouts, Help</td>
          </tr>
          <tr>
            <td><span class="badge bg-warning text-dark">Manager</span></td>
            <td>Approve or reject deals, run calculations, create payout batches. Cannot delete agents or rules.</td>
            <td>Dashboard, Agents (view), Teams (view), Deals, Quotations, Rules, Calculate, Ledger, Payouts, Help</td>
          </tr>
          <tr>
            <td><span class="badge bg-info text-dark">Agent</span></td>
            <td>Submit their own deals and view their own earnings ledger. Cannot see other agents' data.</td>
            <td>Dashboard (personal), Deals (own), Quotations (own teams), Ledger (own), Help</td>
          </tr>
          <tr>
            <td><span class="badge bg-success">Finance</span></td>
            <td>An example of a role created under <strong>Roles</strong>: sees quotations (every company's) and enters the client's <strong>payment date</strong>. Cannot see deals, agents, incentives or payouts. Admin can change or remove it.</td>
            <td>Quotations, Help</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- ── Roles ─────────────────────────────────────────────── -->
<div class="card shadow-sm mb-4">
  <div class="card-body">
    <h5 class="fw-bold mb-3"><i class="bi bi-shield-lock me-2 text-primary"></i>Roles module <span class="badge bg-danger">Admin</span></h5>
    <ol class="mb-2">
      <li>Open <strong>Roles</strong>. Admin, Manager and Agent are built in: their access is fixed, but the eye icon shows what each can do.</li>
      <li>Press <strong>Add Role</strong>, type a name (e.g. Sales Supervisor) and tick, module by module, what the role may do (the list is below). <em>Start from</em> copies the ticks of Manager, Agent or any other role so you only change the differences.</li>
      <li>Ticking a permission also ticks what it needs (for example, <em>Approve / reject deals</em> needs <em>See everyone's deals</em>) and tells you so.</li>
      <li>Give the role to a person under <strong>Agents</strong> (new user, or edit an existing one). They see only the pages you ticked, plus Help.</li>
      <li>Changing a role's ticks applies to everyone who has it straight away, even if they are signed in.</li>
      <li>To remove a role, first give its users another role. A role that still has users cannot be removed.</li>
    </ol>
    <p class="small text-muted">Nothing that is not ticked can be opened. <strong>Always Admin only</strong>, whatever is ticked: <?= e(implode('; ', Role::ADMIN_ONLY)) ?> (they could be used to hand out more access).</p>
    <div class="table-responsive">
      <table class="table table-sm table-bordered mb-0">
        <thead class="table-light"><tr><th>Module</th><th>Permission</th><th>What it lets the person do</th></tr></thead>
        <tbody>
        <?php foreach (Role::MODULES as [$moduleTitle, $modulePerms]): ?>
        <?php $first = true; ?>
        <?php foreach ($modulePerms as [$permLabel, $permHelp]): ?>
          <tr>
            <?php if ($first): ?><td class="fw-medium" rowspan="<?= count($modulePerms) ?>"><?= e($moduleTitle) ?></td><?php $first = false; ?><?php endif; ?>
            <td class="text-nowrap"><?= e($permLabel) ?></td>
            <td class="small"><?= e($permHelp) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="small text-muted mt-2 mb-0">The "Admin / Manager" labels on the other help sections show who has that page by default. The payment date, for example, can be entered only by Admin and by roles ticked <em>Enter payment dates</em>; a Manager sees it but cannot change it.</p>
  </div>
</div>

<!-- ── Deals ─────────────────────────────────────────────── -->
<div class="card shadow-sm mb-4">
  <div class="card-body">
    <h5 class="fw-bold mb-3"><i class="bi bi-briefcase me-2 text-primary"></i>Deals Module</h5>
    <p class="text-muted small">Deals are the transactions that drive incentive calculations. Every incentive starts from an <strong>Approved</strong> deal.</p>
    <div class="table-responsive mb-3">
      <table class="table table-hover table-sm mb-0">
        <thead class="table-light">
          <tr><th>Field</th><th>What to enter</th><th>Example</th></tr>
        </thead>
        <tbody>
          <?php
          $dealRows = [
              ['Client Name',   'The customer or company name for this deal.',                        'Acme Corp Sdn Bhd'],
              ['Quotation No',  'Your internal quotation or reference number. Each number can be on one deal only; a Rejected deal does not count. A repeat attempt is stopped and e-mailed to the administrator.',                       'QT-2026-0142'],
              ['Deal Value',    'Total value of the deal in RM (Malaysian Ringgit). Numbers only, no commas.',       '15000.00'],
              ['Notes',         'Optional remarks — delivery terms, special conditions, etc.',        'Customer requires delivery by Oct 31.'],
              ['Agent',         'Admin/Manager only — assign the deal to any active agent. Agents are automatically assigned to themselves.', 'Alice Sales'],
          ];
          ?>
          <?php foreach ($dealRows as $r): ?>
          <tr>
            <td class="fw-semibold text-nowrap"><?= e($r[0]) ?></td>
            <td><?= e($r[1]) ?></td>
            <td class="text-muted text-nowrap"><?= e($r[2]) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <h6 class="fw-semibold mb-2">Deal Status Workflow</h6>
    <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
      <span class="badge bg-warning text-dark">Pending</span>
      <i class="bi bi-arrow-right text-muted"></i>
      <span class="badge bg-success">Approved</span>
      <span class="text-muted small mx-1">or</span>
      <span class="badge bg-danger">Rejected</span>
      <i class="bi bi-arrow-right text-muted"></i>
      <span class="badge bg-primary">Paid</span>
    </div>
    <ul class="small text-muted mb-0">
      <li><strong>Locked for Agents</strong> &mdash; once a deal is Approved or Paid an Agent can no longer change it; ask an Admin or Manager.</li>
      <li><strong>Pending</strong> — newly created; awaiting Admin/Manager review.</li>
      <li><strong>Approved</strong> — confirmed; eligible for incentive calculation.</li>
      <li><strong>Rejected</strong> — excluded from calculations.</li>
      <li><strong>Paid</strong> — automatically set when its payout batch is completed.</li>
    </ul>
  </div>
</div>

<!-- Manager review -->
<div class="card shadow-sm mb-4">
  <div class="card-body">
    <h5 class="fw-bold mb-3"><i class="bi bi-clipboard-check me-2 text-primary"></i>Manager Review (before Calculate)</h5>
    <ul class="small text-muted mb-0">
      <li><strong>Manager / Admin:</strong> <strong>Manager Review</strong> lists the deals still waiting for you, with their deal date and payment date (entered on Quotations by Finance or Admin). Press <strong>Open</strong> on one.</li>
      <li>There you can correct the deal and its deal date, see the payment date and set this deal's own payment-date %. Leave the % empty to use the default.</li>
      <li><strong>Save &amp; Approve</strong> approves the deal and its payment incentive. <strong>Save</strong> keeps it waiting.</li>
      <li>The same screen shows what <strong>Calculate</strong> will add from the other rules. Run Calculate after the review, for the month of the deal date.</li>
    </ul>
  </div>
</div>

<!-- Payment date incentive -->
<div class="card shadow-sm mb-4">
  <div class="card-body">
    <h5 class="fw-bold mb-3"><i class="bi bi-calendar-check me-2 text-primary"></i>Payment-date incentive</h5>
    <ul class="small text-muted mb-0">
      <li><strong>Admin, or a role with payment-date access (e.g. Finance):</strong> on <strong>Quotations</strong>, enter the client's <strong>Payment Date</strong> and save. Nobody else can change it; a Manager sees it.</li>
      <li>Days are counted from the order posting date (the quotation's created date). Up to 60 days earns <strong>2%</strong> of the deal value, later earns <strong>0.45%</strong>. The rates are under <strong>Rules</strong>.</li>
      <li>The entry appears once the deal is approved. Each one must be approved by a Manager, who may change the % for that deal. It is not put into a payout before that.</li>
      <li>After it is in a payout batch or paid, the payment date can no longer be changed.</li>
    </ul>
  </div>
</div>

<!-- ── Quotations from Job Order ─────────────────────────── -->
<div class="card shadow-sm mb-4">
  <div class="card-body">
    <h5 class="fw-bold mb-3"><i class="bi bi-receipt me-2 text-primary"></i>Quotations from the Job Order system</h5>
    <p class="text-muted small">
      Once a day the system copies each quotation's number, client, invoice number, created date and value from the
      Job Order system. Nothing is ever written back to it.
    </p>
    <ul class="small text-muted mb-0">
      <li>A deal is linked automatically when its <strong>Quotation No</strong> matches. The <strong>Deals</strong> list then shows the invoice number and quotation date.</li>
      <li>An invoice number appears the day after it is added in the Job Order system.</li>
      <li>The <strong>Quotations</strong> page lists what was imported. Choose <em>No deal yet</em> to see what is free, then click <em>Log deal</em>: the client name, quotation number and value are filled in. Agents see their teams' companies (and those open to all); a quotation someone else has logged shows only <em>Already logged</em>.</li>
      <li><strong>Admin / Manager:</strong> <em>Update now</em> copies the latest list without waiting.</li>
      <li><strong>Admin, or a role ticked <em>Delete quotations</em>:</strong> the bin button at the end of a row removes a quotation from the list for good. The daily update does not bring it back. A quotation that a deal still uses (<em>has a deal</em>) cannot be deleted: reject or delete the deal first. Who deleted it and when is kept in the audit log.</li>
    </ul>
  </div>
</div>

<!-- ── Incentive Rules ────────────────────────────────────── -->
<div class="card shadow-sm mb-4">
  <div class="card-body">
    <h5 class="fw-bold mb-3"><i class="bi bi-sliders me-2 text-primary"></i>Incentive Rules <span class="badge bg-secondary ms-1" style="font-size:.7rem">Admin / Manager</span></h5>
    <p class="text-muted small">Rules define how much an agent earns per deal. Multiple rules can match a single deal — all matching rules create separate ledger entries.</p>
    <div class="table-responsive mb-3">
      <table class="table table-bordered table-sm mb-0">
        <thead class="table-light">
          <tr><th>Rule Type</th><th>How it works</th><th>Example</th></tr>
        </thead>
        <tbody>
          <tr>
            <td><span class="badge bg-info text-dark">flat</span></td>
            <td>Pays a fixed amount in RM when the deal value falls within the min–max threshold.</td>
            <td>Deal ≥ RM 1,000 → earn RM 50 flat</td>
          </tr>
          <tr>
            <td><span class="badge bg-primary">percentage</span></td>
            <td>Pays a percentage of the deal value when the deal value falls within the min–max threshold.</td>
            <td>Deal ≥ RM 0 → earn 5% of deal value</td>
          </tr>
          <tr>
            <td><span class="badge bg-warning text-dark">tier</span></td>
            <td>Pays a percentage of the deal value when the agent's <em>total approved sales for the month</em> falls within the min–max threshold.</td>
            <td>Monthly total RM 10k–RM 25k → earn 4% kicker on each deal</td>
          </tr>
        </tbody>
      </table>
    </div>
    <h6 class="fw-semibold mb-2">Rule Fields</h6>
    <div class="table-responsive">
      <table class="table table-hover table-sm mb-0">
        <thead class="table-light">
          <tr><th>Field</th><th>Description</th></tr>
        </thead>
        <tbody>
          <?php
          $ruleRows = [
              ['Rule Name',      'A short descriptive label, e.g. "Standard Commission" or "Tier Gold".'],
              ['Rule Type',      'flat, percentage, or tier (see above).'],
              ['Rate Value',     'The amount in RM (flat) or percentage rate (percentage / tier).'],
              ['Min Threshold',  'Minimum deal value (or monthly total for tier) to trigger this rule. Set 0 for no minimum.'],
              ['Max Threshold',  'Maximum deal value (or monthly total for tier). Leave blank for no upper limit.'],
              ['Start Date',     'The date from which this rule applies. Deals closing on or after this date are eligible.'],
              ['End Date',       'Optional end date. Leave blank for an ongoing rule.'],
              ['Description',    'Optional notes explaining the purpose of the rule.'],
          ];
          ?>
          <?php foreach ($ruleRows as $r): ?>
          <tr>
            <td class="fw-semibold text-nowrap"><?= e($r[0]) ?></td>
            <td class="text-muted small"><?= e($r[1]) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="text-muted small mt-2 mb-0">
      <i class="bi bi-info-circle me-1"></i>
      Deleting a rule that already has ledger entries will <strong>deactivate</strong> it instead of hard-deleting, to preserve the history.
    </p>
  </div>
</div>

<!-- ── Run Calculation ───────────────────────────────────── -->
<div class="card shadow-sm mb-4">
  <div class="card-body">
    <h5 class="fw-bold mb-3"><i class="bi bi-calculator me-2 text-primary"></i>Run Calculation <span class="badge bg-secondary ms-1" style="font-size:.7rem">Admin / Manager</span></h5>
    <p class="text-muted small">
      The calculation engine evaluates every <strong>Approved</strong> deal in the selected month against all active incentive rules and creates ledger entries for each matching rule.
    </p>
    <ol class="small mb-2">
      <li>Go to <strong>Incentives → Calculate</strong>.</li>
      <li>Select the period (month) to process — quick-select buttons show periods that have approved deals.</li>
      <li>Click <strong>Run Calculation</strong>. The system skips deal + rule combinations that were already calculated, so it is safe to re-run.</li>
      <li>A deal gets <strong>one</strong> tier commission. If the agent's monthly sales have moved to another tier, a <em>pending</em> tier amount is replaced on the next run; approved or paid ones stay as they are.</li>
      <li>Review the results in the <strong>Ledger</strong>.</li>
    </ol>
    <p class="text-muted small mb-0">
      <i class="bi bi-info-circle me-1"></i>
      Tier rules use the agent's <em>cumulative approved sales for the month</em> to determine which tier applies, not the individual deal value.
    </p>
  </div>
</div>

<!-- ── Incentive Ledger ──────────────────────────────────── -->
<div class="card shadow-sm mb-4">
  <div class="card-body">
    <h5 class="fw-bold mb-3"><i class="bi bi-journal-text me-2 text-primary"></i>Incentive Ledger</h5>
    <p class="text-muted small">
      The ledger shows every incentive entry created by the calculation engine. Agents see only their own entries. Admin/Manager see all agents and can filter by period, agent, or status.
    </p>
    <div class="table-responsive">
      <table class="table table-bordered table-sm mb-0">
        <thead class="table-light">
          <tr><th>Status</th><th>Meaning</th></tr>
        </thead>
        <tbody>
          <tr><td><span class="badge bg-warning text-dark">pending</span></td><td>Calculated but not yet in a payout batch.</td></tr>
          <tr><td><span class="badge bg-success">approved</span></td><td>Included in a draft payout batch.</td></tr>
          <tr><td><span class="badge bg-danger">rejected</span></td><td>Manually overridden and excluded from payouts.</td></tr>
          <tr><td><span class="badge bg-primary">paid</span></td><td>Payout batch has been completed.</td></tr>
        </tbody>
      </table>
    </div>
    <p class="text-muted small mt-2 mb-0">Admin/Manager can individually approve or reject ledger entries before creating a payout batch.</p>
  </div>
</div>

<!-- ── Payouts ────────────────────────────────────────────── -->
<div class="card shadow-sm mb-4">
  <div class="card-body">
    <h5 class="fw-bold mb-3"><i class="bi bi-cash-stack me-2 text-primary"></i>Payout Batches <span class="badge bg-secondary ms-1" style="font-size:.7rem">Admin / Manager</span></h5>
    <p class="text-muted small">A payout batch groups all approved incentives for a period into a single payment run.</p>
    <ol class="small mb-3">
      <li>Go to <strong>Payouts → New Batch</strong>.</li>
      <li>Select the period. Periods with pending incentives are highlighted.</li>
      <li>Click <strong>Create Batch</strong> — every incentive for that period not yet in a batch (pending, or approved on the Ledger) is locked into it as <em>approved</em>.</li>
      <li>Review the batch. Use <strong>Export CSV</strong> to download the payout sheet, with each agent's IC, bank and account number. It holds only this batch's entries.</li>
      <li>Once payment is confirmed, click <strong>Complete</strong> — all incentives move to <em>paid</em> and the linked deals are marked <em>Paid</em>.</li>
      <li>To undo before completing, click <strong>Cancel</strong> — incentives return to <em>pending</em>.</li>
    </ol>
    <div class="table-responsive">
      <table class="table table-bordered table-sm mb-0">
        <thead class="table-light">
          <tr><th>Batch Status</th><th>Meaning</th></tr>
        </thead>
        <tbody>
          <tr><td><span class="badge bg-warning text-dark">draft</span></td><td>Created but not yet completed. Can still be cancelled.</td></tr>
          <tr><td><span class="badge bg-success">completed</span></td><td>Payment confirmed. All linked incentives are marked paid.</td></tr>
          <tr><td><span class="badge bg-danger">cancelled</span></td><td>Voided. Incentives returned to pending.</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Teams -->
<div class="card shadow-sm mb-4">
  <div class="card-body">
    <h5 class="fw-bold mb-3"><i class="bi bi-diagram-3 me-2 text-primary"></i>Teams <span class="badge bg-secondary ms-1" style="font-size:.7rem">Admin / Manager</span></h5>
    <ul class="small text-muted mb-0">
      <li>The <strong>Teams</strong> page lists each team, its manager and members. By default only <strong>Admin</strong> can add, edit or delete a team; a Manager can look (these are separate permissions under Roles).</li>
      <li>To put someone in a team, go to <strong>Agents</strong>, edit the user and tick the <strong>Teams</strong>. One person can be in several; <strong>All teams</strong> ticks every team that exists now (tick again after adding a new team).</li>
      <li>A team with members cannot be deleted. A team does not change fees or payouts.</li>
      <li><strong>Private quotations</strong> (Admin, on the team form): quotations of a ticked company are hidden from Agents outside that team, in the deal form lookup and in the deal list. A company ticked on no team is open to every Agent. Admin and Manager see all.</li>
    </ul>
  </div>
</div>

<!-- ── Agents ─────────────────────────────────────────────── -->
<div class="card shadow-sm mb-4">
  <div class="card-body">
    <h5 class="fw-bold mb-3"><i class="bi bi-people me-2 text-primary"></i>Agents Module <span class="badge bg-secondary ms-1" style="font-size:.7rem">Admin / Manager</span></h5>
    <p class="text-muted small">Manage salesperson accounts. Each agent can log in to view their own deals and earnings.</p>
    <div class="table-responsive">
      <table class="table table-hover table-sm mb-0">
        <thead class="table-light">
          <tr><th>Field</th><th>Description</th><th>Example</th></tr>
        </thead>
        <tbody>
          <?php
          $agentRows = [
              ['Name',     'Full name of the agent.',                           'Alice Sales'],
              ['IC No',      'Optional. IC or passport number.',                  '900101-14-5678'],
              ['Contact No', 'Optional. Also shown in the user list.',            '012-345 6789'],
              ['Address',    'Optional. Home or mailing address.',                '12, Jalan Contoh, 43000 Kajang'],
              ['Bank / Account No', 'Optional, but needed for payment: shown on the payout batch and in its CSV.', 'Maybank 1140 1234 5678'],
              ['Email',    'Contact email. Can also be used to sign in.',       'alice@company.com'],
              ['Username', 'Optional. Lets the user sign in with a short name instead of the email. 3-50 letters, numbers, dot, dash or underscore; must be unique.', 'alice.sales'],
              ['Role',     'Agent, Manager, or Admin.',                         'Agent'],
              ['Team',     'Optional team grouping for reporting.',              'North Region'],
              ['Password', 'Set on create. Agent can request a reset from Admin.', '—'],
          ];
          ?>
          <?php foreach ($agentRows as $r): ?>
          <tr>
            <td class="fw-semibold text-nowrap"><?= e($r[0]) ?></td>
            <td class="text-muted small"><?= e($r[1]) ?></td>
            <td class="text-muted text-nowrap"><?= e($r[2]) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- ── Typical Workflow ───────────────────────────────────── -->
<div class="card shadow-sm mb-4">
  <div class="card-body">
    <h5 class="fw-bold mb-3"><i class="bi bi-arrow-repeat me-2 text-primary"></i>Typical Monthly Workflow</h5>
    <ol class="mb-0">
      <li class="mb-1"><strong>Agents</strong> submit deals during the month via <em>Deals → New Deal</em>.</li>
      <li class="mb-1"><strong>Manager / Admin</strong> approves deals as they come in via the Deals list.</li>
      <li class="mb-1">At month end, <strong>Admin / Manager</strong> goes to <em>Incentives → Calculate</em>, selects the month, and clicks <strong>Run Calculation</strong>.</li>
      <li class="mb-1">Review the <strong>Ledger</strong> — adjust individual entries if needed (approve/reject overrides).</li>
      <li class="mb-1">Go to <strong>Payouts → New Batch</strong>, create a batch for the month.</li>
      <li class="mb-1"><strong>Export CSV</strong> to process payments externally.</li>
      <li class="mb-0">Once paid, click <strong>Complete</strong> on the batch to lock everything as paid.</li>
    </ol>
  </div>
</div>
