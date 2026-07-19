<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Http\Controllers;

if (!defined('ABSPATH')) {
    exit;
}

use TicketWiseAI\App\Models\ApiCostLog;
use TicketWiseAI\App\Services\SettingsService;
use TicketWiseAI\Framework\Http\Request;
use TicketWiseAI\Framework\Http\Response;

class ApiCostLogController
{
    private const MODEL_PRICING = [
        'haiku'  => ['label' => 'Claude Haiku 4.5', 'in' => 0.80,  'cache_write' => 1.00,  'cache_read' => 0.08,  'out' => 4.00],
        'sonnet' => ['label' => 'Claude Sonnet 4',  'in' => 3.00,  'cache_write' => 3.75,  'cache_read' => 0.30,  'out' => 15.00],
        'opus'   => ['label' => 'Claude Opus 4',    'in' => 15.00, 'cache_write' => 18.75, 'cache_read' => 1.50,  'out' => 75.00],
    ];

    public function index(Request $request): \WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        global $wpdb;

        $dateFrom = sanitize_text_field($request->input('date_from', ''));
        $dateTo   = sanitize_text_field($request->input('date_to', ''));
        $model    = sanitize_text_field($request->input('model', 'all'));
        $feature  = sanitize_text_field($request->input('feature', 'all'));
        $groupBy  = in_array($request->input('group_by'), ['day', 'week', 'month'], true)
                    ? $request->input('group_by')
                    : 'day';
        $perPage  = min((int) ($request->input('per_page') ?? 100), 500);

        // Build where clauses
        $where  = [];
        $params = [];

        if ($dateFrom !== '') {
            $where[]  = 'DATE(logged_at) >= %s';
            $params[] = $dateFrom;
        }
        if ($dateTo !== '') {
            $where[]  = 'DATE(logged_at) <= %s';
            $params[] = $dateTo;
        }
        if ($model !== 'all') {
            $where[]  = 'model LIKE %s';
            $params[] = '%' . $model . '%';
        }
        if ($feature !== 'all') {
            $where[]  = 'feature = %s';
            $params[] = $feature;
        }

        $whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        // Summary aggregates
        $sql = "SELECT
                    COUNT(*) as total_calls,
                    COUNT(DISTINCT conversation_id) as total_analyses,
                    SUM(tokens_in) as total_tokens_in,
                    SUM(tokens_out) as total_tokens_out,
                    SUM(cost_usd) as total_cost,
                    AVG(cost_usd) as avg_cost_per_call
                FROM tw_api_cost_log {$whereClause}";

        $summary = $params
            ? $wpdb->get_row($wpdb->prepare($sql, ...$params), ARRAY_A)
            : $wpdb->get_row($sql, ARRAY_A);

        $totalCost     = (float) ($summary['total_cost'] ?? 0);
        $totalTokensIn = (int)   ($summary['total_tokens_in'] ?? 0);
        $totalTokensOut= (int)   ($summary['total_tokens_out'] ?? 0);
        $totalAnalyses = (int)   ($summary['total_analyses'] ?? 0);
        $totalCalls    = (int)   ($summary['total_calls'] ?? 0);
        $avgPerAnalysis= $totalAnalyses > 0 ? round($totalCost / $totalAnalyses, 6) : 0;

        // This month cost
        $monthStart   = date('Y-m-01');
        $monthEnd     = date('Y-m-t');
        $thisMonthCost = (float) ($wpdb->get_var($wpdb->prepare(
            "SELECT SUM(cost_usd) FROM tw_api_cost_log WHERE DATE(logged_at) >= %s AND DATE(logged_at) <= %s",
            $monthStart, $monthEnd
        )) ?? 0);

        // This week cost
        $weekStart   = date('Y-m-d', strtotime('monday this week'));
        $weekEnd     = date('Y-m-d', strtotime('sunday this week'));
        $thisWeekCost = (float) ($wpdb->get_var($wpdb->prepare(
            "SELECT SUM(cost_usd) FROM tw_api_cost_log WHERE DATE(logged_at) >= %s AND DATE(logged_at) <= %s",
            $weekStart, $weekEnd
        )) ?? 0);

        // Grouped cost data
        $grouped = $this->buildGrouped($wpdb, $whereClause, $params, $groupBy);

        // Model breakdown
        $modelBreakdown = $this->buildModelBreakdown($wpdb, $whereClause, $params);

        // Agent breakdown (join via conversations)
        $systemPromptBreakdown = $this->buildSystemPromptBreakdown($wpdb, $dateFrom, $dateTo, $model, $feature);

