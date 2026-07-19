<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Http\Controllers;

if (!defined('ABSPATH')) {
    exit;
}

use TicketWiseAI\App\Models\ScorecardEntry;
use TicketWiseAI\App\Services\GoogleSheetsService;
use TicketWiseAI\App\Services\SettingsService;
use TicketWiseAI\Framework\Http\Request;
use TicketWiseAI\Framework\Http\Response;

/**
 * Handles Google Sheets sync for Scorecard data.
 *
 * Routes:
 *   GET  /google/auth-url        — returns the OAuth authorization URL
 *   GET  /google/callback        — public; handles Google redirect, stores tokens
 *   POST /scorecard-entries/sync — fetches sheet, parses, upserts entries
 *   POST /google/disconnect      — revokes token, clears stored credentials
 */
class ScorecardSyncController
{
    private SettingsService     $settings;
    private GoogleSheetsService $sheets;

    public function __construct(Request $request)
    {
        $this->settings = new SettingsService();
        $this->sheets   = new GoogleSheetsService($this->settings);
    }

    /**
     * GET /google/auth-url
     *
     * Returns the Google OAuth URL to open in a popup.
     */
    public function authUrl(Request $request): \WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $clientId = $this->settings->get('google_client_id', '');
        if (empty($clientId)) {
            return Response::error('Google Client ID is not set. Configure it in Settings → Google Sheets.', 400);
        }

        $clientSecret = $this->settings->get('google_client_secret', '');
        if (empty($clientSecret)) {
            return Response::error('Google Client Secret is not set. Configure it in Settings → Google Sheets.', 400);
        }

        $redirectUri = rest_url('ticketwise-ai/v1/google/callback');
        $url         = $this->sheets->getAuthUrl($redirectUri);

