<?php

class DealController
{
    public function index(mixed $id = null): void
    {
        Auth::require();

        $filters = [
            'status'   => Security::sanitize($_GET['status']   ?? ''),
            'period'   => Security::sanitize($_GET['period']   ?? ''),
            'search'   => Security::sanitize($_GET['search']   ?? ''),
            'agent_id' => Security::int($_GET['agent_id']       ?? 0),
        ];

        // Agents only see their own deals
        if (Auth::isAgent()) {
            $filters['agent_id'] = Auth::id();
        }

        $deals  = Deal::getAllWithAgents($filters);
        $agents = Auth::can('Admin', 'Manager') ? User::getAgents() : [];
        $quotations = JobQuotation::forDeals($deals);   // invoice no etc. from the daily Job Order import

        render('deals/index', compact('deals', 'filters', 'agents', 'quotations'));
    }

    public function create(mixed $id = null): void
    {
        Auth::require();
        $agents = Auth::can('Admin', 'Manager') ? User::getAgents() : [];

        // "Log deal" on the Quotations page: start the form with that quotation filled in.
        $deal = null;
        $quotationId = Security::int($_GET['quotation'] ?? 0);
        if ($quotationId > 0 && JobQuotation::available()) {
            $q = JobQuotation::find($quotationId);
            if ($q && QuotationAccess::canSee($q['company'])) {
                $deal = [
                    'client_name'     => $q['client_name'],
                    'product_service' => $q['quotation_no'],
                    'deal_value'      => $q['quotation_value'],
                ];
            }
        }
        render('deals/form', ['deal' => $deal, 'agents' => $agents]);
    }

    public function store(mixed $id = null): void
    {
        Auth::require();
        Security::requireCsrf();

        $errors = array_merge(
            $this->validate($_POST),
            $this->quotationTaken(Security::sanitize($_POST['product_service'] ?? ''))
        );

        if (!empty($errors)) {
            $agents = Auth::can('Admin', 'Manager') ? User::getAgents() : [];
            render('deals/form', ['deal' => $_POST, 'agents' => $agents, 'errors' => $errors]);
            return;
        }

        $agentId = Auth::isAgent()
            ? Auth::id()
            : Security::int($_POST['agent_id'] ?? 0);

        $dealId = Deal::insert([
            'agent_id'        => $agentId,
            'client_name'     => Security::sanitize($_POST['client_name']),
            'product_service' => Security::sanitize($_POST['product_service'] ?? ''),
            'deal_value'      => Security::float($_POST['deal_value']),
            'closing_date'    => date('Y-m-d'),
            'status'          => 'Pending',
            'notes'           => Security::sanitize($_POST['notes'] ?? ''),
        ]);

        AuditLog::record('DEAL_CREATED', 'deals', $dealId, [], [
            'client_name' => Security::sanitize($_POST['client_name']),
            'deal_value'  => Security::float($_POST['deal_value']),
        ]);

        Session::flash('success', 'Deal logged successfully.');
        redirect('deals');
    }

    /**
     * JSON for the Quotation No lookup on the deal form: quotations from the Job Order system matching ?q=
     * (the secret key stays on the server; the browser only ever sees quotation info). Read-only.
     */
    public function quotations(mixed $id = null): void
    {
        Auth::require();
        header('Content-Type: application/json');
        header('Cache-Control: no-store');

        $q = trim((string)($_GET['q'] ?? ''));
        $live = JobOrderClient::isConfigured();
        if (!$live && !JobQuotation::available()) {
            echo json_encode(['configured' => false, 'items' => [], 'errors' => []]);
            return;
        }

        // Nothing (or one letter) typed: the dropdown list, from the imported copy.
        // Two letters or more: ask the Job Order system, so today's quotations are found too.
        $errors = [];
        if (mb_strlen($q) < 2 || !$live) {
            $items = JobQuotation::choices($q);
        } else {
            // only the companies this person's teams may see are asked at all
            $sources = array_values(array_filter(JobOrderClient::sources(), static fn (array $s): bool => QuotationAccess::canSee($s['name'])));
            $res    = JobOrderClient::search($q, 12, $sources);
            $items  = $res['items'];
            $errors = $res['errors'];
            if (!$items && $errors) {
                $items = JobQuotation::choices($q);      // system unreachable: use the imported copy
            }
        }

        // How many deals already carry each quotation no (so nobody logs the same quotation twice by accident).
        if ($items) {
            $nos  = array_values(array_unique(array_column($items, 'quotation_no')));
            $in   = implode(',', array_fill(0, count($nos), '?'));
            $rows = Database::fetchAll("SELECT product_service, COUNT(*) AS n FROM deals WHERE product_service IN ($in) AND status <> 'Rejected' GROUP BY product_service", $nos);
            $counts = [];
            foreach ($rows as $r) {
                $counts[strtoupper((string)$r['product_service'])] = (int)$r['n'];
            }
            foreach ($items as &$it) {
                $it['existing_deals'] = $counts[strtoupper($it['quotation_no'])] ?? 0;
            }
            unset($it);
        }

        echo json_encode(['configured' => true, 'items' => $items, 'errors' => $errors]);
    }

    public function edit(mixed $id = null): void
    {
        Auth::require();
        $deal = Deal::getWithAgent((int)$id);
        if (!$deal) { redirect('deals'); }

        if (Auth::isAgent() && (int)$deal['agent_id'] !== Auth::id()) {
            http_response_code(403);
            render('errors/403');
            return;
        }
        $this->refuseIfLocked($deal);

        $agents = Auth::can('Admin', 'Manager') ? User::getAgents() : [];
        render('deals/form', compact('deal', 'agents'));
    }

