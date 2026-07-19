<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Http\Controllers;

if (!defined('ABSPATH')) {
    exit;
}

use TicketWiseAI\App\Models\JiraEscalation;
use WP_REST_Response;
use TicketWiseAI\Framework\Http\Controller;
use TicketWiseAI\Framework\Http\Request;
use TicketWiseAI\Framework\Http\Response;

/**
 * Handles CRUD for /jira-escalations.
 *
 * Security (security.md §1, §3, §10):
 *   - current_user_can('manage_options') checked on every method.
 *   - All input sanitized before any DB write.
 *   - ENUM fields validated against whitelist.
 *
 * days_open is a derived field: DATEDIFF(NOW(), jira_created_date).
 * my_statuses is stored as a comma-separated VARCHAR and returned as an array.
 */
class JiraEscalationController extends Controller
{
    private const VALID_PRIORITIES    = ['P1', 'P2', 'P3', 'P4'];
    private const VALID_JIRA_STATUSES = ['Open', 'In Progress', 'In Review', 'Resolved', 'Closed'];

    public function __construct(Request $request)
    {
        parent::__construct($request);
    }

    /**
     * GET /jira-escalations
     *
     * Returns a paginated, filtered list of escalations plus 4 metric cards.
     * Filters: search (freescout_id, jira_id, summary), status (jira_status),
     *          date_from, date_to, page.
     * days_open is computed via DATEDIFF on read.
     */
    public function index(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $search   = sanitize_text_field((string) ($request->input('search')    ?? ''));
        $status   = sanitize_text_field((string) ($request->input('status')    ?? ''));
        $dateFrom = sanitize_text_field((string) ($request->input('date_from') ?? ''));
        $dateTo   = sanitize_text_field((string) ($request->input('date_to')   ?? ''));
        $page     = max(1, (int) ($request->input('page') ?? 1));
        $perPage  = 20;

        try {
            $query = JiraEscalation::query();

            if ($search !== '') {
                $like = '%' . $search . '%';
                $query->where(function ($q) use ($like) {
                    $q->where('freescout_id', 'LIKE', $like)
                      ->orWhere('jira_id',    'LIKE', $like)
                      ->orWhere('summary',    'LIKE', $like);
                });
            }

            if ($status !== '' && in_array($status, self::VALID_JIRA_STATUSES, true)) {
                $query->where('jira_status', $status);
            }

            if ($dateFrom !== '') {
                $query->whereDate('jira_created_date', '>=', $dateFrom);
            }

            if ($dateTo !== '') {
                $query->whereDate('jira_created_date', '<=', $dateTo);
            }

            $total  = $query->count();
            $items  = $query->orderByDesc('created_at')
                            ->skip(($page - 1) * $perPage)
                            ->take($perPage)
                            ->get();

            $data = $items
                ->map(fn (JiraEscalation $esc) => $this->formatEscalation($esc))
                ->values()
                ->all();

            // Metric cards — run against full unfiltered table.
            $monthStart = date('Y-m-01');
            $metrics    = [
                'open'                 => JiraEscalation::whereNotIn('jira_status', ['Resolved', 'Closed'])->count(),
                'avg_days_open'        => $this->computeAvgDaysOpen(),
                'resolved_this_month'  => JiraEscalation::where('jira_status', 'Resolved')
                                                         ->where('updated_at', '>=', $monthStart)
                                                         ->count(),
                'total'                => JiraEscalation::count(),
            ];

            return Response::success([
                'data'      => $data,
                'total'     => $total,
                'page'      => $page,
                'per_page'  => $perPage,
                'last_page' => (int) ceil($total / $perPage),
                'metrics'   => $metrics,
            ]);
        } catch (\Exception $e) {
            error_log('TicketWise AI JiraEscalationController::index — ' . $e->getMessage());
            return Response::error('Could not load Jira escalations.', 500);
        }
    }

