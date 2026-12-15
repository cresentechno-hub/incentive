<?php

/**
 * Manager Review: go through deals before Calculate - correct them, set the payment date and this deal's %, approve.
 */
class ReviewController
{
    private const LIMIT = 300;

    public function index(mixed $id = null): void
    {
        Auth::requirePermission('review.view');

        $filters = [
            'show'     => ($_GET['show'] ?? '') === 'all' ? 'all' : 'todo',
            'period'   => Security::sanitize($_GET['period'] ?? ''),
            'agent_id' => Security::int($_GET['agent_id'] ?? 0),
        ];
        $where = ['1=1'];
        $params = [];
        if ($filters['show'] === 'todo') {
            // still to do: the deal is Pending, or its payment incentive is not approved
            $where[] = PaymentIncentive::available()
                ? "(d.status = 'Pending' OR EXISTS (SELECT 1 FROM agent_incentives ai JOIN incentive_rules ir ON ir.id = ai.rule_id
                    WHERE ai.deal_id = d.id AND ir.rule_type = 'payment' AND ai.status = 'pending' AND ai.payout_batch_id IS NULL))"
                : "d.status = 'Pending'";
        }
        if (preg_match('/^\d{4}-\d{2}$/', $filters['period'])) {
            $where[] = "DATE_FORMAT(d.closing_date,'%Y-%m') = ?";
            $params[] = $filters['period'];
        }
        if ($filters['agent_id'] > 0) {
            $where[] = 'd.agent_id = ?';
            $params[] = $filters['agent_id'];
        }

        $rows = Database::fetchAll(
            'SELECT d.*, u.name AS agent_name FROM deals d JOIN users u ON u.id = d.agent_id
             WHERE ' . implode(' AND ', $where) . ' ORDER BY d.closing_date, d.id LIMIT ' . self::LIMIT,
            $params
        );
        foreach ($rows as &$r) {
            $r += $this->payment($r);
        }
        unset($r);

        $agents = User::getAgents();
        $limit = self::LIMIT;
        render('review/index', compact('rows', 'filters', 'agents', 'limit'));
    }

    public function open(mixed $id = null): void
    {
        Auth::requirePermission('review.view');
        $deal = Deal::getWithAgent((int) $id);
        if (!$deal) {
            redirect('review');
        }
        $this->form($deal);
    }

    /** "Save" or "Save & Approve". Everything is checked before anything is written. */
    public function save(mixed $id = null): void
    {
        Auth::requirePermission('review.edit');
        $deal = Deal::getWithAgent((int) $id);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$deal) {
            redirect('review');
        }
        Security::requireCsrf();
        $dealId = (int) $deal['id'];

        $client = Security::sanitize($_POST['client_name'] ?? '');
        $quotationNo = Security::sanitize($_POST['product_service'] ?? '');
        $value = trim((string) ($_POST['deal_value'] ?? ''));
        $agentId = Security::int($_POST['agent_id'] ?? $deal['agent_id']);
        $rateText = trim((string) ($_POST['rate'] ?? ''));
        $date = trim((string) ($_POST['payment_date'] ?? ''));
        $dealDate = trim((string) ($_POST['closing_date'] ?? ''));
        $dealDate = $dealDate === '' ? (string) $deal['closing_date'] : $dealDate;

        $errors = [];
        if ($dealDate !== (string) $deal['closing_date']) {
            // later of the two clocks, so today is never refused
            $today = max(date('Y-m-d'), (string) Database::fetch('SELECT CURDATE() AS d')['d']);
            if (!Security::validateDate($dealDate)) {
                $errors[] = 'The deal date is not a valid date.';
            } elseif ($dealDate > $today) {
                $errors[] = 'The deal date cannot be in the future.';
            }
        }
        if ($client === '') {
            $errors[] = 'Client name is required.';
        }
        if (!is_numeric($value) || (float) $value <= 0) {
            $errors[] = 'Deal value must be above 0.';
        }
        if (!in_array($agentId, array_map('intval', array_column(User::getAgents(), 'id')), true) && $agentId !== (int) $deal['agent_id']) {
            $errors[] = 'Choose an agent.';
        }
        $newQuotation = strcasecmp($quotationNo, (string) $deal['product_service']) !== 0;
        if ($newQuotation) {
            $errors = array_merge($errors, Deal::quotationErrors($quotationNo, $dealId));
        }
        if ($rateText !== '' && (!is_numeric($rateText) || (float) $rateText <= 0 || (float) $rateText > 100)) {
            $errors[] = 'The rate must be above 0 and not more than 100%, or empty for the default.';
        }

        $entry = PaymentIncentive::available() ? PaymentIncentive::forDeal($dealId) : null;
        $locked = PaymentIncentive::locked($entry);
        $rate = $rateText === '' || !is_numeric($rateText) ? null : (float) $rateText;

        // The date box belongs to the quotation that was on screen, so it is ignored when the number is changed.
        $q = $newQuotation ? null : PaymentIncentive::quotationFor((string) $deal['product_service']);
        $dateChanged = $q && !$locked && Auth::allows('quotations.payment_date') && $date !== (string) ($q['payment_date'] ?? '');   // whoever may enter payment dates; others only see it
        if ($dateChanged && ($error = PaymentIncentive::dateError($q, $date))) {
            $errors[] = $error;
        }

        if ($errors) {
            $this->form(array_merge($deal, ['client_name' => $client, 'product_service' => $deal['product_service'], 'deal_value' => $value]), $errors);
            return;
        }

        $updates = [
            'client_name'     => $client,
            'product_service' => $quotationNo,
            'deal_value'      => (float) $value,
            'agent_id'        => $agentId,
            'closing_date'    => $dealDate,
            'notes'           => Security::sanitize($_POST['notes'] ?? ''),
        ];
        Deal::update($dealId, $updates);
        AuditLog::record('DEAL_UPDATED', 'deals', $dealId, $deal, $updates);
        if ($dateChanged) {
            PaymentIncentive::saveDate($q, $date);
        }
        PaymentIncentive::syncDeal($dealId);

        if (!$locked && PaymentIncentive::rateAvailable()) {
            // typing the default is the same as leaving it empty
            $current = PaymentIncentive::quotationFor($quotationNo);
            if ($rate !== null && $current && $current['payment_date'] && $current['created_date']) {
                $rule = PaymentIncentive::ruleFor(PaymentIncentive::days($current['created_date'], $current['payment_date']));
                if ($rule && (float) $rule['rate_value'] === $rate) {
                    $rate = null;
                }
            }
            PaymentIncentive::setDealRate($dealId, $rate);
        }

        if ($newQuotation) {
            Session::flash('warning', 'The quotation number changed: check the payment date of the new quotation.');
        }

        if (($_POST['action'] ?? '') === 'approve' && !Auth::allows('review.approve')) {
            Session::flash('warning', "Deal #$dealId saved. You may not approve deals.");
            redirect('review/open/' . $dealId);
        }
        if (($_POST['action'] ?? '') !== 'approve' || $newQuotation) {
            Session::flash('success', "Deal #$dealId saved.");
            redirect('review/open/' . $dealId);
        }

        if ($deal['status'] === 'Pending' && ($error = Deal::approve($dealId))) {
            Session::flash('danger', $error);
            redirect('review/open/' . $dealId);
        }
        $entry = PaymentIncentive::available() ? PaymentIncentive::forDeal($dealId) : null;
        if ($entry && $entry['status'] === 'pending' && PaymentIncentive::approve((int) $entry['id'])) {
            $entry = PaymentIncentive::forDeal($dealId);
            Session::flash('success', sprintf('Deal #%d approved. Payment incentive %s%% = %s approved.', $dealId, PaymentIncentive::percent((float) $entry['rate_value']), money((float) $entry['earned_amount'])));
        } elseif (!$entry) {
            Session::flash('success', "Deal #$dealId approved. No payment incentive yet: it has no payment date.");
        } else {
            Session::flash('success', "Deal #$dealId approved.");
        }
        redirect('review');
    }

    /** A Pending deal is rejected; on an approved deal only its payment incentive is. */
    public function reject(mixed $id = null): void
    {
        Auth::requirePermission('review.approve');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('review');
        }
        Security::requireCsrf();

        $deal = Deal::find((int) $id);
        if ($deal && $deal['status'] === 'Pending') {
            Deal::update((int) $id, ['status' => 'Rejected']);
            AuditLog::record('DEAL_REJECTED', 'deals', (int) $id);
            PaymentIncentive::syncDeal((int) $id);
            Session::flash('warning', 'Deal #' . (int) $id . ' rejected.');
        } elseif ($deal && PaymentIncentive::available()) {
            $entry = PaymentIncentive::forDeal((int) $id);
            if ($entry && $entry['status'] === 'pending' && !PaymentIncentive::locked($entry)) {
                AgentIncentive::update((int) $entry['id'], ['status' => 'rejected', 'override_by' => Auth::id(), 'override_at' => date('Y-m-d H:i:s')]);
                AuditLog::record('INCENTIVE_REJECTED', 'agent_incentives', (int) $entry['id']);
                Session::flash('warning', 'Payment incentive of deal #' . (int) $id . ' rejected.');
            }
        }
        redirect('review');
    }

    private function form(array $deal, array $errors = []): void
    {
        $payment = $this->payment($deal);
        $others = (new IncentiveCalculator())->preview(array_merge($deal, ['deal_value' => (float) $deal['deal_value']]));
        $calculated = array_values(array_filter(
            AgentIncentive::getLedger(['agent_id' => (int) $deal['agent_id']]),
            static fn (array $l): bool => (int) $l['deal_id'] === (int) $deal['id'] && $l['rule_type'] !== 'payment'
        ));
        $agents = User::getAgents();
        $canRate = PaymentIncentive::rateAvailable();
        render('review/open', compact('deal', 'payment', 'others', 'calculated', 'agents', 'canRate', 'errors'));
    }

    /**
     * Where a deal stands on the payment-date incentive.
     *
     * @return array{quotation: ?array, days: ?int, default_rate: ?float, rate: ?float, own_rate: ?float, entry: ?array, locked: bool}
     */
    private function payment(array $deal): array
    {
        $q = PaymentIncentive::quotationFor((string) $deal['product_service']);
        $entry = PaymentIncentive::available() ? PaymentIncentive::forDeal((int) $deal['id']) : null;
        $days = $q && $q['payment_date'] && $q['created_date'] ? PaymentIncentive::days($q['created_date'], $q['payment_date']) : null;
        $rule = $days === null ? null : PaymentIncentive::ruleFor($days);
        $default = $rule ? (float) $rule['rate_value'] : null;
        $own = isset($deal['incentive_rate']) ? (float) $deal['incentive_rate'] : null;

        return [
            'quotation'    => $q,
            'days'         => $days,
            'default_rate' => $default,
            'own_rate'     => $own,
            'rate'         => $entry ? (float) $entry['rate_value'] : ($own ?? $default),
            'entry'        => $entry,
            'locked'       => PaymentIncentive::locked($entry),
        ];
    }
}
