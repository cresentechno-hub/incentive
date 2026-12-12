<?php $isEdit   = !empty($deal['id']); ?>
<?php $pageTitle = $isEdit ? 'Edit Deal' : 'Log New Deal'; ?>

<div class="row justify-content-center">
<div class="col-lg-7">

<div class="d-flex align-items-center gap-2 mb-3">
  <a href="<?= url('deals') ?>" class="btn btn-sm btn-outline-secondary">
    <i class="bi bi-arrow-left"></i>
  </a>
  <h4 class="fw-bold mb-0"><?= $pageTitle ?></h4>
</div>

<?php if (!empty($errors)): ?>
<div class="alert alert-danger py-2">
  <ul class="mb-0 ps-3">
    <?php foreach ($errors as $e): ?>
    <li><?= e($e) ?></li>
    <?php endforeach; ?>
  </ul>
</div>
<?php endif; ?>

<div class="card shadow-sm">
  <div class="card-body">
    <form method="POST"
          action="<?= $isEdit ? url('deals/update/' . $deal['id']) : url('deals/store') ?>">
      <?= Security::csrfField() ?>

      <?php if (Auth::can('Admin','Manager') && !empty($agents)): ?>
      <div class="mb-3">
        <label class="form-label fw-medium">Agent <span class="text-danger">*</span></label>
        <select name="agent_id" class="form-select" required>
          <option value="">Select Agent…</option>
          <?php foreach ($agents as $a): ?>
          <option value="<?= $a['id'] ?>"
            <?= (string)($deal['agent_id'] ?? '') === (string)$a['id'] ? 'selected' : '' ?>>
            <?= e($a['name']) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php endif; ?>

      <div class="mb-3">
        <label class="form-label fw-medium">Client Name <span class="text-danger">*</span></label>
        <input type="text" name="client_name" class="form-control"
               value="<?= e($deal['client_name'] ?? '') ?>" required maxlength="150"
               placeholder="e.g. Acme Corporation">
      </div>

      <?php $lookup = JobOrderClient::isConfigured() || JobQuotation::available(); ?>
      <div class="mb-3 position-relative">
        <label class="form-label fw-medium">Quotation No</label>
        <?php if ($lookup): ?><div class="input-group"><?php endif; ?>
        <input type="text" name="product_service" id="quotation_no" class="form-control"
               value="<?= e($deal['product_service'] ?? '') ?>" maxlength="100"
               <?= $lookup ? 'autocomplete="off"' : '' ?>
               placeholder="<?= $lookup ? 'Choose from the list, or type to search' : 'e.g. Enterprise License' ?>">
        <?php if ($lookup): ?>
        <button type="button" class="btn btn-outline-secondary dropdown-toggle" id="quotation_toggle" aria-label="Show quotations"></button>
        </div>
        <?php endif; ?>
        <?php if ($lookup): ?>
        <div id="quotation_results" class="list-group position-absolute w-100 shadow" style="z-index:1050; display:none; max-height:280px; overflow:auto;"></div>
        <div id="quotation_hint" class="form-text">
          Click to choose a quotation, or type to search: the client name and quotation value are filled in
          (you can still change them). You can also type a number by hand.
        </div>
        <?php endif; ?>
      </div>

      <div class="row g-3 mb-3">
        <div class="col-sm-6">
          <label class="form-label fw-medium">Deal Value (RM) <span class="text-danger">*</span></label>
          <div class="input-group">
            <span class="input-group-text">RM</span>
            <input type="number" step="0.01" min="0" name="deal_value" class="form-control"
                   value="<?= e($deal['deal_value'] ?? '') ?>" required placeholder="0.00">
          </div>
        </div>
      </div>

      <div class="mb-4">
        <label class="form-label fw-medium">Notes</label>
        <textarea name="notes" class="form-control" rows="3"
                  placeholder="Optional deal notes or context…"><?= e($deal['notes'] ?? '') ?></textarea>
      </div>

      <div class="d-flex gap-2">
        <button type="submit" class="btn btn-primary px-4">
          <i class="bi bi-<?= $isEdit ? 'floppy' : 'plus-circle' ?> me-1"></i>
          <?= $isEdit ? 'Update Deal' : 'Log Deal' ?>
        </button>
        <a href="<?= url('deals') ?>" class="btn btn-outline-secondary">Cancel</a>
      </div>
    </form>
  </div>
