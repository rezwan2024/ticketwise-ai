<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Http\Controllers;

if (!defined('ABSPATH')) {
    exit;
}

use TicketWiseAI\App\Models\SystemPrompt;
use TicketWiseAI\App\Models\AiConversation;
use TicketWiseAI\App\Models\StudyTicket;
use WP_REST_Response;
use TicketWiseAI\Framework\Http\Controller;
use TicketWiseAI\Framework\Http\Request;
use TicketWiseAI\Framework\Http\Response;

/**
 * Handles CRUD for /study-tickets.
 *
 * Security (security.md §1, §3, §10):
 *   - current_user_can('manage_options') checked on every method.
 *   - All input sanitized before any DB write.
 *   - ENUM fields validated against whitelist.
 */
class StudyTicketController extends Controller
{
    private const VALID_CATEGORIES = ['Bug', 'How-to', 'Config', 'Integration', 'App', 'General'];
    private const VALID_PRIORITIES = ['P1', 'P2', 'P3', 'P4'];
    private const VALID_STATUSES   = ['Not studied', 'In progress', 'Studied'];

    public function __construct(Request $request)
    {
        parent::__construct($request);
    }

    /**
     * GET /study-tickets
     *
     * Returns paginated, filtered list + 4 metric cards.
     * Filters: search (title, freescout_id), category, study_status, date_from, date_to, page.
     */
    public function index(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $search  = sanitize_text_field((string) ($request->input('search')       ?? ''));
        $cat     = sanitize_text_field((string) ($request->input('category')     ?? ''));
        $status  = sanitize_text_field((string) ($request->input('study_status') ?? ''));
        $from    = sanitize_text_field((string) ($request->input('date_from')    ?? ''));
        $to      = sanitize_text_field((string) ($request->input('date_to')      ?? ''));
        $page    = max(1, (int) ($request->input('page') ?? 1));
        $perPage = 20;

        try {
            $query = StudyTicket::query();

            if ($search !== '') {
                $like = '%' . $search . '%';
                $query->where(function ($q) use ($like) {
                    $q->where('title', 'LIKE', $like)
                      ->orWhere('freescout_id', 'LIKE', $like);
                });
            }

            if ($cat !== '' && in_array($cat, self::VALID_CATEGORIES, true)) {
                $query->where('category', $cat);
            }

            if ($status !== '' && in_array($status, self::VALID_STATUSES, true)) {
                $query->where('study_status', $status);
            }

            if ($from !== '') {
                $query->whereDate('created_at', '>=', $from);
            }

            if ($to !== '') {
                $query->whereDate('created_at', '<=', $to);
            }

            $total = $query->count();
            $items = $query->orderByDesc('created_at')
                           ->skip(($page - 1) * $perPage)
                           ->take($perPage)
                           ->get();

            $data = $items
                ->map(fn (StudyTicket $st) => $this->formatStudyTicket($st))
                ->values()
                ->all();

            // Metric cards — always against the full unfiltered table.
            $totalAll     = StudyTicket::count();
            $studied      = StudyTicket::where('study_status', 'Studied')->count();
            $inProgress   = StudyTicket::where('study_status', 'In progress')->count();
            $studyRate    = $totalAll > 0 ? (int) round(($studied / $totalAll) * 100) : 0;

            return Response::success([
                'data'      => $data,
                'total'     => $total,
                'page'      => $page,
                'per_page'  => $perPage,
                'last_page' => (int) ceil(max(1, $total) / $perPage),
                'metrics'   => [
                    'total'       => $totalAll,
                    'studied'     => $studied,
                    'in_progress' => $inProgress,
                    'study_rate'  => $studyRate,
                ],
            ]);
        } catch (\Exception $e) {
            error_log('TicketWise AI StudyTicketController::index — ' . $e->getMessage());
            return Response::error('Could not load study tickets.', 500);
        }
    }

    /**
     * GET /study-tickets/{id}
     *
     * Returns a single study ticket + its conversations (for Study Ticket Detail page).
     */
    public function show(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id = (int) ($request->input('id') ?? 0);

        try {
            $st = StudyTicket::find($id);
            if (!$st) {
                return Response::notFound('Study ticket not found.');
            }

            $conversations = AiConversation::with('systemPrompt')
                ->where('parent_type', 'study_ticket')
                ->where('parent_id', $id)
                ->orderByDesc('created_at')
                ->get()
                ->map(fn ($c) => [
                    'id'             => (int)    $c->id,
                    'title'          => (string) ($c->title          ?? 'Conversation'),
                    'model'          => (string) ($c->model          ?? ''),
                    'system_prompt_name'     => (string) ($c->systemPrompt?->name   ?? ''),
                    'total_tokens'   => (int)    ($c->total_tokens   ?? 0),
                    'total_cost_usd' => round((float) ($c->total_cost_usd ?? 0.0), 6),
                    'created_at'     => (string) ($c->created_at     ?? ''),
                ])
                ->values()
                ->all();

            return Response::success([
                'study_ticket'  => $this->formatStudyTicket($st),
                'conversations' => $conversations,
            ]);
        } catch (\Exception $e) {
            error_log('TicketWise AI StudyTicketController::show — ' . $e->getMessage());
            return Response::error('Could not load study ticket.', 500);
        }
    }

