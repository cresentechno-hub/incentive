<?php

/** Quotations imported from the Job Order system. Everyone can browse (Agents: their teams only); "Update now" is Admin / Manager. */
class QuotationController
{
    public function index(mixed $id = null): void
    {
        Auth::require();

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
            if (Auth::isAgent()) {
                $row['deals'] = array_values(array_filter($row['deals'], static fn (array $d): bool => (int) $d['agent_id'] === (int) Auth::id()));
            }
        }
        unset($row);
        $configured = JobOrderClient::isConfigured();

        $companies = array_values(array_filter(QuotationAccess::knownCompanies(), [QuotationAccess::class, 'canSee']));

        $payments = PaymentIncentive::available();

        render('quotations/index', compact('filters', 'list', 'status', 'ready', 'configured', 'companies', 'payments'));
    }

    /** A Manager records when the client paid; the payment incentive is worked out from it. */
    public function paymentDate(mixed $id = null): void
    {
        Auth::require('Admin', 'Manager');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('quotations');
        }
        Security::requireCsrf();

        $q = PaymentIncentive::available() ? JobQuotation::find((int) $id) : null;
        if (!$q) {
            redirectBack('quotations');
        }
        $date = trim((string) ($_POST['payment_date'] ?? ''));
        $today = (string) Database::fetch('SELECT CURDATE() AS d')['d'];     // database clock: PHP may be on UTC
        $no = $q['quotation_no'];

        if ($date !== '' && !Security::validateDate($date)) {
            Session::flash('danger', "$no: that is not a valid date.");
        } elseif ($date !== '' && $date > $today) {
            Session::flash('danger', "$no: the payment date cannot be in the future.");
        } elseif ($date !== '' && !$q['created_date']) {
            Session::flash('danger', "$no has no posting date yet. Update the quotations first.");
        } elseif ($date !== '' && $date < $q['created_date']) {
            Session::flash('danger', "$no: the payment date is before the posting date " . date('d M Y', strtotime($q['created_date'])) . '.');
        } elseif (PaymentIncentive::quotationLocked($no)) {
            Session::flash('danger', "$no: its payment incentive is already in a payout batch or paid, so the date cannot be changed.");
        } else {
            JobQuotation::update((int) $q['id'], [
                'payment_date'   => $date === '' ? null : $date,
                'payment_set_by' => Auth::id(),
                'payment_set_at' => date('Y-m-d H:i:s'),
            ]);
            AuditLog::record('PAYMENT_DATE_SET', 'job_quotations', (int) $q['id'], ['payment_date' => $q['payment_date']], ['payment_date' => $date ?: null]);
            PaymentIncentive::syncQuotation($no);
            Session::flash('success', $date === ''
                ? "$no: payment date removed."
                : sprintf('%s: paid after %d day(s). The incentive is listed once its deal is approved, and waits for your approval.', $no, PaymentIncentive::days($q['created_date'], $date)));
        }
        redirectBack('quotations');
    }

    public function sync(mixed $id = null): void
    {
        Auth::require('Admin', 'Manager');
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