    /**
     * POST /jira-escalations
     *
     * Creates a Jira escalation.
     * Required: summary (issue title).
     * Optional: freescout_id, jira_id, jira_url, priority, jira_status,
     *           jira_created_date, last_replied_date, my_statuses, notes.
     */
    public function store(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $params  = $request->all();
        $summary = sanitize_text_field((string) ($params['summary'] ?? ''));

        if ($summary === '') {
            return Response::validationError(['summary' => ['Issue title is required.']]);
        }

        try {
            $esc = JiraEscalation::create([
                'freescout_id'      => mb_substr(sanitize_text_field((string) ($params['freescout_id']  ?? '')), 0, 20),
                'freescout_url'     => mb_substr(esc_url_raw((string) ($params['freescout_url']         ?? '')), 0, 500),
                'jira_id'           => mb_substr(sanitize_text_field((string) ($params['jira_id']       ?? '')), 0, 50),
                'jira_url'          => mb_substr(esc_url_raw((string) ($params['jira_url']                   ?? '')), 0, 500),
                'summary'           => mb_substr($summary, 0, 500),
                'priority'          => $this->sanitizeEnum(
                    (string) ($params['priority']    ?? ''),
                    self::VALID_PRIORITIES,
                    'P3'
                ),
                'jira_status'       => $this->sanitizeEnum(
                    (string) ($params['jira_status'] ?? ''),
                    self::VALID_JIRA_STATUSES,
                    'Open'
                ),
                'jira_created_date' => $this->sanitizeDate((string) ($params['jira_created_date'] ?? '')),
                'last_replied_date' => $this->sanitizeDate((string) ($params['last_replied_date'] ?? '')),
                'my_statuses'       => mb_substr(sanitize_text_field((string) ($params['my_statuses']        ?? '')), 0, 500),
                'notes'             => sanitize_textarea_field((string) ($params['notes']                    ?? '')),
            ]);

            return Response::success($this->formatEscalation($esc), 'Jira escalation created.', 201);
        } catch (\Exception $e) {
            error_log('TicketWise AI JiraEscalationController::store — ' . $e->getMessage());
            return Response::error('Could not create Jira escalation.', 500);
        }
    }

    /**
     * PUT /jira-escalations/{id}
     *
     * Partial update — only fields present in the request body are changed.
     */
    public function update(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id     = (int) ($request->input('id') ?? 0);
        $params = $request->all();

        try {
            $esc = JiraEscalation::find($id);
            if (!$esc) {
                return Response::notFound('Jira escalation not found.');
            }

            $data = [];

            if (isset($params['freescout_id'])) {
                $data['freescout_id'] = mb_substr(sanitize_text_field((string) $params['freescout_id']), 0, 20);
            }

            if (isset($params['freescout_url'])) {
                $data['freescout_url'] = mb_substr(esc_url_raw((string) $params['freescout_url']), 0, 500);
            }

            if (isset($params['jira_id'])) {
                $data['jira_id'] = mb_substr(sanitize_text_field((string) $params['jira_id']), 0, 50);
            }

            if (isset($params['jira_url'])) {
                $data['jira_url'] = mb_substr(esc_url_raw((string) $params['jira_url']), 0, 500);
            }

            if (isset($params['summary'])) {
                $summary = sanitize_text_field((string) $params['summary']);
                if ($summary === '') {
                    return Response::validationError(['summary' => ['Issue title is required.']]);
                }
                $data['summary'] = mb_substr($summary, 0, 500);
            }

            if (isset($params['priority'])) {
                $data['priority'] = $this->sanitizeEnum(
                    (string) $params['priority'],
                    self::VALID_PRIORITIES,
                    (string) ($esc->priority ?? 'P3')
                );
            }

            if (isset($params['jira_status'])) {
                $data['jira_status'] = $this->sanitizeEnum(
                    (string) $params['jira_status'],
                    self::VALID_JIRA_STATUSES,
                    (string) ($esc->jira_status ?? 'Open')
                );
            }

            if (isset($params['jira_created_date'])) {
                $data['jira_created_date'] = $this->sanitizeDate((string) $params['jira_created_date']);
            }

            if (isset($params['last_replied_date'])) {
                $data['last_replied_date'] = $this->sanitizeDate((string) $params['last_replied_date']);
            }

            if (isset($params['my_statuses'])) {
                $data['my_statuses'] = mb_substr(sanitize_text_field((string) $params['my_statuses']), 0, 500);
            }

            if (isset($params['notes'])) {
                $data['notes'] = sanitize_textarea_field((string) $params['notes']);
            }

            if (!empty($data)) {
                $esc->fill($data)->save();
            }

            return Response::success($this->formatEscalation($esc->fresh()), 'Jira escalation updated.');
        } catch (\Exception $e) {
            error_log('TicketWise AI JiraEscalationController::update — ' . $e->getMessage());
            return Response::error('Could not update Jira escalation.', 500);
        }
    }

