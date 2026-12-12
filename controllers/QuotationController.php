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

        render('quotations/index', compact('filters', 'list', 'status', 'ready', 'configured', 'companies'));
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