    /**
     * POST /study-tickets
     *
     * Creates a study ticket.
     * Required: title.
     * Optional: freescout_id, freescout_url, category, priority, study_status,
     *           qa_score, replies_count, why_study, key_lesson, tags.
     */
    public function store(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $params = $request->all();
        $title  = sanitize_text_field((string) ($params['title'] ?? ''));

        if ($title === '') {
            return Response::validationError(['title' => ['Title is required.']]);
        }

        try {
            $st = StudyTicket::create([
                'freescout_id'  => mb_substr(sanitize_text_field((string) ($params['freescout_id']  ?? '')), 0, 20),
                'freescout_url' => mb_substr(esc_url_raw((string) ($params['freescout_url']          ?? '')), 0, 500),
                'title'         => mb_substr($title, 0, 500),
                'category'      => $this->sanitizeEnum(
                    (string) ($params['category'] ?? ''),
                    self::VALID_CATEGORIES,
                    ''
                ) ?: null,
                'priority'      => $this->sanitizeEnum(
                    (string) ($params['priority'] ?? ''),
                    self::VALID_PRIORITIES,
                    ''
                ) ?: null,
                'study_status'  => $this->sanitizeEnum(
                    (string) ($params['study_status'] ?? ''),
                    self::VALID_STATUSES,
                    'Not studied'
                ),
                'qa_score'      => isset($params['qa_score'])     && $params['qa_score'] !== ''
                    ? max(0, min(100, (int) $params['qa_score'])) : null,
                'replies_count' => isset($params['replies_count']) && $params['replies_count'] !== ''
                    ? max(0, (int) $params['replies_count']) : null,
                'why_study'     => sanitize_textarea_field((string) ($params['why_study']   ?? '')),
                'key_lesson'    => sanitize_textarea_field((string) ($params['key_lesson']  ?? '')),
                'tags'          => mb_substr(sanitize_text_field((string) ($params['tags']  ?? '')), 0, 500),
            ]);

            return Response::success($this->formatStudyTicket($st), 'Study ticket created.', 201);
        } catch (\Exception $e) {
            error_log('TicketWise AI StudyTicketController::store — ' . $e->getMessage());
            return Response::error('Could not create study ticket.', 500);
        }
    }

    /**
     * PUT /study-tickets/{id}
     *
     * Partial update — only fields present in the request body are changed.
     * Used by Study Ticket Detail to update study_status, key_lesson, etc.
     */
    public function update(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id     = (int) ($request->input('id') ?? 0);
        $params = $request->all();

        try {
            $st = StudyTicket::find($id);
            if (!$st) {
                return Response::notFound('Study ticket not found.');
            }

            $data = [];

            if (isset($params['title'])) {
                $title = sanitize_text_field((string) $params['title']);
                if ($title === '') {
                    return Response::validationError(['title' => ['Title is required.']]);
                }
                $data['title'] = mb_substr($title, 0, 500);
            }

            if (isset($params['freescout_id'])) {
                $data['freescout_id'] = mb_substr(sanitize_text_field((string) $params['freescout_id']), 0, 20);
            }

            if (isset($params['freescout_url'])) {
                $data['freescout_url'] = mb_substr(esc_url_raw((string) $params['freescout_url']), 0, 500);
            }

            if (isset($params['category'])) {
                $data['category'] = $this->sanitizeEnum(
                    (string) $params['category'], self::VALID_CATEGORIES, ''
                ) ?: null;
            }

            if (isset($params['priority'])) {
                $data['priority'] = $this->sanitizeEnum(
                    (string) $params['priority'], self::VALID_PRIORITIES, ''
                ) ?: null;
            }

            if (isset($params['study_status'])) {
                $data['study_status'] = $this->sanitizeEnum(
                    (string) $params['study_status'], self::VALID_STATUSES, 'Not studied'
                );
            }

            if (isset($params['qa_score']) && $params['qa_score'] !== '') {
                $data['qa_score'] = max(0, min(100, (int) $params['qa_score']));
            }

            if (isset($params['replies_count']) && $params['replies_count'] !== '') {
                $data['replies_count'] = max(0, (int) $params['replies_count']);
            }

            if (isset($params['why_study'])) {
                $data['why_study'] = sanitize_textarea_field((string) $params['why_study']);
            }

            if (isset($params['key_lesson'])) {
                $data['key_lesson'] = sanitize_textarea_field((string) $params['key_lesson']);
            }

            if (isset($params['tags'])) {
                $data['tags'] = mb_substr(sanitize_text_field((string) $params['tags']), 0, 500);
            }

            if (!empty($data)) {
                $st->fill($data)->save();
            }

            return Response::success($this->formatStudyTicket($st->fresh()), 'Study ticket updated.');
        } catch (\Exception $e) {
            error_log('TicketWise AI StudyTicketController::update — ' . $e->getMessage());
            return Response::error('Could not update study ticket.', 500);
        }
    }

