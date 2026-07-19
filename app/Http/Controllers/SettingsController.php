<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Http\Controllers;

if (!defined('ABSPATH')) {
    exit;
}

use TicketWiseAI\App\Services\ClaudeService;
use TicketWiseAI\App\Services\SettingsService;
use WP_REST_Response;
use TicketWiseAI\Framework\Http\Controller;
use TicketWiseAI\Framework\Http\Request;
use TicketWiseAI\Framework\Http\Response;

/**
 * Handles GET /settings, POST /settings, POST /settings/test-connection.
 *
 * Security rules (security.md §1, §2, §3):
 *   - current_user_can('manage_options') checked on every method.
 *   - All input sanitized through sanitizeSetting() before writing.
 *   - anthropic_api_key masked in every response — SettingsService::all() handles this.
 *   - Masked display value ('sk-ant-...XXXX') skipped on save — never overwrites the real key.
 *   - No stack traces or raw errors returned to callers.
 */
class SettingsController extends Controller
{
    /** Allowed model IDs — reject anything not in this list. */
    private const VALID_MODELS = [
        'claude-haiku-4-5-20251001',
        'claude-sonnet-4-20250514',
        'claude-opus-4-8',
    ];

    /** Keys the Settings page is allowed to write — all others are silently ignored. */
    private const ALLOWED_KEYS = [
        'anthropic_api_key',
        'default_model',
        'haiku_model',
        'default_temperature',
        'agent_name',
        'agent_role',
        'agent_avatar',
        'kb_base_url',
        'prompt_caching_enabled',
        'response_caching_enabled',
        'cache_ttl',
        'cache_mode',
        'notify_qa_low',
        'notify_prod_p1',
        'notify_weekly_summary',
        'notification_email',
        'exclude_private_notes',
        'delete_cache_30d',
        'retention_period',
        'api_credit_purchased',
        // Google Sheets sync (user-configurable only; tokens written by ScorecardSyncController)
        'google_client_id',
        'google_client_secret',
        'google_sheet_id',
        'google_sheet_tab',
        'google_owner_name',
    ];

    private SettingsService $settings;
    private ClaudeService   $claude;

    public function __construct(Request $request)
    {
        parent::__construct($request);
        $this->settings = new SettingsService();
        $this->claude   = new ClaudeService($this->settings);
    }

    /**
     * GET /settings
     *
     * Returns all settings as a flat { key: value } object.
     * The anthropic_api_key is always masked — the raw key is never returned.
     */
    public function index(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        try {
            $all = $this->settings->all();

            // Expose a safe boolean rather than the raw tokens
            $all['google_connected'] = !empty($this->settings->get('google_refresh_token', '')) ? '1' : '0';
            $all['google_last_sync'] = $this->settings->get('google_last_sync', '');

            // Strip sensitive token keys — never send to browser
            unset($all['google_refresh_token'], $all['google_access_token'],
                  $all['google_token_expires'],  $all['google_oauth_state']);

            return Response::success($all);
        } catch (\Exception $e) {
            error_log('TicketWise AI SettingsController::index — ' . $e->getMessage());
            return Response::error('Could not load settings.', 500);
        }
    }

    /**
     * POST /settings
     *
     * Bulk-save settings. Only ALLOWED_KEYS are processed; all others are
     * silently ignored. Each value is sanitized through sanitizeSetting()
     * before being handed to SettingsService::set().
     *
     * If the client submits the masked API key display value ('sk-ant-...XXXX'),
     * that key is skipped so the real encrypted key is never overwritten.
     */
    public function store(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $params = $request->all();

        try {
            foreach (self::ALLOWED_KEYS as $key) {
                if (!array_key_exists($key, $params)) {
                    continue;
                }

                $value = (string) ($params[$key] ?? '');

                // The masked display value means "don't change the key" — skip it.
                if ($key === 'anthropic_api_key' && str_starts_with($value, 'sk-ant-...')) {
                    continue;
                }

                // Reject anything that doesn't look like an Anthropic API key.
                if ($key === 'anthropic_api_key' && !empty($value)) {
                    if (!str_starts_with($value, 'sk-ant-') || strlen($value) > 300) {
                        return Response::error(
                            'Invalid API key format. Anthropic keys start with "sk-ant-". Please paste the key directly from console.anthropic.com.',
                            400
                        );
                    }
                }

                $this->settings->set($key, $this->sanitizeSetting($key, $value));
            }

            return Response::success($this->settings->all(), 'Settings saved.');
        } catch (\Exception $e) {
            error_log('TicketWise AI SettingsController::store — ' . $e->getMessage());
            return Response::error('Could not save settings.', 500);
        }
    }

