<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Services;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles Google OAuth 2.0 authentication and Google Sheets API reads.
 *
 * OAuth flow:
 *   1. getAuthUrl()     → redirect user to Google consent screen
 *   2. exchangeCode()   → swap authorization code for tokens (stores refresh_token)
 *   3. getAccessToken() → returns cached token or refreshes transparently
 *
 * Data flow:
 *   4. fetchSheetRows() → calls Sheets API, returns raw 2D array
 *   5. parseRows()      → filters owner rows, maps metrics → DB columns, parses values
 */
class GoogleSheetsService
{
    private const OAUTH_AUTH_URL  = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const OAUTH_TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const SHEETS_API_BASE = 'https://sheets.googleapis.com/v4/spreadsheets';
    private const SCOPES          = 'https://www.googleapis.com/auth/spreadsheets.readonly';

    /** Sheet metric name (lowercase) → tw_scorecard_entries column */
    private const METRIC_MAP = [
        'tickets joined'                  => 'tickets_joined',
        'tickets resolved'                => 'tickets_resolved',
        'avg. first response time (min)'  => 'first_response_avg',
        'avg. response time (hrs)'        => 'avg_response_time',
        'avg. resolution time (day)'      => 'avg_resolution_time',
        'avg. replies to resolve'         => 'replies_to_resolve',
        'resolved on first reply %'       => 'resolved_first_reply_pct',
        'csat score'                      => 'csat_score',
        'escalations to t3'               => 'escalations_t3',
        'trustpilot review requests sent' => 'trustpilot_requests',
        'ai bot feedback completion rate' => 'ai_bot_feedback',
    ];

    public function __construct(private SettingsService $settings) {}

    // ── OAuth helpers ────────────────────────────────────────────────────────

    /**
     * Build the Google OAuth authorization URL.
     * Stores a random state token in tw_settings for CSRF protection.
     */
    public function getAuthUrl(string $redirectUri): string
    {
        $state = bin2hex(random_bytes(16));
        $this->settings->set('google_oauth_state', $state);

        return self::OAUTH_AUTH_URL . '?' . http_build_query([
            'client_id'     => $this->settings->get('google_client_id', ''),
            'redirect_uri'  => $redirectUri,
            'response_type' => 'code',
            'scope'         => self::SCOPES,
            'access_type'   => 'offline',
            'prompt'        => 'consent',
            'state'         => $state,
        ]);
    }

    /**
     * Exchange an OAuth authorization code for tokens.
     * Stores refresh_token and access_token in tw_settings on success.
     *
     * @throws \RuntimeException on state mismatch or API error
     */
    public function exchangeCode(string $code, string $state, string $redirectUri): void
    {
        $storedState = $this->settings->get('google_oauth_state', '');

        if (empty($storedState) || !hash_equals($storedState, $state)) {
            throw new \RuntimeException('Invalid OAuth state parameter. Please try again.');
        }

        $this->settings->set('google_oauth_state', '');

        $response = wp_remote_post(self::OAUTH_TOKEN_URL, [
            'timeout' => 15,
            'body'    => [
                'code'          => $code,
                'client_id'     => $this->settings->get('google_client_id', ''),
                'client_secret' => $this->settings->get('google_client_secret', ''),
                'redirect_uri'  => $redirectUri,
                'grant_type'    => 'authorization_code',
            ],
        ]);

        $body = $this->parseHttpResponse($response, 'token exchange');

        if (!empty($body['refresh_token'])) {
            $this->settings->set('google_refresh_token', $body['refresh_token']);
        }

        $this->settings->set('google_access_token',  $body['access_token'] ?? '');
        $this->settings->set('google_token_expires',  (string) (time() + (int) ($body['expires_in'] ?? 3600)));
    }

    /**
     * Return a valid access token, refreshing automatically if expired.
     *
     * @throws \RuntimeException when no refresh token is stored
     */
    public function getAccessToken(): string
    {
        $token   = $this->settings->get('google_access_token', '');
        $expires = (int) $this->settings->get('google_token_expires', '0');

        if (!empty($token) && $expires > time() + 60) {
            return $token;
        }

        $refreshToken = $this->settings->get('google_refresh_token', '');

        if (empty($refreshToken)) {
            throw new \RuntimeException('Google account not connected. Please authenticate via Settings → Google Sheets.');
        }

        $response = wp_remote_post(self::OAUTH_TOKEN_URL, [
            'timeout' => 15,
            'body'    => [
                'refresh_token' => $refreshToken,
                'client_id'     => $this->settings->get('google_client_id', ''),
                'client_secret' => $this->settings->get('google_client_secret', ''),
                'grant_type'    => 'refresh_token',
            ],
        ]);

        $body = $this->parseHttpResponse($response, 'token refresh');

        $newToken = $body['access_token'] ?? '';
        $this->settings->set('google_access_token', $newToken);
        $this->settings->set('google_token_expires', (string) (time() + (int) ($body['expires_in'] ?? 3600)));

        return $newToken;
    }