    /**
     * DELETE /study-tickets/{id}
     */
    public function destroy(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id = (int) ($request->input('id') ?? 0);

        try {
            $st = StudyTicket::find($id);
            if (!$st) {
                return Response::notFound('Study ticket not found.');
            }

            $st->delete();

            return Response::success(null, 'Study ticket deleted.');
        } catch (\Exception $e) {
            error_log('TicketWise AI StudyTicketController::destroy — ' . $e->getMessage());
            return Response::error('Could not delete study ticket.', 500);
        }
    }

    /**
     * POST /study-tickets/{id}/conversations
     *
     * Creates a new conversation for this study ticket.
     * Auto-assigns the study-ticket system prompt by slug if no system_prompt_id is provided.
     */
    public function newConversation(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id = (int) ($request->input('id') ?? 0);

        try {
            $st = StudyTicket::find($id);
            if (!$st) {
                return Response::notFound('Study ticket not found.');
            }

            $params  = $request->all();
            $model   = sanitize_text_field((string) ($params['model'] ?? 'claude-haiku-4-5-20251001'));
            $systemPromptId = (int) ($params['system_prompt_id'] ?? 0);

            // Auto-assign the Study ticket system prompt if none specified.
            if ($systemPromptId === 0) {
                $studySystemPrompt = SystemPrompt::where('slug', 'study-ticket')->first();
                $systemPromptId    = $studySystemPrompt ? (int) $studySystemPrompt->id : 0;
            } elseif (!SystemPrompt::find($systemPromptId)) {
                $systemPromptId = 0;
            }

            $convCount = AiConversation::where('parent_type', 'study_ticket')
                                       ->where('parent_id', $id)
                                       ->count();

            $conv = AiConversation::create([
                'parent_type'    => 'study_ticket',
                'parent_id'      => $id,
                'title'          => 'Study session ' . ($convCount + 1),
                'system_prompt_id' => $systemPromptId > 0 ? $systemPromptId : null,
                'model'          => $model,
                'total_tokens'   => 0,
                'total_cost_usd' => 0.0,
            ]);

            $conv->load('systemPrompt');

            return Response::success([
                'id'             => (int)    $conv->id,
                'title'          => (string) $conv->title,
                'model'          => (string) $conv->model,
                'system_prompt_name'     => (string) ($conv->systemPrompt?->name ?? ''),
                'total_tokens'   => 0,
                'total_cost_usd' => 0.0,
                'created_at'     => (string) ($conv->created_at ?? ''),
            ], 'Conversation created.', 201);
        } catch (\Exception $e) {
            error_log('TicketWise AI StudyTicketController::newConversation — ' . $e->getMessage());
            return Response::error('Could not create conversation.', 500);
        }
    }

    // ── Private helpers ────────────────────────────────────────────────────────

    private function formatStudyTicket(StudyTicket $st): array
    {
        return [
            'id'            => (int)    $st->id,
            'freescout_id'  => (string) ($st->freescout_id  ?? ''),
            'freescout_url' => (string) ($st->freescout_url ?? ''),
            'title'         => (string) ($st->title         ?? ''),
            'category'      => (string) ($st->category      ?? ''),
            'priority'      => (string) ($st->priority      ?? ''),
            'study_status'  => (string) ($st->study_status  ?? 'Not studied'),
            'qa_score'      => $st->qa_score     !== null ? (int) $st->qa_score     : null,
            'replies_count' => $st->replies_count !== null ? (int) $st->replies_count : null,
            'why_study'     => (string) ($st->why_study     ?? ''),
            'key_lesson'    => (string) ($st->key_lesson    ?? ''),
            'tags'          => (string) ($st->tags          ?? ''),
            'added_label'   => $this->fmtDate((string) ($st->created_at ?? '')),
            'created_at'    => (string) ($st->created_at    ?? ''),
            'updated_at'    => (string) ($st->updated_at    ?? ''),
        ];
    }

    /** Returns "Apr 25" style label from a timestamp string. */
    private function fmtDate(string $ts): string
    {
        if ($ts === '') {
            return '';
        }
        try {
            $dt = new \DateTime($ts);
            return $dt->format('M j');
        } catch (\Exception) {
            return '';
        }
    }

    private function sanitizeEnum(string $value, array $valid, string $default): string
    {
        return in_array($value, $valid, true) ? $value : $default;
    }
}
