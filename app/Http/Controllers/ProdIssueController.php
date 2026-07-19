<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Http\Controllers;

if (!defined('ABSPATH')) {
    exit;
}

use TicketWiseAI\App\Models\SystemPrompt;
use TicketWiseAI\App\Models\AiConversation;
use TicketWiseAI\App\Models\ProdIssue;
use WP_REST_Response;
use TicketWiseAI\Framework\Http\Controller;
use TicketWiseAI\Framework\Http\Request;
use TicketWiseAI\Framework\Http\Response;

/**
 * Handles CRUD for /prod-issues + conversation sub-resources.
 *
 * Security (security.md §1, §3, §10):
 *   - current_user_can('manage_options') checked on every method.
 *   - All input sanitized before any DB write.
 *   - ENUM fields validated against whitelist.
 */
class ProdIssueController extends Controller
{
    private const VALID_SEVERITIES = ['CRITICAL', 'HIGH', 'MEDIUM', 'LOW'];
    private const VALID_STATUSES   = ['In progress', 'Blocked', 'Resolved', 'Released'];
    private const VALID_MODELS     = [
        'claude-haiku-4-5-20251001',
        'claude-sonnet-4-20250514',
        'claude-opus-4-8',
    ];

    public function __construct(Request $request)
    {
        parent::__construct($request);
    }