        // AI helpfulness from messages
        $helpfulness = $this->buildHelpfulness($wpdb, $dateFrom, $dateTo);

        // Feature list for filter
        $features = $wpdb->get_col("SELECT DISTINCT feature FROM tw_api_cost_log WHERE feature IS NOT NULL AND feature != '' ORDER BY feature");

        // Usage history last 7 days
        $usageHistory = $this->buildUsageHistory($wpdb);

        // Balance + connection settings
        $balance = $this->buildBalance($wpdb);

        return Response::success([
            'summary' => [
                'total_cost'       => round($totalCost, 6),
                'this_month_cost'  => round($thisMonthCost, 6),
                'this_week_cost'   => round($thisWeekCost, 6),
                'total_analyses'   => $totalAnalyses,
                'total_calls'      => $totalCalls,
                'total_tokens_in'  => $totalTokensIn,
                'total_tokens_out' => $totalTokensOut,
                'total_tokens'     => $totalTokensIn + $totalTokensOut,
                'avg_per_analysis' => $avgPerAnalysis,
            ],
            'grouped'        => $grouped,
            'model_breakdown'=> $modelBreakdown,
            'system_prompt_breakdown'=> $systemPromptBreakdown,
            'helpfulness'    => $helpfulness,
            'usage_history'  => $usageHistory,
            'features'       => $features ?: [],
            'model_pricing'  => self::MODEL_PRICING,
            'balance'        => $balance,
        ]);
    }

    private function buildGrouped(\wpdb $wpdb, string $whereClause, array $params, string $groupBy): array
    {
        $periodExpr = match ($groupBy) {
            'week'  => "DATE_FORMAT(logged_at, '%Y-W%u')",
            'month' => "DATE_FORMAT(logged_at, '%Y-%m')",
            default => "DATE(logged_at)",
        };

        $sql = "SELECT
                    {$periodExpr} as period,
                    COUNT(*) as analyses,
                    SUM(tokens_in) as input_tokens,
                    SUM(tokens_out) as output_tokens,
                    SUM(cost_usd) as cost,
                    GROUP_CONCAT(DISTINCT model ORDER BY model) as models
                FROM tw_api_cost_log {$whereClause}
                GROUP BY {$periodExpr}
                ORDER BY period DESC
                LIMIT 100";

        $rows = $params
            ? $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A)
            : $wpdb->get_results($sql, ARRAY_A);

        return array_map(fn ($r) => [
            'period'        => $r['period'] ?? '',
            'analyses'      => (int)   $r['analyses'],
            'input_tokens'  => (int)   $r['input_tokens'],
            'output_tokens' => (int)   $r['output_tokens'],
            'cost'          => (float) $r['cost'],
            'models'        => $r['models'] ?? '',
        ], $rows ?: []);
    }

    private function buildModelBreakdown(\wpdb $wpdb, string $whereClause, array $params): array
    {
        $sql = "SELECT
                    model,
                    COUNT(*) as calls,
                    COUNT(DISTINCT conversation_id) as analyses,
                    SUM(tokens_in) as tokens_in,
                    SUM(tokens_out) as tokens_out,
                    SUM(cost_usd) as cost
                FROM tw_api_cost_log {$whereClause}
                GROUP BY model
                ORDER BY cost DESC";

        $rows = $params
            ? $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A)
            : $wpdb->get_results($sql, ARRAY_A);

        return array_map(fn ($r) => [
            'model'    => $r['model'] ?? '',
            'calls'    => (int)   $r['calls'],
            'analyses' => (int)   $r['analyses'],
            'tokens_in'=> (int)   $r['tokens_in'],
            'tokens_out'=> (int)  $r['tokens_out'],
            'cost'     => (float) $r['cost'],
        ], $rows ?: []);
    }

    private function buildSystemPromptBreakdown(\wpdb $wpdb, string $dateFrom, string $dateTo, string $model, string $feature): array
    {
        $where  = [];
        $params = [];

        if ($dateFrom !== '') {
            $where[]  = 'DATE(c.logged_at) >= %s';
            $params[] = $dateFrom;
        }
        if ($dateTo !== '') {
            $where[]  = 'DATE(c.logged_at) <= %s';
            $params[] = $dateTo;
        }
        if ($model !== 'all') {
            $where[]  = 'c.model LIKE %s';
            $params[] = '%' . $model . '%';
        }
        if ($feature !== 'all') {
            $where[]  = 'c.feature = %s';
            $params[] = $feature;
        }

        $whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $sql = "SELECT
                    a.name as system_prompt_name,
                    COUNT(*) as analyses,
                    SUM(c.tokens_in + c.tokens_out) as tokens,
                    SUM(c.cost_usd) as cost
                FROM tw_api_cost_log c
                JOIN tw_ai_conversations cv ON c.conversation_id = cv.id
                JOIN tw_system_prompts a ON cv.system_prompt_id = a.id
                {$whereClause}
                GROUP BY a.id, a.name
                ORDER BY cost DESC";

        $rows = $params
            ? $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A)
            : $wpdb->get_results($sql, ARRAY_A);

        return array_map(fn ($r) => [
            'system_prompt_name' => $r['system_prompt_name'] ?? 'Unknown',
            'analyses'   => (int)   $r['analyses'],
            'tokens'     => (int)   $r['tokens'],
            'cost'       => (float) $r['cost'],
        ], $rows ?: []);
    }

    private function buildHelpfulness(\wpdb $wpdb, string $dateFrom, string $dateTo): array
    {
        $where  = ['m.role = %s', 'm.rating IS NOT NULL'];
        $params = ['assistant'];

        if ($dateFrom !== '') {
            $where[]  = 'DATE(m.created_at) >= %s';
            $params[] = $dateFrom;
        }
        if ($dateTo !== '') {
            $where[]  = 'DATE(m.created_at) <= %s';
            $params[] = $dateTo;
        }

        $whereClause = 'WHERE ' . implode(' AND ', $where);

        $sql = "SELECT
                    a.name as system_prompt_name,
                    COUNT(*) as total_rated,
                    SUM(CASE WHEN m.rating = 1 THEN 1 ELSE 0 END) as helpful,
                    SUM(CASE WHEN m.rating = 0 THEN 1 ELSE 0 END) as not_helpful
                FROM tw_ai_messages m
                JOIN tw_ai_conversations cv ON m.conversation_id = cv.id
                JOIN tw_system_prompts a ON cv.system_prompt_id = a.id
                {$whereClause}
                GROUP BY a.id, a.name
                ORDER BY total_rated DESC";

        $rows = $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A);

        return array_map(fn ($r) => [
            'system_prompt_name'  => $r['system_prompt_name'] ?? 'Unknown',
            'total_rated' => (int) $r['total_rated'],
            'helpful'     => (int) $r['helpful'],
            'not_helpful' => (int) $r['not_helpful'],
            'score'       => $r['total_rated'] > 0
                             ? (int) round(($r['helpful'] / $r['total_rated']) * 100)
                             : 0,
        ], $rows ?: []);
    }

    private function buildUsageHistory(\wpdb $wpdb): array
    {
        $rows = $wpdb->get_results(
            "SELECT
                DATE(logged_at) as date,
                COUNT(DISTINCT conversation_id) as analyses,
                GROUP_CONCAT(DISTINCT model ORDER BY model) as models,
                SUM(cost_usd) as cost
             FROM tw_api_cost_log
             WHERE DATE(logged_at) >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
             GROUP BY DATE(logged_at)
             ORDER BY date DESC
             LIMIT 7",
            ARRAY_A
        );

        return array_map(fn ($r) => [
            'date'     => $r['date'] ?? '',
            'analyses' => (int)   $r['analyses'],
            'models'   => $r['models'] ?? '',
            'cost'     => (float) $r['cost'],
        ], $rows ?: []);
    }

    private function buildBalance(\wpdb $wpdb): array
    {
        $settings  = new SettingsService();
        $purchased = (float) $settings->get('api_credit_purchased', '0');
        $model     = $settings->get('default_model', 'claude-sonnet-4-20250514');
        $temp      = (float) $settings->get('default_temperature', '0.30');
        $caching   = $settings->get('prompt_caching_enabled', '0') === '1';
        $apiKeySet = !empty($settings->get('anthropic_api_key', ''));

        $totalSpent = (float) ($wpdb->get_var("SELECT SUM(cost_usd) FROM tw_api_cost_log") ?? 0);

        return [
            'credit_purchased' => round($purchased, 2),
            'total_spent'      => round($totalSpent, 6),
            'remaining'        => round($purchased - $totalSpent, 6),
            'model'            => $model,
            'temperature'      => $temp,
            'prompt_caching'   => $caching,
            'api_key_set'      => $apiKeySet,
        ];
    }
}