    /**
     * Revoke the stored refresh token and clear all Google tokens.
     */
    public function disconnect(): void
    {
        $token = $this->settings->get('google_refresh_token', '');

        if (!empty($token)) {
            wp_remote_post('https://oauth2.googleapis.com/revoke', [
                'timeout' => 10,
                'body'    => ['token' => $token],
            ]);
        }

        $this->settings->set('google_refresh_token', '');
        $this->settings->set('google_access_token',  '');
        $this->settings->set('google_token_expires',  '0');
        $this->settings->set('google_last_sync',      '');
    }

    // ── Sheets API ───────────────────────────────────────────────────────────

    /**
     * Fetch all rows from a named tab in a Google Sheet.
     * Returns a 2D array of string values (same format as the sheet).
     *
     * @throws \RuntimeException on API error or access denied
     */
    public function fetchSheetRows(string $sheetId, string $tabName): array
    {
        $accessToken = $this->getAccessToken();
        $range       = urlencode("'{$tabName}'") . '!A:Z';
        $url         = self::SHEETS_API_BASE . '/' . urlencode($sheetId) . '/values/' . $range;

        $response = wp_remote_get($url, [
            'timeout' => 20,
            'headers' => ['Authorization' => 'Bearer ' . $accessToken],
        ]);

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code === 401) {
            // Token may have been revoked externally — clear it
            $this->settings->set('google_refresh_token', '');
            throw new \RuntimeException('Google session expired. Please reconnect in Settings → Google Sheets.');
        }
        if ($code === 403) {
            throw new \RuntimeException('Access denied to the Google Sheet. Ensure you authorised with the correct Google account.');
        }
        if ($code === 404) {
            throw new \RuntimeException('Sheet not found. Please check the Sheet ID in Settings → Google Sheets.');
        }
        if ($code !== 200) {
            $msg = $body['error']['message'] ?? "HTTP {$code}";
            throw new \RuntimeException("Google Sheets API error: {$msg}");
        }

