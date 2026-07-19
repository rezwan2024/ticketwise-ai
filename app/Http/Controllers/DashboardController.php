<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Http\Controllers;

if (!defined('ABSPATH')) {
    exit;
}

use TicketWiseAI\App\Models\ScorecardEntry;
use TicketWiseAI\App\Models\Ticket;
use WP_REST_Response;
use TicketWiseAI\Framework\Http\Controller;
use TicketWiseAI\Framework\Http\Request;
use TicketWiseAI\Framework\Http\Response;

/**
 * Handles GET /dashboard/summary.
 *
 * Returns: KPI metrics, 7-day ticket volume, category breakdown, recent tickets.
 * Data sources: tw_scorecard_entries (latest week), tw_tickets.
 */
class DashboardController extends Controller
{
    /** KPI targets — values and display labels matching the HTML prototype. */
    private const TARGETS = [
        'tickets_joined'     => ['op' => '>=', 'value' => 35.0,  'label' => 'Target: ≥ 35'],
        'first_response_avg' => ['op' => '<',  'value' => 400.0, 'label' => 'Target: < 400 min'],
        'replies_to_resolve' => ['op' => '<',  'value' => 3.5,   'label' => 'Target: < 3.5'],
        'csat_score'         => ['op' => '>=', 'value' => 65.0,  'label' => 'Target: ≥ 65%'],
        'ai_bot_feedback'    => ['op' => '>=', 'value' => 80.0,  'label' => 'Target: ≥ 80%'],
    ];

    /** Colors for up to 6 category slices in the donut chart. */
    private const CATEGORY_COLORS = [
        'var(--accent)',
        'var(--purple)',
        'var(--success)',
        'var(--text-tertiary)',
        'var(--warning)',
        'var(--danger)',
    ];

    public function __construct(Request $request)
    {
        parent::__construct($request);
    }

    /**
     * GET /dashboard/summary
     *
     * Returns one payload used to populate the entire dashboard:
     *   kpi            — 5 metric objects with value, target, on_track status
     *   volume         — ticket counts for each of the last 7 days
     *   categories     — ticket category breakdown with percentage
     *   recent_tickets — last 10 tickets ordered by updated_at
     *   week_label     — "Week N, QN YYYY" string for the bar chart header
     */
    public function summary(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        try {
            return Response::success([
                'kpi'            => $this->buildKpi(),
                'volume'         => $this->buildVolume(),
                'categories'     => $this->buildCategories(),
                'recent_tickets' => $this->buildRecentTickets(),
                'week_label'     => $this->currentWeekLabel(),
            ]);
        } catch (\Exception $e) {
            error_log('TicketWise AI DashboardController::summary — ' . $e->getMessage());
            return Response::error('Could not load dashboard data.', 500);
        }
    }

    // ── Private helpers ──────────────────────────────────────────────────────

    /**
     * Build the 5 KPI metric objects from the latest scorecard entry.
     * Returns an array of metric objects each with: key, label, value (display),
     * target_label, status ('on-track' | 'off-track' | 'neutral').
     */
    private function buildKpi(): array
    {
        global $wpdb;

        $metrics = [
            'tickets_joined'     => ['label' => 'Tickets joined/wk', 'raw' => null, 'suffix' => '',  'decimals' => 0],
            'first_response_avg' => ['label' => 'Avg first response', 'raw' => null, 'suffix' => 'm', 'decimals' => 0],
            'replies_to_resolve' => ['label' => 'Replies to resolve', 'raw' => null, 'suffix' => '',  'decimals' => 1],
            'csat_score'         => ['label' => 'CSAT score',         'raw' => null, 'suffix' => '%', 'decimals' => 0],
            'ai_bot_feedback'    => ['label' => 'AI bot feedback',    'raw' => null, 'suffix' => '%', 'decimals' => 0],
        ];

        // Prefer the most recent entry that has real ticket data; fall back to any latest entry.
        $entry = ScorecardEntry::where('tickets_joined', '>', 0)
            ->orderByDesc('week_start_date')
            ->first()
            ?? ScorecardEntry::orderByDesc('week_start_date')->first();

        if ($entry) {
            // Scorecard entries exist — use aggregated weekly data (most accurate).
            // Use null (not 0) for unfilled fields so the card shows "—" instead of "0%".
            $metrics['tickets_joined']['raw']     = ($entry->tickets_joined > 0) ? (float) $entry->tickets_joined : null;
            $metrics['first_response_avg']['raw'] = ($entry->first_response_avg > 0) ? (float) $entry->first_response_avg : null;
            $metrics['replies_to_resolve']['raw'] = $entry->replies_to_resolve !== null ? (float) $entry->replies_to_resolve : null;
            $metrics['csat_score']['raw']         = $entry->csat_score !== null ? (float) $entry->csat_score : null;
            $metrics['ai_bot_feedback']['raw']    = $entry->ai_bot_feedback !== null ? (float) $entry->ai_bot_feedback : null;
        } else {
            // No scorecard entries yet — compute live from tw_tickets and tw_system_prompts
            $weekStart = date('Y-m-d', strtotime('monday this week'));

            $joined = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM tw_tickets WHERE DATE(created_at) >= %s",
                $weekStart
            ));
            $metrics['tickets_joined']['raw'] = $joined > 0 ? (float) $joined : null;