    public function update(mixed $id = null): void
    {
        Auth::require();
        Security::requireCsrf();

        $deal = Deal::getWithAgent((int)$id);
        if (!$deal) { redirect('deals'); }

        if (Auth::isAgent() && (int)$deal['agent_id'] !== Auth::id()) {
            http_response_code(403);
            render('errors/403');
            return;
        }
        $this->refuseIfLocked($deal);

        $errors = $this->validate($_POST);
        $quotationNo = Security::sanitize($_POST['product_service'] ?? '');
        if (strcasecmp($quotationNo, (string)$deal['product_service']) !== 0) {
            $errors = array_merge($errors, $this->quotationTaken($quotationNo, (int)$id));
        }
        if (!empty($errors)) {
            $agents = Auth::can('Admin', 'Manager') ? User::getAgents() : [];
            render('deals/form', ['deal' => array_merge($deal, $_POST), 'agents' => $agents, 'errors' => $errors]);
            return;
        }

        $oldValues = $deal;
        $updates   = [
            'client_name'     => Security::sanitize($_POST['client_name']),
            'product_service' => Security::sanitize($_POST['product_service'] ?? ''),
            'deal_value'      => Security::float($_POST['deal_value']),
            'notes'           => Security::sanitize($_POST['notes'] ?? ''),
        ];
        if (Auth::can('Admin', 'Manager')) {
            $updates['agent_id'] = Security::int($_POST['agent_id'] ?? $deal['agent_id']);
        }

        Deal::update((int)$id, $updates);
        AuditLog::record('DEAL_UPDATED', 'deals', (int)$id, $oldValues, $updates);
        PaymentIncentive::syncDeal((int)$id);

        Session::flash('success', 'Deal updated.');
        redirect('deals');
    }

    public function approve(mixed $id = null): void
    {
        Auth::require('Admin', 'Manager');
        Security::requireCsrf();

        $deal = Deal::find((int)$id);
        $twin = $deal ? Deal::withQuotation((string)$deal['product_service'], (int)$id, ['Approved', 'Paid']) : null;
        if ($deal && $deal['status'] === 'Pending' && $twin) {
            DuplicateAlert::blocked("approve deal #$id", (string)$deal['product_service'], (int)$twin['id']);
            Session::flash('danger', sprintf('Not approved: quotation %s is already on deal #%d (%s). One quotation can be paid once only.', $deal['product_service'], $twin['id'], $twin['status']));
        } elseif ($deal && $deal['status'] === 'Pending') {
            Deal::update((int)$id, [
                'status'      => 'Approved',
                'approved_by' => Auth::id(),
                'approved_at' => date('Y-m-d H:i:s'),
            ]);
            AuditLog::record('DEAL_APPROVED', 'deals', (int)$id);
            PaymentIncentive::syncDeal((int)$id);
            Session::flash('success', 'Deal approved.');
        }
        redirectBack('deals');
    }

    public function reject(mixed $id = null): void
    {
        Auth::require('Admin', 'Manager');
        Security::requireCsrf();

        $deal = Deal::find((int)$id);
        if ($deal && $deal['status'] === 'Pending') {
            Deal::update((int)$id, ['status' => 'Rejected']);
            AuditLog::record('DEAL_REJECTED', 'deals', (int)$id);
            Session::flash('warning', 'Deal rejected.');
        }
        redirectBack('deals');
    }

    public function delete(mixed $id = null): void
    {
        Auth::require('Admin');
        Security::requireCsrf();

        $deal = Deal::find((int)$id);
        if ($deal) {
            AuditLog::record('DEAL_DELETED', 'deals', (int)$id, $deal);
            PaymentIncentive::forget((int)$id);
            Deal::delete((int)$id);
            Session::flash('success', 'Deal deleted.');
        }
        redirect('deals');
    }

    private function refuseIfLocked(array $deal): void
    {
        if (Deal::lockedForUser($deal)) {
            Session::flash('warning', 'This deal is ' . $deal['status'] . ' and can no longer be changed. Ask a Manager if something is wrong.');
            redirect('deals');
        }
    }

    /** @return string[] an error when another deal already has this quotation. Agents are not told whose it is. */
    private function quotationTaken(string $quotationNo, int $exceptId = 0): array
    {
        if (QuotationAccess::belongsToOtherTeam($quotationNo)) {
            return ["Quotation No $quotationNo belongs to another team. Ask an Admin if that is wrong."];
        }
        $other = Deal::withQuotation($quotationNo, $exceptId);
        if (!$other) {
            return [];
        }
        DuplicateAlert::blocked($exceptId ? "change deal #$exceptId" : 'log a new deal', $quotationNo, (int)$other['id']);
        $where = Auth::isAgent() ? 'another deal. Ask a Manager if that is wrong' : 'deal #' . $other['id'];
        return ["Quotation No $quotationNo is already logged on $where."];
    }

    // ─── Validation ──────────────────────────────────────────

    private function validate(array $data): array
    {
        $errors = [];

        if (empty(trim($data['client_name'] ?? ''))) {
            $errors[] = 'Client name is required.';
        }
        if (!Security::validatePositiveNumber($data['deal_value'] ?? '')) {
            $errors[] = 'Deal value must be a positive number.';
        }
        return $errors;
    }
}