        return $body['values'] ?? [];
    }

    // ── Data parsing ─────────────────────────────────────────────────────────

    /**
     * Parse raw sheet rows into structured scorecard entries.
     *
     * Sheet layout expected:
     *   Row 1 — headers:      Metric | Source | Goal | Owner | Week 1 | Week 2 | …
     *   Row 2 — date ranges:  (blank x4) | Mar 30 - Apr 05 | Apr 06 - Apr 12 | …
     *   Row 3+ — data rows grouped by Owner
     *
     * @param  array  $rows       2D array from fetchSheetRows()
     * @param  string $ownerName  Owner to filter on, e.g. "Rezwan"
     * @return array[]            One array per week, ready for ScorecardEntry::create()
     * @throws \RuntimeException  when the sheet structure cannot be parsed
     */
    public function parseRows(array $rows, string $ownerName): array
    {
        if (count($rows) < 3) {
            throw new \RuntimeException('Sheet has fewer than 3 rows — nothing to parse.');
        }

        $headerRow = $rows[0];
        $dateRow   = $rows[1];

        // Locate the Owner column
        $ownerCol = false;
        foreach ($headerRow as $idx => $cell) {
            if (strtolower(trim((string) $cell)) === 'owner') {
                $ownerCol = $idx;
                break;
            }
        }

        if ($ownerCol === false) {
            throw new \RuntimeException('Could not find an "Owner" column in row 1 of the sheet.');
        }

        // Identify week columns (headers matching "Week N")
        $weekCols = [];
        for ($i = $ownerCol + 1; $i < count($headerRow); $i++) {
            $header = trim((string) ($headerRow[$i] ?? ''));
            if (preg_match('/^Week\s+(\d+)/i', $header, $m)) {
                $dateRange  = trim((string) ($dateRow[$i] ?? ''));
                $weekStart  = $this->parseWeekStart($dateRange);
                $weekCols[] = [
                    'col'        => $i,
                    'label'      => $this->buildWeekLabel($m[1], $dateRange),
                    'week_start' => $weekStart,
                    'date_range' => $dateRange,
                ];
            }
        }

        if (empty($weekCols)) {
            throw new \RuntimeException('No "Week N" column headers found in row 1 of the sheet.');
        }

        // Collect metric rows belonging to the target owner
        $ownerMetrics = [];
        for ($i = 2; $i < count($rows); $i++) {
            $row   = $rows[$i];
            $owner = trim((string) ($row[$ownerCol] ?? ''));

            if (strcasecmp($owner, $ownerName) !== 0) {
                continue;
            }

            $metricRaw = strtolower(trim((string) ($row[0] ?? '')));
            $dbCol     = self::METRIC_MAP[$metricRaw] ?? null;

            if ($dbCol !== null) {
                $ownerMetrics[$dbCol] = $row;
            }
        }

        if (empty($ownerMetrics)) {
            throw new \RuntimeException("No rows found for owner \"{$ownerName}\" in the sheet.");
        }

        // Build one scorecard entry per week column
        $entries = [];
        foreach ($weekCols as $wk) {
            if (empty($wk['week_start'])) {
                continue;
            }

            $entry = [
                'week_label'      => $wk['label'],
                'week_start_date' => $wk['week_start'],
            ];

            foreach ($ownerMetrics as $dbCol => $row) {
                $raw          = (string) ($row[$wk['col']] ?? '');
                $entry[$dbCol] = $this->parseValue($dbCol, $raw);
            }

            $entries[] = $entry;
        }

        return $entries;
    }

    // ── Private helpers ──────────────────────────────────────────────────────

    /**
     * Parse a date range string into a Y-m-d week start date.
     * "Mar 30 - Apr 05" → "2026-03-30" (uses current year, falls back to prior year)
     */
    private function parseWeekStart(string $dateRange): ?string
    {
        if (empty($dateRange)) {
            return null;
        }

        $parts    = preg_split('/\s*[-–]\s*/', $dateRange, 2);
        $startStr = trim($parts[0] ?? '');

        if (empty($startStr)) {
            return null;
        }

        $year = (int) gmdate('Y');

        // Try current year first; if in the future (> 60 days), try last year
        $ts = strtotime("{$startStr} {$year}");
        if ($ts !== false && $ts > time() + (60 * 86400)) {
            $ts = strtotime("{$startStr} " . ($year - 1));
        }

        return ($ts && $ts !== false) ? gmdate('Y-m-d', $ts) : null;
    }

    /**
     * Build a compact week label, e.g. "W1 Mar 30".
     */
    private function buildWeekLabel(string $weekNum, string $dateRange): string
    {
        $parts = preg_split('/\s*[-–]\s*/', $dateRange, 2);
        $start = trim($parts[0] ?? '');
        return empty($start) ? "W{$weekNum}" : "W{$weekNum} {$start}";
    }

    /**
     * Parse a raw cell value into the appropriate PHP type for a given DB column.
     *
     * Handles:
     *   "100%"       → 100.0    (percentage columns)
     *   "19 h 40 m"  → 19.67   (avg_response_time in decimal hours)
     *   "10 d 4 h"   → 10.17   (avg_resolution_time in decimal days)
     *   "476"        → 476.0   (plain integer/float)
     *   "—" / ""     → null
     */
    /** Columns that map to MySQL integer types — must never receive a float. */
    private const INT_COLUMNS = [
        'tickets_joined', 'tickets_resolved', 'first_response_avg',
        'escalations_t3', 'trustpilot_requests', 'resolved_first_reply_pct',
    ];

    private function parseValue(string $dbCol, string $raw): int|float|null
    {
        $raw = trim($raw);

        if ($raw === '' || $raw === '—' || $raw === '-' || strtolower($raw) === 'n/a') {
            return null;
        }

        // Percentage: "100%", "33.5%", "0%"
        if (str_ends_with($raw, '%')) {
            $val = round((float) rtrim($raw, '%'), 2);
            return in_array($dbCol, self::INT_COLUMNS, true) ? (int) $val : $val;
        }

        // Hours + minutes: "19 h 40 m"
        if (preg_match('/^(\d+)\s*h\s+(\d+)\s*m/i', $raw, $m)) {
            return round((int) $m[1] + (int) $m[2] / 60, 2);
        }

        // Days + hours: "10 d 4 h"
        if (preg_match('/^(\d+)\s*d\s+(\d+)\s*h/i', $raw, $m)) {
            return round((int) $m[1] + (int) $m[2] / 24, 2);
        }

        // Plain number
        if (is_numeric($raw)) {
            $n = (float) $raw;
            return in_array($dbCol, self::INT_COLUMNS, true) ? (int) $n : $n;
        }

        return null;
    }

    /**
     * Decode a wp_remote_* response, throwing on WP_Error or non-2xx status.
     */
    private function parseHttpResponse(mixed $response, string $context): array
    {
        if (is_wp_error($response)) {
            throw new \RuntimeException("HTTP error during {$context}: " . $response->get_error_message());
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true) ?? [];

        if (isset($body['error'])) {
            $msg = $body['error_description'] ?? $body['error'];
            throw new \RuntimeException("Google OAuth error during {$context}: {$msg}");
        }

        if ($code < 200 || $code >= 300) {
            throw new \RuntimeException("Unexpected HTTP {$code} during {$context}.");
        }

        return $body;
    }
}