    /**
     * GET /prod-issues
     *
     * Returns a paginated, filtered list of PROD issues plus 4 metric cards.
     * Filters: search (title/jira_id), status, severity, date_from, date_to, page.
     */
    public function index(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $search   = sanitize_text_field((string) ($request->input('search')    ?? ''));
        $status   = sanitize_text_field((string) ($request->input('status')    ?? ''));
        $severity = sanitize_text_field((string) ($request->input('severity')  ?? ''));
        $dateFrom = sanitize_text_field((string) ($request->input('date_from') ?? ''));
        $dateTo   = sanitize_text_field((string) ($request->input('date_to')   ?? ''));
        $page     = max(1, (int) ($request->input('page') ?? 1));
        $perPage  = 20;

        try {
            $query = ProdIssue::query();

            if ($search !== '') {
                $like = '%' . $search . '%';
                $query->where(function ($q) use ($like) {
                    $q->where('title', 'LIKE', $like)
                      ->orWhere('jira_id', 'LIKE', $like);
                });
            }

            if ($status !== '' && in_array($status, self::VALID_STATUSES, true)) {
                $query->where('status', $status);
            }

            if ($severity !== '' && in_array($severity, self::VALID_SEVERITIES, true)) {
                $query->where('severity', $severity);
            }

            if ($dateFrom !== '') {
                $query->whereDate('created_at', '>=', $dateFrom);
            }

            if ($dateTo !== '') {
                $query->whereDate('created_at', '<=', $dateTo);
            }

            $total  = $query->count();
            $issues = $query->orderByDesc('created_at')
                            ->skip(($page - 1) * $perPage)
                            ->take($perPage)
                            ->get();

            $data = $issues
                ->map(fn (ProdIssue $issue) => $this->formatIssue($issue))
                ->values()
                ->all();

            // Metric cards — run against full unfiltered table.
            $monthStart = date('Y-m-01');
            $metrics    = [
                'assigned'         => ProdIssue::count(),
                'in_progress'      => ProdIssue::where('status', 'In progress')->count(),
                'solved_this_month' => ProdIssue::where('status', 'Resolved')
                                                ->where('updated_at', '>=', $monthStart)
                                                ->count(),
                'released'         => ProdIssue::where('status', 'Released')->count(),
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
            error_log('TicketWise AI ProdIssueController::index — ' . $e->getMessage());
            return Response::error('Could not load PROD issues.', 500);
        }
    }

    /**
     * POST /prod-issues
     *
     * Creates a PROD issue. Required: title.
     * Optional: severity, status, jira_id, jira_url, component, affects_version,
     *           workaround, fix_target, my_notes, freescout_ids.
     * status defaults to 'In progress'.
     */
    public function store(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $params = $request->all();

        $title = sanitize_text_field((string) ($params['title'] ?? ''));
        if ($title === '') {
            return Response::validationError(['title' => ['Issue title is required.']]);
        }

        try {
            $issue = ProdIssue::create([
                'title'           => $title,
                'severity'        => $this->sanitizeEnum(
                    (string) ($params['severity'] ?? ''),
                    self::VALID_SEVERITIES,
                    'MEDIUM'
                ),
                'status'          => $this->sanitizeEnum(
                    (string) ($params['status'] ?? ''),
                    self::VALID_STATUSES,
                    'In progress'
                ),
                'jira_id'         => mb_substr(sanitize_text_field((string) ($params['jira_id']        ?? '')), 0, 50),
                'jira_url'        => esc_url_raw((string) ($params['jira_url']       ?? '')),
                'component'       => mb_substr(sanitize_text_field((string) ($params['component']      ?? '')), 0, 100),
                'affects_version' => mb_substr(sanitize_text_field((string) ($params['affects_version'] ?? '')), 0, 100),
                'workaround'      => mb_substr(sanitize_text_field((string) ($params['workaround']     ?? '')), 0, 200),
                'fix_target'      => mb_substr(sanitize_text_field((string) ($params['fix_target']     ?? '')), 0, 100),
                'my_notes'        => sanitize_textarea_field((string) ($params['my_notes']     ?? '')),
                'freescout_ids'   => mb_substr(sanitize_text_field((string) ($params['freescout_ids']  ?? '')), 0, 500),
            ]);

            return Response::success($this->formatIssue($issue), 'PROD issue created.', 201);
        } catch (\Exception $e) {
            error_log('TicketWise AI ProdIssueController::store — ' . $e->getMessage());
            return Response::error('Could not create PROD issue.', 500);
        }
    }

    /**
     * PUT /prod-issues/{id}
     *
     * Partial update — only fields present in the request body are changed.
     * Supports all fields including status and my_notes (notes auto-save).
     */
    public function update(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id     = (int) ($request->input('id') ?? 0);
        $params = $request->all();

        try {
            $issue = ProdIssue::find($id);
            if (!$issue) {
                return Response::notFound('PROD issue not found.');
            }

            $data = [];

            if (isset($params['title'])) {
                $title = sanitize_text_field((string) $params['title']);
                if ($title === '') {
                    return Response::validationError(['title' => ['Issue title is required.']]);
                }
                $data['title'] = $title;
            }

            if (isset($params['severity'])) {
                $data['severity'] = $this->sanitizeEnum(
                    (string) $params['severity'],
                    self::VALID_SEVERITIES,
                    (string) ($issue->severity ?? 'MEDIUM')
                );
            }

            if (isset($params['status'])) {
                $data['status'] = $this->sanitizeEnum(
                    (string) $params['status'],
                    self::VALID_STATUSES,
                    (string) ($issue->status ?? 'In progress')
                );
            }

            if (isset($params['jira_id'])) {
                $data['jira_id'] = mb_substr(sanitize_text_field((string) $params['jira_id']), 0, 50);
            }

            if (isset($params['jira_url'])) {
                $data['jira_url'] = esc_url_raw((string) $params['jira_url']);
            }

            if (isset($params['component'])) {
                $data['component'] = mb_substr(sanitize_text_field((string) $params['component']), 0, 100);
            }

            if (isset($params['affects_version'])) {
                $data['affects_version'] = mb_substr(sanitize_text_field((string) $params['affects_version']), 0, 100);
            }

            if (isset($params['workaround'])) {
                $data['workaround'] = mb_substr(sanitize_text_field((string) $params['workaround']), 0, 200);
            }

            if (isset($params['fix_target'])) {
                $data['fix_target'] = mb_substr(sanitize_text_field((string) $params['fix_target']), 0, 100);
            }

            if (isset($params['my_notes'])) {
                $data['my_notes'] = sanitize_textarea_field((string) $params['my_notes']);
            }

            if (isset($params['freescout_ids'])) {
                $data['freescout_ids'] = mb_substr(sanitize_text_field((string) $params['freescout_ids']), 0, 500);
            }

            if (!empty($data)) {
                $issue->fill($data)->save();
            }

            return Response::success($this->formatIssue($issue->fresh()), 'PROD issue updated.');
        } catch (\Exception $e) {
            error_log('TicketWise AI ProdIssueController::update — ' . $e->getMessage());
            return Response::error('Could not update PROD issue.', 500);
        }
    }

    /**
     * DELETE /prod-issues/{id}
     *
     * Deletes a PROD issue. Associated conversations become orphaned
     * (acceptable for this internal tool).
     */
    public function destroy(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id = (int) ($request->input('id') ?? 0);

        try {
            $issue = ProdIssue::find($id);
            if (!$issue) {
                return Response::notFound('PROD issue not found.');
            }

            $issue->delete();

            return Response::success(null, 'PROD issue deleted.');
        } catch (\Exception $e) {
            error_log('TicketWise AI ProdIssueController::destroy — ' . $e->getMessage());
            return Response::error('Could not delete PROD issue.', 500);
        }
    }

    /**
     * GET /prod-issues/{id}/conversations
     *
     * Returns all conversations for a PROD issue, ordered newest first.
     */
    public function conversations(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id = (int) ($request->input('id') ?? 0);

        try {
            $issue = ProdIssue::find($id);
            if (!$issue) {
                return Response::notFound('PROD issue not found.');
            }

            $conversations = AiConversation::with('systemPrompt')
                ->where('parent_type', 'prod_issue')
                ->where('parent_id', $id)
                ->orderByDesc('created_at')
                ->get()
                ->map(fn (AiConversation $c) => $this->formatConversation($c))
                ->values()
                ->all();

            return Response::success($conversations);
        } catch (\Exception $e) {
            error_log('TicketWise AI ProdIssueController::conversations — ' . $e->getMessage());
            return Response::error('Could not load conversations.', 500);
        }
    }

    /**
     * POST /prod-issues/{id}/conversations
     *
     * Creates a new conversation for a PROD issue.
     * Accepts: system_prompt_id, model (optional).
     */
    public function newConversation(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id = (int) ($request->input('id') ?? 0);

        try {
            $issue = ProdIssue::find($id);
            if (!$issue) {
                return Response::notFound('PROD issue not found.');
            }

            $params  = $request->all();
            $systemPromptId = (int) ($params['system_prompt_id'] ?? 0);
            if ($systemPromptId > 0 && !SystemPrompt::find($systemPromptId)) {
                $systemPromptId = 0;
            }

            $model = sanitize_text_field((string) ($params['model'] ?? 'claude-haiku-4-5-20251001'));
            if (!in_array($model, self::VALID_MODELS, true)) {
                $model = 'claude-haiku-4-5-20251001';
            }

            $convCount    = AiConversation::where('parent_type', 'prod_issue')
                                          ->where('parent_id', $id)
                                          ->count();
            $conversation = AiConversation::create([
                'parent_type'    => 'prod_issue',
                'parent_id'      => $id,
                'title'          => 'Conversation ' . ($convCount + 1),
                'system_prompt_id' => $systemPromptId > 0 ? $systemPromptId : null,
                'model'          => $model,
                'total_tokens'   => 0,
                'total_cost_usd' => 0,
            ]);

            $conversation->load('systemPrompt');

            return Response::success($this->formatConversation($conversation), 'Conversation created.', 201);
        } catch (\Exception $e) {
            error_log('TicketWise AI ProdIssueController::newConversation — ' . $e->getMessage());
            return Response::error('Could not create conversation.', 500);
        }
    }

    // ── Private helpers ────────────────────────────────────────────────────────

    private function formatIssue(ProdIssue $issue): array
    {
        // Count affected tickets from comma-separated freescout_ids.
        $freescoutIds   = (string) ($issue->freescout_ids ?? '');
        $affectedCount  = $freescoutIds !== ''
            ? count(array_filter(array_map('trim', explode(',', $freescoutIds))))
            : 0;

        return [
            'id'              => (int)    $issue->id,
            'title'           => (string) ($issue->title           ?? ''),
            'severity'        => (string) ($issue->severity        ?? 'MEDIUM'),
            'status'          => (string) ($issue->status          ?? 'In progress'),
            'jira_id'         => (string) ($issue->jira_id         ?? ''),
            'jira_url'        => (string) ($issue->jira_url        ?? ''),
            'component'       => (string) ($issue->component       ?? ''),
            'affects_version' => (string) ($issue->affects_version ?? ''),
            'workaround'      => (string) ($issue->workaround      ?? ''),
            'fix_target'      => (string) ($issue->fix_target      ?? ''),
            'my_notes'        => (string) ($issue->my_notes        ?? ''),
            'freescout_ids'   => $freescoutIds,
            'affected_count'  => $affectedCount,
            'created_at'      => (string) ($issue->created_at      ?? ''),
            'updated_at'      => (string) ($issue->updated_at      ?? ''),
        ];
    }

    private function formatConversation(AiConversation $c): array
    {
        return [
            'id'             => (int)    $c->id,
            'title'          => (string) ($c->title          ?? 'Conversation'),
            'system_prompt_id'       => $c->system_prompt_id ? (int) $c->system_prompt_id : null,
            'system_prompt_name'     => (string) ($c->systemPrompt?->name   ?? ''),
            'model'          => (string) ($c->model          ?? ''),
            'total_tokens'   => (int)    ($c->total_tokens   ?? 0),
            'total_cost_usd' => round((float) ($c->total_cost_usd ?? 0.0), 6),
            'created_at'     => (string) ($c->created_at     ?? ''),
            'updated_at'     => (string) ($c->updated_at     ?? ''),
        ];
    }

    private function sanitizeEnum(string $value, array $valid, string $default): string
    {
        return in_array($value, $valid, true) ? $value : $default;
    }
}
