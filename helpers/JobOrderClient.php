<?php

/**
 * Reads quotations from the JOB ORDER system (its read-only quotation feed, one secret key per company).
 *
 * This only SUGGESTS the quotation no, client name and quotation value when a deal is logged - every incentive
 * rule, status and payout stays exactly as it was. Nothing is ever written to the job order system.
 *
 * Configure in config.local.php (git-ignored), one entry per job order company you want to pick from:
 *
 *   define('JOBORDER_SOURCES', [
 *       ['name' => 'CST-Tom', 'url' => 'https://cstjo.example.com', 'key' => 'THE_KEY_FROM_make_api_key.php'],
 *   ]);
 *
 * Not configured (or the job order system unreachable) = the deal form works as before, typing the number by hand.
 */
class JobOrderClient
{
    /** @return array<int, array{name: string, url: string, key: string, verify_ssl?: bool}> */
    public static function sources(): array
    {
        $out = [];
        foreach (defined('JOBORDER_SOURCES') ? (array) JOBORDER_SOURCES : [] as $s) {
            if (is_array($s) && !empty($s['url']) && !empty($s['key'])) {
                $out[] = [
                    'name'       => (string) ($s['name'] ?? $s['url']),
                    'url'        => rtrim((string) $s['url'], '/'),
                    'key'        => (string) $s['key'],
                    'verify_ssl' => !isset($s['verify_ssl']) || (bool) $s['verify_ssl'],
                ];
            }
        }
        return $out;
    }

    public static function isConfigured(): bool
    {
        return self::sources() !== [];
    }

    /**
     * Quotations matching $q (quotation no, customer or subject) from every configured company.
     *
     * @param ?array $sources override for tests; default JOBORDER_SOURCES
     * @return array{items: array<int, array<string, mixed>>, errors: string[]}
     */
    public static function search(string $q, int $limit = 12, ?array $sources = null): array
    {
        return self::fetchAll(['q' => $q, 'limit' => $limit], $sources);
    }

    /** The quotation with exactly this number (first company that has it), or null. */
    public static function find(string $quotationNo, ?array $sources = null): ?array
    {
        $res = self::fetchAll(['no' => $quotationNo, 'limit' => 1], $sources);
        return $res['items'][0] ?? null;
    }

    /**
     * One page of a company's whole list, for the daily import.
     * invoice_no / created_date are null when the Job Order system is too old to send them.
     *
     * @return array{total: int, items: array<int, array<string, mixed>>}
     * @throws RuntimeException with a short, key-free message
     */
    public static function page(array $source, int $offset, int $limit = 200): array
    {
        $data = self::call($source, ['limit' => $limit, 'offset' => $offset]);
        if (!isset($data['total']) || !is_array($data['quotations'] ?? null)) {
            throw new RuntimeException('the answer was not understood');
        }
        $items = [];
        foreach ($data['quotations'] as $row) {
            $items[] = [
                'quotation_no'    => (string) ($row['quotation_no'] ?? ''),
                'customer_name'   => (string) ($row['customer_name'] ?? ''),
                'subject'         => (string) ($row['subject'] ?? ''),
                'quotation_value' => (float) ($row['quotation_value'] ?? 0),
                'stage_name'      => (string) ($row['stage_name'] ?? ''),
                'invoice_no'      => isset($row['invoice_no']) ? (string) $row['invoice_no'] : null,
                'created_date'    => isset($row['created_date']) ? (string) $row['created_date'] : null,
            ];
        }
        return ['total' => (int) $data['total'], 'items' => $items];
    }

    /** @return array{items: array<int, array<string, mixed>>, errors: string[]} */
    private static function fetchAll(array $query, ?array $sources): array
    {
        $items = [];
        $errors = [];
        foreach ($sources ?? self::sources() as $source) {
            try {
                $data = self::call($source, $query);
                foreach ((array) ($data['quotations'] ?? []) as $row) {
                    $items[] = [
                        'quotation_no'    => (string) ($row['quotation_no'] ?? ''),
                        'customer_name'   => (string) ($row['customer_name'] ?? ''),
                        'subject'         => (string) ($row['subject'] ?? ''),
                        'quotation_value' => (float) ($row['quotation_value'] ?? 0),
                        'stage_code'      => (string) ($row['stage_code'] ?? ''),
                        'stage_name'      => (string) ($row['stage_name'] ?? ''),
                        'company'         => $source['name'],
                    ];
                }
            } catch (Throwable $e) {
                // never put the key (or a full URL with it) into a message
                $errors[] = $source['name'] . ': ' . $e->getMessage();
                error_log('JobOrderClient: ' . $source['name'] . ' - ' . $e->getMessage());
            }
        }
        return ['items' => $items, 'errors' => $errors];
    }

    /** One GET to a source. @throws RuntimeException with a short, key-free message */
    private static function call(array $source, array $query): array
    {
        $url = $source['url'] . '/api/quotations?' . http_build_query($query);
        $host = (string) parse_url($url, PHP_URL_HOST);
        $local = $host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.test') || $host === '127.0.0.1';

        // The key must never travel in clear text over the internet.
        if (!str_starts_with($url, 'https://') && !$local) {
            throw new RuntimeException('the address must start with https://');
        }

        $verify = !isset($source['verify_ssl']) || (bool) $source['verify_ssl'];   // certificates are checked unless switched off

        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,            // a redirect must not carry the key elsewhere
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_HTTPHEADER     => ['Accept: application/json', 'X-Api-Key: ' . $source['key']],
            CURLOPT_SSL_VERIFYPEER => $verify,
            CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
        ];
        if ($host === 'localhost' || str_ends_with($host, '.localhost')) {
            // Windows cannot resolve *.localhost by itself
            $port = (int) (parse_url($url, PHP_URL_PORT) ?: (str_starts_with($url, 'https://') ? 443 : 80));
            $opts[CURLOPT_RESOLVE] = ["{$host}:{$port}:127.0.0.1"];
        }
        curl_setopt_array($ch, $opts);

        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            throw new RuntimeException('could not connect' . ($err !== '' ? ' (' . $err . ')' : ''));
        }
        if ($code === 401) {
            throw new RuntimeException('the API key was refused');
        }
        if ($code === 503) {
            throw new RuntimeException('the quotation feed is switched off on that system');
        }
        if ($code !== 200) {
            throw new RuntimeException('unexpected answer (HTTP ' . $code . ')');
        }
        $json = json_decode((string) $body, true);
        if (!is_array($json)) {
            throw new RuntimeException('the answer was not understood');
        }
        return $json;
    }
}
