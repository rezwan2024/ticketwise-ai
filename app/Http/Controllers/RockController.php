<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Http\Controllers;

if (!defined('ABSPATH')) {
    exit;
}

use TicketWiseAI\App\Models\Rock;
use TicketWiseAI\App\Models\RockEntry;
use TicketWiseAI\App\Models\ScorecardEntry;
use TicketWiseAI\Framework\Http\Request;
use TicketWiseAI\Framework\Http\Response;

class RockController
{
    public function index(Request $request): \WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $now            = new \DateTime();
        $currentYear    = (int) $now->format('Y');
        $currentMonth   = (int) $now->format('n');
        $currentQuarter = 'Q' . (int) ceil($currentMonth / 3);

        $quarter        = sanitize_text_field($request->input('quarter', $currentQuarter));
        $year           = (int) ($request->input('year') ?: $currentYear);
        $includeEntries = (bool) $request->input('include_entries', false);
        $search         = sanitize_text_field($request->input('search', ''));
        $page           = max(1, (int) ($request->input('page', 1)));
        $perPage        = min((int) ($request->input('per_page', 20)), 200);

        // Validate quarter
        if (!in_array($quarter, ['Q1', 'Q2', 'Q3', 'Q4'], true)) {
            $quarter = $currentQuarter;
        }

        // Available quarter+year combos for tab rendering
        $available = Rock::selectRaw('DISTINCT `quarter`, `year`')
            ->orderBy('year', 'asc')
            ->orderByRaw("FIELD(`quarter`,'Q1','Q2','Q3','Q4')")
            ->get()
            ->map(fn ($r) => ['quarter' => $r->quarter, 'year' => (int) $r->year])
            ->values()
            ->toArray();

        // Rocks query
        // all=1 → show all rocks (optional quarter/year filter)
        // default  → filter to specific quarter+year
        $all   = $request->input('all') === '1';
        $query = Rock::query();

