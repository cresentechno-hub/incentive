<?php

/**
 * Who may see which Job Order company's quotations.
 *  - A company ticked on one or more teams is private to the people in those teams.
 *  - A company ticked on no team is open to everyone.
 *  - Whoever has the "see other teams' quotations" permission (Admin, Manager, ...) sees everything; this limits the rest.
 * Names are compared in PHP (not joined in SQL), so table collations cannot matter.
 */
class QuotationAccess
{
    /** False until migration 005 is imported; nothing is restricted until then. */
    public static function available(): bool
    {
        static $ok = null;
        if ($ok === null) {
            $ok = Database::fetch("SHOW TABLES LIKE 'team_companies'") !== null;
        }
        return $ok;
    }

    /** @return string[] every company the system knows: configured, imported or already ticked */
    public static function knownCompanies(): array
    {
        $names = array_column(JobOrderClient::sources(), 'name');
        if (JobQuotation::available()) {
            $names = array_merge($names, array_column(Database::fetchAll('SELECT DISTINCT company FROM job_quotations'), 'company'));
        }
        if (self::available()) {
            $names = array_merge($names, array_column(Database::fetchAll('SELECT DISTINCT company FROM team_companies'), 'company'));
        }
        $names = array_values(array_unique(array_map('strval', $names)));
        natcasesort($names);
        return array_values($names);
    }

    /** @return string[] companies the signed-in user must NOT see */
    public static function hidden(): array
    {
        if (Auth::allows('quotations.all_teams') || !self::available()) {
            return [];
        }
        $private = array_column(Database::fetchAll('SELECT DISTINCT company FROM team_companies'), 'company');
        if (!$private) {
            return [];
        }
        $mine = [];
        foreach (Team::idsForUser((int) Auth::id()) as $teamId) {
            $mine = array_merge($mine, self::forTeam($teamId));
        }
        return array_values(array_udiff($private, $mine, 'strcasecmp'));
    }

    public static function canSee(string $company): bool
    {
        return !in_array(mb_strtolower($company), array_map('mb_strtolower', self::hidden()), true);
    }

    /** True when the quotation number is only found in companies this user may not see. */
    public static function belongsToOtherTeam(string $quotationNo): bool
    {
        $hidden = self::hidden();
        if ($quotationNo === '' || !$hidden) {
            return false;
        }
        if (JobQuotation::available()) {
            $companies = array_column(Database::fetchAll(
                'SELECT company FROM job_quotations WHERE removed_at IS NULL AND quotation_no = ?',
                [$quotationNo]
            ), 'company');
            if ($companies) {
                return array_filter($companies, [self::class, 'canSee']) === [];
            }
        }
        // not imported yet (made today): ask the hidden companies themselves
        $sources = array_values(array_filter(JobOrderClient::sources(), static fn (array $s): bool => !self::canSee($s['name'])));
        return $sources !== [] && JobOrderClient::find($quotationNo, $sources) !== null;
    }

    /** @return string[] */
    public static function forTeam(int $teamId): array
    {
        if (!self::available()) {
            return [];
        }
        return array_column(Database::fetchAll('SELECT company FROM team_companies WHERE team_id = ? ORDER BY company', [$teamId]), 'company');
    }

    /** @param string[] $companies */
    public static function setForTeam(int $teamId, array $companies): void
    {
        if (!self::available()) {
            return;
        }
        Database::beginTransaction();
        try {
            Database::query('DELETE FROM team_companies WHERE team_id = ?', [$teamId]);
            foreach ($companies as $company) {
                Database::query('INSERT INTO team_companies (team_id, company) VALUES (?, ?)', [$teamId, $company]);
            }
            Database::commit();
        } catch (Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }
}