</div>

</div>
</div>

<?php if ($lookup): ?>
<script>
// Quotation No lookup against the Job Order system (read-only). Typing still works without it.
(function () {
  var input   = document.getElementById('quotation_no');
  var box     = document.getElementById('quotation_results');
  var hint    = document.getElementById('quotation_hint');
  var client  = document.querySelector('input[name="client_name"]');
  var value   = document.querySelector('input[name="deal_value"]');
  var endpoint = <?= json_encode(url('deals/quotations')) ?>;
  var timer = null, seq = 0;
  var baseHint = hint.textContent;

  function money(n) { return 'RM ' + Number(n).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
  function close() { box.style.display = 'none'; box.textContent = ''; }

  function pick(it) {
    input.value = it.quotation_no;
    if (client) { client.value = it.customer_name; }
    if (value)  { value.value = Number(it.quotation_value).toFixed(2); }
    hint.className = 'form-text text-success';
    hint.textContent = 'Filled from the Job Order system' + (it.company ? ' (' + it.company + ')' : '') + ' - ' + it.quotation_no + ', ' + it.customer_name + ', ' + money(it.quotation_value) + '. You can still change them.';
    close();
  }

  function render(data) {
    box.textContent = '';
    if (data.errors && data.errors.length && !data.items.length) {
      hint.className = 'form-text text-warning';
      hint.textContent = 'The Job Order system could not be reached (' + data.errors.join('; ') + '). You can still type the quotation no by hand.';
      return;
    }
    hint.className = 'form-text';
    hint.textContent = baseHint;
    if (!data.items.length) {
      close();
      hint.textContent = input.value.trim() === ''
        ? 'No quotations to choose from. New ones appear after the daily import (or "Update now" on the Quotations page).'
        : 'No quotation matches. You can still type the number by hand.';
      return;
    }
    data.items.forEach(function (it) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'list-group-item list-group-item-action py-2';
      var line1 = document.createElement('div');
      line1.className = 'd-flex justify-content-between';
      var no = document.createElement('strong');
      no.textContent = it.quotation_no;
      var val = document.createElement('span');
      val.textContent = money(it.quotation_value);
      line1.appendChild(no); line1.appendChild(val);
      var line2 = document.createElement('div');
      line2.className = 'small text-muted';
      line2.textContent = it.customer_name + (it.subject ? ' - ' + it.subject : '') + (it.company ? '  [' + it.company + ']' : '');
      b.appendChild(line1); b.appendChild(line2);
      if (it.existing_deals > 0) {
        var warn = document.createElement('div');
        warn.className = 'small text-danger';
        warn.textContent = 'Already logged on a deal - it cannot be used again.';
        b.appendChild(warn);
      }
      if (/cancel/i.test(it.stage_name)) {
        var can = document.createElement('div');
        can.className = 'small text-danger';
        can.textContent = 'Job order stage: ' + it.stage_name;
        b.appendChild(can);
      }
      b.addEventListener('click', function () { pick(it); });
      box.appendChild(b);
    });
    box.style.display = 'block';
  }

  function load(q, delay) {
    clearTimeout(timer);
    var mine = ++seq;
    timer = setTimeout(function () {
      fetch(endpoint + '?q=' + encodeURIComponent(q), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (data) { if (mine === seq && data && data.items) { render(data); } })
        .catch(function () { /* not signed in / offline: typing still works */ });
    }, delay);
  }
  var toggle = document.getElementById('quotation_toggle');

  input.addEventListener('input', function () { load(input.value.trim(), 300); });
  input.addEventListener('click', function () { if (input.value.trim() === '') { load('', 0); } });
  toggle.addEventListener('click', function () {
    if (box.style.display === 'block') { close(); } else { load('', 0); }
  });
  document.addEventListener('click', function (e) { if (e.target !== input && e.target !== toggle && !box.contains(e.target)) { close(); } });
  input.addEventListener('keydown', function (e) { if (e.key === 'Escape') { close(); } });
})();
</script>
<?php endif; ?>
