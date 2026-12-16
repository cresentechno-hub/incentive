<?php

/** Quotations imported from the Job Order system. Everyone can browse (Agents: their teams only); "Update now" is Admin / Manager; the payment date is for whoever has that permission (see Roles). */
class QuotationController
{
    public function index(mixed $id = null): void
    {
        Auth::requirePermission('quotations.view');

        $filters = [
            'search' => Security::sanitize($_GET['search'] ?? ''),
            'show'   => Security::sanitize($_GET['show'] ?? ''),
            'company' => Security::sanitize($_GET['company'] ?? ''),
        ];
        $ready = JobQuotation::available();
        $list = $ready
            ? JobQuotation::listing($filters, Security::int($_GET['page'] ?? 1))
            : ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1];
        $status = $ready ? JobQuotation::syncStatus() : [];

        // "taken" counts everybody's deals; an Agent is then only shown their own, never whose the others are
        foreach ($list['rows'] as &$row) {
            $row['taken'] = (bool) array_filter($row['deals'], static fn (array $d): bool => $d['status'] !== 'Rejected');
            if (Auth::allows('deals.view_all')) {
                // everybody's deals
            } elseif (Auth::allows('deals.view_own')) {
                $row['deals'] = array_values(array_filter($row['deals'], static fn (array $d): bool => (int) $d['agent_id'] === (int) Auth::id()));
            } else {
                $row['deals'] = [];                          // without deal permissions: quotations only, never who logged them or what they earn
            }
        }
        unset($row);
        $configured = JobOrderClient::isConfigured();

        $companies = array_values(array_filter(QuotationAccess::knownCompanies(), [QuotationAccess::class, 'canSee']));

        $payments = PaymentIncentive::available();
        $canDelete = $ready && JobQuotation::deleteAvailable() && Auth::allows('quotations.delete');

        render('quotations/index', compact('filters', 'list', 'status', 'ready', 'configured', 'companies', 'payments', 'canDelete'));
    }

    /** Admin, or a role given the permission, records when the client paid; the payment incentive is worked out from it. */
    public function paymentDate(mixed $id = null): void
    {
        Auth::requirePermission('quotations.payment_date');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('quotations');
        }
        Security::requireCsrf();

        $q = PaymentIncentive::available() ? JobQuotation::find((int) $id) : null;
        if (!$q) {
            redirectBack('quotations');
        }
        $date = trim((string) ($_POST['payment_date'] ?? ''));
        $no = $q['quotation_no'];

        if ($error = PaymentIncentive::dateError($q, $date)) {
            Session::flash('danger', $error);
        } else {
            PaymentIncentive::saveDate($q, $date);
            Session::flash('success', $date === ''
                ? "$no: payment date removed."
                : sprintf('%s: paid after %d day(s). Saved.', $no, PaymentIncentive::days($q['created_date'], $date))
                    . (!Auth::allows('ledger.approve') ? '' : ' The incentive is listed once its deal is approved, and waits for a Manager to approve it.'));
        }
        redirectBack('quotations');
    }

    /** Hides a quotation for good. Refused while a deal that still counts uses it; the daily import does not bring it back. */
    public function delete(mixed $id = null): void
    {
        Auth::requirePermission('quotations.delete');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('quotations');
        }
        Security::requireCsrf();

        $q = JobQuotation::deleteAvailable() ? JobQuotation::find((int) $id) : null;
        // another team's private quotation is as good as not there for someone who may not see it
        if (!$q || $q['removed_at'] !== null || !QuotationAccess::canSee($q['company'])) {
            Session::flash('warning', JobQuotation::deleteAvailable() ? 'That quotation is not in the list.' : 'Deleting quotations needs database change 011 (see deploy/QUOTATION_SYNC.md).');
            redirectBack('quotations');
        }
        if ($error = JobQuotation::deleteBlocker($q)) {
            Session::flash('danger', $error);
            redirectBack('quotations');
        }

        JobQuotation::remove($q);
        Session::flash('success', $q['quotation_no'] . ' deleted. It will not come back with the daily update.');
        redirectBack('quotations');
    }

    public function sync(mixed $id = null): void
    {
        Auth::requirePermission('quotations.sync');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('quotations');
        }
        Security::requireCsrf();

        if (!JobQuotation::available() || !JobOrderClient::isConfigured()) {
            Session::flash('warning', 'The Job Order import is not set up yet.');
            redirect('quotations');
        }

        set_time_limit(300);
        foreach (QuotationSync::run() as $r) {
            if (!QuotationAccess::canSee($r['company'])) {
                continue;
            }
            if ($r['error'] !== null) {
                Session::flash('danger', $r['company'] . ': ' . $r['error']);
                continue;
            }
            Session::flash('success', sprintf('%s: %d quotation(s), %d new.', $r['company'], $r['total'], $r['new']));
            if ($r['warning'] !== null) {
                Session::flash('warning', $r['company'] . ': ' . $r['warning']);
            }
        }
        redirect('quotations');
    }
}