        return Response::success(['url' => $url]);
    }

    /**
     * GET /google/callback  (public — no nonce; Google redirects here)
     *
     * Exchanges the authorization code for tokens, stores them, then renders
     * a small HTML page that notifies the parent window via postMessage.
     */
    public function callback(Request $request): void
    {
        $code  = sanitize_text_field($request->input('code',  ''));
        $state = sanitize_text_field($request->input('state', ''));
        $error = sanitize_text_field($request->input('error', ''));

        if (!empty($error)) {
            $this->renderPage(false, 'Google denied access: ' . $error);
            return;
        }

        if (empty($code)) {
            $this->renderPage(false, 'No authorization code received from Google.');
            return;
        }

        try {
            $redirectUri = rest_url('ticketwise-ai/v1/google/callback');
            $this->sheets->exchangeCode($code, $state, $redirectUri);
            $this->renderPage(true, '');
        } catch (\Exception $e) {
            error_log('[TicketWise AI] Google OAuth callback error: ' . $e->getMessage());
            $this->renderPage(false, $e->getMessage());
        }
    }

    /**
     * POST /scorecard-entries/sync
     *
     * Fetches the configured Google Sheet, filters rows for the configured owner,
     * parses values, and upserts rows into tw_scorecard_entries.
     */
    public function sync(Request $request): \WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $sheetId   = $this->settings->get('google_sheet_id',    '');
        $tabName   = $this->settings->get('google_sheet_tab',   'Scorecard Metrics');
        $ownerName = $this->settings->get('google_owner_name',  'Rezwan');

        if (empty($sheetId)) {
            return Response::error('Google Sheet ID is not configured. Set it in Settings → Google Sheets.', 400);
        }

        try {
            $rows    = $this->sheets->fetchSheetRows($sheetId, $tabName);
            $entries = $this->sheets->parseRows($rows, $ownerName);
        } catch (\RuntimeException $e) {
            return Response::error($e->getMessage(), 400);
        } catch (\Exception $e) {
            error_log('[TicketWise AI] ScorecardSync::sync fetch error — ' . $e->getMessage());
            return Response::error('Failed to fetch sheet data. Please try again.', 500);
        }

        if (empty($entries)) {
            return Response::error('No data rows found for "' . esc_html($ownerName) . '" in the sheet.', 404);
        }

        $imported = 0;
        $updated  = 0;

        try {
            foreach ($entries as $entryData) {
                $weekStart = $entryData['week_start_date'] ?? null;
                if (empty($weekStart)) {
                    continue;
                }

                // Strip nulls: prevents UPDATE/INSERT from setting NOT NULL
                // columns to null when the sheet cell is blank.
                $data = array_filter($entryData, static fn ($v) => $v !== null);

                $existing = ScorecardEntry::where('week_start_date', $weekStart)->first();

                if ($existing) {
                    $existing->update($data);
                    $updated++;
                } else {
                    ScorecardEntry::create($data);
                    $imported++;
                }
            }
        } catch (\Exception $e) {
            error_log('[TicketWise AI] ScorecardSync::sync DB error — ' . $e->getMessage());
            return Response::error('Sync DB error: ' . $e->getMessage(), 500);
        }

        $syncedAt = gmdate('Y-m-d H:i:s');
        $this->settings->set('google_last_sync', $syncedAt);

        return Response::success([
            'imported'  => $imported,
            'updated'   => $updated,
            'total'     => count($entries),
            'synced_at' => $syncedAt,
        ], "Sync complete: {$imported} new, {$updated} updated.");
    }

    /**
     * POST /google/disconnect
     *
     * Revokes the stored Google refresh token and clears all token data.
     */
    public function disconnect(Request $request): \WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        try {
            $this->sheets->disconnect();
            return Response::success([], 'Google account disconnected.');
        } catch (\Exception $e) {
            error_log('[TicketWise AI] Google disconnect error: ' . $e->getMessage());
            return Response::error('Failed to disconnect Google account.', 500);
        }
    }

    // ── Private helpers ──────────────────────────────────────────────────────

    /**
     * Render the OAuth callback HTML page.
     * On success: notifies the parent window via postMessage and auto-closes.
     * On failure: shows the error message.
     */
    private function renderPage(bool $success, string $message): void
    {
        $title   = $success ? 'Google Sheets Connected!' : 'Connection Failed';
        $icon    = $success ? '✓' : '✕';
        $color   = $success ? '#1a8a56' : '#d42b2b';
        $msgHtml = $success
            ? 'Google Sheets connected successfully. This window will close automatically.'
            : esc_html($message ?: 'An error occurred. Please try again.');

        $jsPayload = wp_json_encode([
            'type'    => 'tw-google-auth',
            'success' => $success,
        ]);

        status_header(200);
        header('Content-Type: text/html; charset=UTF-8');

        echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">';
        echo '<title>' . esc_html($title) . '</title>';
        echo '<style>*{box-sizing:border-box;margin:0;padding:0}';
        echo 'body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;';
        echo 'display:flex;align-items:center;justify-content:center;min-height:100vh;';
        echo 'background:#f5f5f5;color:#333}';
        echo '.box{background:#fff;border-radius:12px;box-shadow:0 4px 24px rgba(0,0,0,.12);';
        echo 'padding:40px 48px;text-align:center;max-width:420px;width:90%}';
        echo '.icon{font-size:44px;line-height:1;margin-bottom:16px;color:' . $color . '}';
        echo '.title{font-size:20px;font-weight:700;color:' . $color . ';margin-bottom:10px}';
        echo '.msg{font-size:14px;color:#666;line-height:1.6}</style></head>';
        echo '<body><div class="box">';
        echo '<div class="icon">' . $icon . '</div>';
        echo '<div class="title">' . esc_html($title) . '</div>';
        echo '<div class="msg">' . $msgHtml . '</div>';
        echo '</div>';

        if ($success) {
            echo '<script>';
            echo 'if(window.opener&&!window.opener.closed){';
            echo 'window.opener.postMessage(' . $jsPayload . ",'*');";
            echo '}';
            echo 'setTimeout(function(){window.close();},1500);';
            echo '</script>';
        }

        echo '</body></html>';
        exit;
    }
}