    /**
     * POST /settings/test-connection
     *
     * Sends a minimal one-token test message to the Anthropic API using the
     * stored API key. Uses Haiku + maxTokens 10 to keep cost near zero.
     *
     * Returns: model used, reply text, estimated cost, token count.
     * On failure: safe user-facing message — never exposes raw API errors.
     */
    public function testConnection(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        try {
            $model = $this->settings->get('default_model', 'claude-haiku-4-5-20251001');

            $response = $this->claude->sendMessage(
                messages: [
                    ['role' => 'user', 'content' => 'Reply with only the word "OK".'],
                ],
                model:        $model,
                systemPrompt: 'You are a connection test. Reply with only the word "OK" and nothing else.',
                maxTokens:    10,
                temperature:  0.0
            );

            $text        = $response['content'][0]['text'] ?? '';
            $returnModel = $response['model']              ?? $model;
            $usage       = $response['usage']              ?? [];

            return Response::success([
                'model'       => $returnModel,
                'reply'       => sanitize_text_field($text),
                'cost_usd'    => $this->claude->calculateCost($returnModel, $usage),
                'tokens_used' => ((int) ($usage['input_tokens'] ?? 0)) + ((int) ($usage['output_tokens'] ?? 0)),
            ], 'Connection successful. API key is valid.');

        } catch (\RuntimeException $e) {
            // ClaudeService throws RuntimeException with a safe, user-facing message.
            return Response::error($e->getMessage(), 400);
        } catch (\Exception $e) {
            error_log('TicketWise AI SettingsController::testConnection — ' . $e->getMessage());
            return Response::error('Connection test failed. Please check your API key in Settings.', 500);
        }
    }

    // ── Private helpers ──────────────────────────────────────────────────────

    /**
     * Sanitize a single setting value based on its expected type/format.
     * security.md §3: all input sanitized before any database write.
     */
    private function sanitizeSetting(string $key, string $value): string
    {
        return match ($key) {
            'kb_base_url'            => sanitize_textarea_field($value),

            'default_temperature'    => (string) round(
                min(1.0, max(0.0, (float) $value)),
                2
            ),

            'prompt_caching_enabled',
            'response_caching_enabled' => in_array($value, ['0', '1'], true) ? $value : '0',

            'cache_ttl'  => in_array($value, ['1h', '24h', '7d'], true) ? $value : '24h',

            'cache_mode' => in_array($value, ['system+kb', 'system', 'disabled'], true) ? $value : 'system+kb',

            'notify_qa_low',
            'notify_prod_p1',
            'notify_weekly_summary' => in_array($value, ['0', '1'], true) ? $value : '0',

            'notification_email' => sanitize_email($value),

            'exclude_private_notes',
            'delete_cache_30d' => in_array($value, ['0', '1'], true) ? $value : '0',

            'retention_period' => in_array($value, ['30d', '90d', '1y', 'forever'], true) ? $value : '90d',

            'api_credit_purchased' => (string) round(max(0.0, (float) $value), 2),

            'agent_avatar'          => mb_substr(sanitize_text_field($value), 0, 3),

            // Google Sheets: sheet ID is alphanumeric with dashes/underscores
            'google_sheet_id'       => preg_replace('/[^A-Za-z0-9_\-]/', '', $value),
            'google_sheet_tab'      => mb_substr(sanitize_text_field($value), 0, 100),
            'google_owner_name'     => mb_substr(sanitize_text_field($value), 0, 50),

            'default_model',
            'haiku_model'            => in_array($value, self::VALID_MODELS, true)
                                        ? $value
                                        : 'claude-sonnet-4-20250514',

            // anthropic_api_key, agent_name, agent_role — plain text, SettingsService encrypts the key.
            default                  => sanitize_text_field($value),
        };
    }
}