        if (!$all) {
            $query->where('quarter', $quarter)->where('year', $year);
        } else {
            $rawQ = sanitize_text_field($request->input('quarter', ''));
            $rawY = (int) ($request->input('year', 0));
            if (in_array($rawQ, ['Q1', 'Q2', 'Q3', 'Q4'], true)) {
                $query->where('quarter', $rawQ);
            }
            if ($rawY >= 2020) {
                $query->where('year', $rawY);
            }
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', '%' . $search . '%')
                  ->orWhere('owner', 'like', '%' . $search . '%')
                  ->orWhere('success_criteria', 'like', '%' . $search . '%');
            });
        }

        $total      = $query->count();
        $sortYear   = $all ? 'desc' : 'asc';
        $rocks      = $query
            ->orderBy('year', $sortYear)
            ->orderByRaw("FIELD(`quarter`,'Q4','Q3','Q2','Q1')")
            ->orderBy('rock_number')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();

        if ($includeEntries) {
            $rocks->load('entries');
        }

        $summary = $this->buildSummary($quarter, $year);

        return Response::success([
            'rocks'     => $rocks->map(fn ($r) => $this->fmt($r, $includeEntries))->values()->toArray(),
            'total'     => $total,
            'page'      => $page,
            'per_page'  => $perPage,
            'summary'   => $summary,
            'available' => $available,
        ]);
    }

    public function store(Request $request): \WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        try {
            $rock = Rock::create($this->sanitize($request));
            return Response::success(['rock' => $this->fmt($rock)], 'Rock created.');
        } catch (\Throwable $e) {
            error_log('[TicketWise AI] RockController::store — ' . $e->getMessage());
            return Response::error('Failed to create rock.', 500);
        }
    }

    public function update(Request $request): \WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id   = (int) $request->input('id');
        $rock = Rock::find($id);

        if (!$rock) {
            return Response::error('Rock not found.', 404);
        }

        try {
            $rock->update($this->sanitize($request));
            return Response::success(['rock' => $this->fmt($rock->fresh())]);
        } catch (\Throwable $e) {
            error_log('[TicketWise AI] RockController::update — ' . $e->getMessage());
            return Response::error('Failed to update rock.', 500);
        }
    }

    public function destroy(Request $request): \WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id   = (int) $request->input('id');
        $rock = Rock::find($id);

        if (!$rock) {
            return Response::error('Rock not found.', 404);
        }

        $rock->delete();

        return Response::success([], 'Rock deleted.');
    }

    private function buildSummary(string $quarter, int $year): array
    {
        $rocks   = Rock::where('quarter', $quarter)->where('year', $year)->get();
        $total   = $rocks->count();
        $rockIds = $rocks->pluck('id');

        if ($total === 0) {
            return [
                'total'          => 0,
                'on_track_week'  => 0,
                'off_track_week' => 0,
                'on_track_rate'  => 0,
                'current_week'   => 0,
            ];
        }

        $maxWeek = RockEntry::whereIn('rock_id', $rockIds)->max('week_number') ?? 0;

        $currentWeekEntries = $maxWeek
            ? RockEntry::whereIn('rock_id', $rockIds)->where('week_number', $maxWeek)->get()
            : collect();

        $onTrackWeek  = $currentWeekEntries->where('status', 'on_track')->count();
        $offTrackWeek = $currentWeekEntries->where('status', 'off_track')->count();

        $allEntries  = RockEntry::whereIn('rock_id', $rockIds)->get();
        $totalE      = $allEntries->count();
        $onTrackAll  = $allEntries->where('status', 'on_track')->count();
        $onTrackRate = $totalE > 0 ? (int) round(($onTrackAll / $totalE) * 100) : 0;

        return [
            'total'          => $total,
            'on_track_week'  => $onTrackWeek,
            'off_track_week' => $offTrackWeek,
            'on_track_rate'  => $onTrackRate,
            'current_week'   => $maxWeek,
        ];
    }

    /**
     * POST /rocks/calculate-from-scorecard
     *
     * For each rock with auto_metric set, reads scorecard entries for that
     * quarter/year and creates/updates rock week entries based on the threshold.
     */
    public function calculateFromScorecard(Request $request): \WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $now            = new \DateTime();
        $currentQuarter = 'Q' . (int) ceil((int) $now->format('n') / 3);
        $currentYear    = (int) $now->format('Y');

        $quarter = sanitize_text_field($request->input('quarter', $currentQuarter));
        $year    = (int) ($request->input('year') ?: $currentYear);

        if (!in_array($quarter, ['Q1', 'Q2', 'Q3', 'Q4'], true)) {
            $quarter = $currentQuarter;
        }

        // Rocks that have auto-calculation configured
        $rocks = Rock::where('quarter', $quarter)
            ->where('year', $year)
            ->whereNotNull('auto_metric')
            ->whereNotNull('threshold_op')
            ->whereNotNull('threshold_val')
            ->get();

        if ($rocks->isEmpty()) {
            return Response::error('No rocks with auto-metric configured for ' . $quarter . ' ' . $year . '.', 404);
        }

        // Scorecard entries for this quarter, ordered by date → determines week number
        $scorecardEntries = ScorecardEntry::where('week_start_date', '>=', $this->quarterStart($quarter, $year))
            ->where('week_start_date', '<=', $this->quarterEnd($quarter, $year))
            ->orderBy('week_start_date')
            ->get();

        if ($scorecardEntries->isEmpty()) {
            return Response::error('No scorecard data found for ' . $quarter . ' ' . $year . '. Sync your scorecard first.', 404);
        }

        $totalUpdated = 0;

        try {
            foreach ($rocks as $rock) {
                $metric   = $rock->auto_metric;
                $op       = $rock->threshold_op;
                $threshold = (float) $rock->threshold_val;

                foreach ($scorecardEntries as $weekIndex => $entry) {
                    $weekNum = $weekIndex + 1;
                    $value   = $entry->{$metric} ?? null;

                    if ($value === null) {
                        continue;
                    }

                    $value  = (float) $value;
                    $onTrack = match ($op) {
                        '>='    => $value >= $threshold,
                        '>'     => $value >  $threshold,
                        '<='    => $value <= $threshold,
                        '<'     => $value <  $threshold,
                        default => false,
                    };

                    RockEntry::updateOrCreate(
                        ['rock_id' => $rock->id, 'week_number' => $weekNum],
                        [
                            'week_label' => 'Wk ' . $weekNum,
                            'status'     => $onTrack ? 'on_track' : 'off_track',
                        ]
                    );

                    $totalUpdated++;
                }
            }
        } catch (\Exception $e) {
            error_log('[TicketWise AI] RockController::calculateFromScorecard — ' . $e->getMessage());
            return Response::error('Failed to calculate rock entries.', 500);
        }

        return Response::success(
            ['rocks_updated' => $rocks->count(), 'entries_written' => $totalUpdated],
            'Calculated ' . $totalUpdated . ' rock entr' . ($totalUpdated !== 1 ? 'ies' : 'y') . ' from scorecard data.'
        );
    }

    private function quarterStart(string $quarter, int $year): string
    {
        $qNum = (int) ltrim($quarter, 'Q');
        $month = (($qNum - 1) * 3) + 1;
        return sprintf('%04d-%02d-01', $year, $month);
    }

    private function quarterEnd(string $quarter, int $year): string
    {
        $qNum  = (int) ltrim($quarter, 'Q');
        $month = $qNum * 3;
        $day   = (int) gmdate('t', mktime(0, 0, 0, $month, 1, $year));
        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    private function fmt(Rock $r, bool $withEntries = false): array
    {
        $data = [
            'id'               => (int) $r->id,
            'rock_number'      => (int) $r->rock_number,
            'type'             => $r->type ?? 'Individual',
            'title'            => $r->title ?? '',
            'owner'            => $r->owner ?? '',
            'success_criteria' => $r->success_criteria ?? '',
            'quarter'          => $r->quarter ?? '',
            'year'             => (int) $r->year,
            'auto_metric'      => $r->auto_metric ?? null,
            'threshold_op'     => $r->threshold_op ?? null,
            'threshold_val'    => $r->threshold_val !== null ? (float) $r->threshold_val : null,
            'created_at'       => (string) $r->created_at,
            'updated_at'       => (string) $r->updated_at,
        ];

        if ($withEntries) {
            $data['entries'] = ($r->entries ?? collect())->map(fn ($e) => [
                'id'          => (int) $e->id,
                'week_number' => (int) $e->week_number,
                'week_label'  => $e->week_label ?? '',
                'week_date'   => $e->week_date ?? null,
                'status'      => $e->status ?? '',
                'notes'       => $e->notes ?? '',
            ])->values()->toArray();
        }

        return $data;
    }

    private function sanitize(Request $request): array
    {
        $data = [];

        if ($request->input('rock_number') !== null) {
            $data['rock_number'] = max(1, min(99, (int) $request->input('rock_number')));
        }
        if ($request->input('type') !== null) {
            $t = sanitize_text_field((string) $request->input('type'));
            $data['type'] = in_array($t, ['Individual', 'Team'], true) ? $t : 'Individual';
        }
        if ($request->input('title') !== null) {
            $data['title'] = mb_substr(sanitize_text_field((string) $request->input('title')), 0, 300);
        }
        if ($request->input('owner') !== null) {
            $data['owner'] = mb_substr(sanitize_text_field((string) $request->input('owner')), 0, 100);
        }
        if ($request->input('success_criteria') !== null) {
            // Do NOT use sanitize_textarea_field here — it converts < to &lt; via
            // wp_pre_kses_less_than, breaking criteria like "< 3.5". Plain text
            // is safe: Eloquent uses parameterised queries, Vue uses {{ }} escaping.
            $data['success_criteria'] = mb_substr(trim(wp_unslash((string) $request->input('success_criteria'))), 0, 500);
        }
        if ($request->input('quarter') !== null) {
            $q = sanitize_text_field((string) $request->input('quarter'));
            $data['quarter'] = in_array($q, ['Q1', 'Q2', 'Q3', 'Q4'], true) ? $q : 'Q1';
        }
        if ($request->input('year') !== null) {
            $data['year'] = max(2020, min(2099, (int) $request->input('year')));
        }

        // Auto-metric fields (nullable — empty string → null)
        if (array_key_exists('auto_metric', $request->all())) {
            $v = sanitize_text_field((string) ($request->input('auto_metric') ?? ''));
            $allowed = ['ai_bot_feedback', 'csat_score', 'replies_to_resolve', 'tickets_joined',
                        'first_response_avg', 'avg_response_time', 'avg_resolution_time',
                        'resolved_first_reply_pct', 'escalations_t3', 'trustpilot_requests'];
            $data['auto_metric'] = in_array($v, $allowed, true) ? $v : null;
        }
        if (array_key_exists('threshold_op', $request->all())) {
            // Do NOT use sanitize_text_field here — it strips '<' to empty string.
            // The in_array whitelist is sufficient; only 4 known safe values accepted.
            $v = (string) ($request->input('threshold_op') ?? '');
            $data['threshold_op'] = in_array($v, ['>=', '>', '<=', '<'], true) ? $v : null;
        }
        if (array_key_exists('threshold_val', $request->all())) {
            $raw = $request->input('threshold_val');
            $data['threshold_val'] = ($raw !== null && $raw !== '') ? round((float) $raw, 2) : null;
        }

        return $data;
    }
}