    /**
     * DELETE /jira-escalations/{id}
     */
    public function destroy(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id = (int) ($request->input('id') ?? 0);

        try {
            $esc = JiraEscalation::find($id);
            if (!$esc) {
                return Response::notFound('Jira escalation not found.');
            }

            $esc->delete();

            return Response::success(null, 'Jira escalation deleted.');
        } catch (\Exception $e) {
            error_log('TicketWise AI JiraEscalationController::destroy — ' . $e->getMessage());
            return Response::error('Could not delete Jira escalation.', 500);
        }
    }

    // ── Private helpers ────────────────────────────────────────────────────────

    private function formatEscalation(JiraEscalation $esc): array
    {
        // Compute days_open from jira_created_date.
        $daysOpen = null;
        if (!empty($esc->jira_created_date)) {
            $created = new \DateTime((string) $esc->jira_created_date);
            $today   = new \DateTime('today');
            $diff    = $today->diff($created);
            $daysOpen = max(0, (int) $diff->days);
        }

        // my_statuses: stored as CSV, returned as array.
        $myStatusesRaw = (string) ($esc->my_statuses ?? '');
        $myStatuses    = $myStatusesRaw !== ''
            ? array_values(array_filter(array_map('trim', explode(',', $myStatusesRaw))))
            : [];

        // last_replied_date: relative label for display.
        $lastRepliedLabel = null;
        if (!empty($esc->last_replied_date)) {
            $repliedDate  = new \DateTime((string) $esc->last_replied_date);
            $today        = new \DateTime('today');
            $diffDays     = (int) $today->diff($repliedDate)->days;
            $lastRepliedLabel = match (true) {
                $diffDays === 0 => 'Today',
                $diffDays === 1 => '1d ago',
                $diffDays <= 6  => "{$diffDays}d ago",
                default         => $repliedDate->format('M j'),
            };
        }

        return [
            'id'                 => (int)    $esc->id,
            'freescout_id'       => (string) ($esc->freescout_id       ?? ''),
            'freescout_url'      => (string) ($esc->freescout_url      ?? ''),
            'jira_id'            => (string) ($esc->jira_id            ?? ''),
            'jira_url'           => (string) ($esc->jira_url           ?? ''),
            'summary'            => (string) ($esc->summary            ?? ''),
            'priority'           => (string) ($esc->priority           ?? 'P3'),
            'jira_status'        => (string) ($esc->jira_status        ?? 'Open'),
            'jira_created_date'  => (string) ($esc->jira_created_date  ?? ''),
            'last_replied_date'  => (string) ($esc->last_replied_date  ?? ''),
            'last_replied_label' => $lastRepliedLabel,
            'my_statuses'        => $myStatuses,
            'my_statuses_csv'    => $myStatusesRaw,
            'notes'              => (string) ($esc->notes              ?? ''),
            'days_open'          => $daysOpen,
            'created_at'         => (string) ($esc->created_at         ?? ''),
            'updated_at'         => (string) ($esc->updated_at         ?? ''),
        ];
    }

    private function computeAvgDaysOpen(): float
    {
        $open = JiraEscalation::whereNotIn('jira_status', ['Resolved', 'Closed'])
            ->whereNotNull('jira_created_date')
            ->get(['jira_created_date']);

        if ($open->isEmpty()) {
            return 0.0;
        }

        $today = new \DateTime('today');
        $total = 0;

        foreach ($open as $item) {
            $created = new \DateTime((string) $item->jira_created_date);
            $total  += (int) $today->diff($created)->days;
        }

        return round($total / $open->count(), 1);
    }

    private function sanitizeDate(string $value): ?string
    {
        if ($value === '') {
            return null;
        }
        // Validate YYYY-MM-DD format.
        $dt = \DateTime::createFromFormat('Y-m-d', $value);
        return ($dt && $dt->format('Y-m-d') === $value) ? $value : null;
    }

    private function sanitizeEnum(string $value, array $valid, string $default): string
    {
        return in_array($value, $valid, true) ? $value : $default;
    }
}