            $frt = (float) ($wpdb->get_var(
                "SELECT AVG(first_response_minutes) FROM tw_tickets WHERE first_response_minutes > 0"
            ) ?? 0.0);
            $metrics['first_response_avg']['raw'] = $frt > 0.0 ? $frt : null;

            $rtr = (float) ($wpdb->get_var(
                "SELECT AVG(replies_count) FROM tw_tickets WHERE replies_count > 0"
            ) ?? 0.0);
            $metrics['replies_to_resolve']['raw'] = $rtr > 0.0 ? $rtr : null;

            // tw_tickets has no csat_score column — remains null until scorecard data exists

            $aiBotRaw = (float) ($wpdb->get_var(
                "SELECT AVG(helpfulness_score) FROM tw_system_prompts WHERE helpfulness_score > 0"
            ) ?? 0.0);
            $metrics['ai_bot_feedback']['raw'] = $aiBotRaw > 0.0 ? $aiBotRaw : null;
        }

        $result = [];
        foreach ($metrics as $key => $m) {
            $raw    = $m['raw'];
            $target = self::TARGETS[$key];

            if ($raw === null) {
                $display = '—';
                $status  = 'neutral';
            } else {
                $formatted = $m['decimals'] > 0
                    ? number_format($raw, $m['decimals'])
                    : (string) (int) $raw;
                $display = $formatted . $m['suffix'];
                $status  = $this->isOnTrack($raw, $target['op'], $target['value'])
                    ? 'on-track'
                    : 'off-track';
            }

            $result[] = [
                'key'          => $key,
                'label'        => $m['label'],
                'value'        => $display,
                'target_label' => $target['label'],
                'status'       => $status,
            ];
        }

        return $result;
    }

    /** Returns true if $raw satisfies the target comparison. */
    private function isOnTrack(float $raw, string $op, float $target): bool
    {
        return match ($op) {
            '>='    => $raw >= $target,
            '>'     => $raw >  $target,
            '<='    => $raw <= $target,
            '<'     => $raw <  $target,
            default => false,
        };
    }

    /**
     * Count tickets per day for the last 7 days (oldest first).
     * Marks today's entry with is_today = true so Vue can colour the bar differently.
     */
    private function buildVolume(): array
    {
        $today  = gmdate('Y-m-d');
        $volume = [];

        for ($i = 6; $i >= 0; $i--) {
            $date    = gmdate('Y-m-d', strtotime("-{$i} days"));
            $count   = Ticket::whereDate('created_at', $date)->count();
            $volume[] = [
                'label'    => gmdate('D', strtotime($date)),
                'date'     => $date,
                'count'    => (int) $count,
                'is_today' => ($date === $today),
            ];
        }

        return $volume;
    }

    /**
     * Group tickets by category and compute percentage of total.
     * Returns up to 6 categories ordered by count descending.
     */
    private function buildCategories(): array
    {
        $rows = Ticket::selectRaw('category, COUNT(*) as count')
            ->whereNotNull('category')
            ->groupBy('category')
            ->orderByRaw('COUNT(*) DESC')
            ->get()
            ->toArray();

        if (empty($rows)) {
            return [];
        }

        $total = (int) array_sum(array_column($rows, 'count'));

        return array_values(array_map(
            function (array $row, int $i) use ($total): array {
                return [
                    'label' => (string) ($row['category'] ?? 'Unknown'),
                    'count' => (int)    $row['count'],
                    'pct'   => $total > 0 ? (int) round(($row['count'] / $total) * 100) : 0,
                    'color' => self::CATEGORY_COLORS[$i % count(self::CATEGORY_COLORS)],
                ];
            },
            $rows,
            array_keys($rows)
        ));
    }

    /**
     * Last 10 tickets by updated_at for the recent tickets table.
     * ai_score is null until QA reviews are built in Phase 3.8.
     */
    private function buildRecentTickets(): array
    {
        $tickets = Ticket::orderByDesc('updated_at')
            ->limit(10)
            ->get(['id', 'freescout_id', 'title', 'customer_name', 'category', 'priority', 'status', 'updated_at'])
            ->toArray();

        return array_map(static function (array $t): array {
            return [
                'id'            => (int)    $t['id'],
                'freescout_id'  => (string) ($t['freescout_id']  ?? ''),
                'title'         => (string) ($t['title']         ?? ''),
                'customer_name' => (string) ($t['customer_name'] ?? ''),
                'category'      => (string) ($t['category']      ?? ''),
                'priority'      => (string) ($t['priority']      ?? 'Medium'),
                'status'        => (string) ($t['status']        ?? 'Open'),
                'updated_at'    => (string) ($t['updated_at']    ?? ''),
                'ai_score'      => null,
            ];
        }, $tickets);
    }

    /** "Week N, QN YYYY" label for the bar chart sub-heading. */
    private function currentWeekLabel(): string
    {
        $week    = (int) gmdate('W');
        $quarter = (int) ceil((int) gmdate('n') / 3);
        $year    = (int) gmdate('Y');
        return "Week {$week}, Q{$quarter} {$year}";
    }
}
