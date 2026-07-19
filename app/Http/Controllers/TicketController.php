<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Http\Controllers;

if (!defined('ABSPATH')) {
    exit;
}

use TicketWiseAI\App\Models\SystemPrompt;
use TicketWiseAI\App\Models\AiConversation;
use TicketWiseAI\App\Models\Ticket;
use WP_REST_Response;
use TicketWiseAI\Framework\Http\Controller;
use TicketWiseAI\Framework\Http\Request;
use TicketWiseAI\Framework\Http\Response;

/**
 * Handles CRUD for /tickets + conversation sub-resources.
 *
 * Security rules (security.md §1, §3):
 *   - current_user_can('manage_options') checked on every method.
 *   - All input sanitized before any DB write.
 *   - ENUM fields (category, priority, status) validated against whitelist.
 *   - replies_count and first_response_minutes are read-only after creation.
 */
class TicketController extends Controller
{
    private const VALID_CATEGORIES = ['Bug', 'How-to', 'Config', 'Integration', 'App', 'General'];
    private const VALID_PRIORITIES = ['Low', 'Medium', 'High', 'Urgent'];
    private const VALID_STATUSES   = ['Open', 'Pending', 'Resolved', 'Closed'];

    public function __construct(Request $request)
    {
        parent::__construct($request);
    }

    /**
     * GET /tickets
     *
     * Returns a paginated, filtered list of tickets.
     * Supports: search (title/freescout_id/customer_name), status, category,
     *           priority, date_from, date_to, page.
     * Each row includes system prompt name + conversation token/cost totals (1 extra query).
     */
    public function index(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $search   = sanitize_text_field((string) ($request->input('search')    ?? ''));
        $status   = sanitize_text_field((string) ($request->input('status')    ?? ''));
        $category = sanitize_text_field((string) ($request->input('category')  ?? ''));
        $priority = sanitize_text_field((string) ($request->input('priority')  ?? ''));
        $dateFrom = sanitize_text_field((string) ($request->input('date_from') ?? ''));
        $dateTo   = sanitize_text_field((string) ($request->input('date_to')   ?? ''));
        $page     = max(1, (int) ($request->input('page') ?? 1));
        $perPage  = 20;

        try {
            $query = Ticket::with('systemPrompt');

            if ($search !== '') {
                $like = '%' . $search . '%';
                $query->where(function ($q) use ($like) {
                    $q->where('title', 'LIKE', $like)
                      ->orWhere('freescout_id', 'LIKE', $like)
                      ->orWhere('customer_name', 'LIKE', $like);
                });
            }

            if ($status !== '' && in_array($status, self::VALID_STATUSES, true)) {
                $query->where('status', $status);
            }

            if ($category !== '' && in_array($category, self::VALID_CATEGORIES, true)) {
                $query->where('category', $category);
            }

            if ($priority !== '' && in_array($priority, self::VALID_PRIORITIES, true)) {
                $query->where('priority', $priority);
            }

            if ($dateFrom !== '') {
                $query->whereDate('created_at', '>=', $dateFrom);
            }

            if ($dateTo !== '') {
                $query->whereDate('created_at', '<=', $dateTo);
            }

            $total   = $query->count();
            $tickets = $query->orderByDesc('created_at')
                             ->skip(($page - 1) * $perPage)
                             ->take($perPage)
                             ->get();

            $convTotals = $this->loadConvTotals($tickets->pluck('id')->all());

            $data = $tickets
                ->map(fn (Ticket $t) => $this->formatTicket($t, $convTotals[$t->id] ?? null))
                ->values()
                ->all();

            return Response::success([
                'data'      => $data,
                'total'     => $total,
                'page'      => $page,
                'per_page'  => $perPage,
                'last_page' => (int) ceil($total / $perPage),
            ]);
        } catch (\Exception $e) {
            error_log('TicketWise AI TicketController::index — ' . $e->getMessage());
            return Response::error('Could not load tickets.', 500);
        }
    }

    /**
     * POST /tickets
     *
     * Creates a ticket. Required: title.
     * Optional: freescout_id, freescout_url, customer_name, customer_email,
     *           category, priority, system_prompt_id.
     * status is always 'Open' on creation; replies_count and
     * first_response_minutes default to 0.
     */
    public function store(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $params = $request->all();

        $title = sanitize_text_field((string) ($params['title'] ?? ''));
        if ($title === '') {
            return Response::validationError(['title' => ['Ticket title is required.']]);
        }

        try {
            $systemPromptId = (int) ($params['system_prompt_id'] ?? 0);
            if ($systemPromptId > 0 && !SystemPrompt::find($systemPromptId)) {
                $systemPromptId = 0;
            }

            $ticket = Ticket::create([
                'freescout_id'           => mb_substr(sanitize_text_field((string) ($params['freescout_id']   ?? '')), 0, 20),
                'freescout_url'          => esc_url_raw((string) ($params['freescout_url']  ?? '')),
                'title'                  => $title,
                'customer_name'          => mb_substr(sanitize_text_field((string) ($params['customer_name']  ?? '')), 0, 200),
                'customer_email'         => mb_substr(sanitize_email((string) ($params['customer_email']  ?? '')), 0, 200),
                'category'               => $this->sanitizeEnum((string) ($params['category'] ?? ''), self::VALID_CATEGORIES, 'General'),
                'priority'               => $this->sanitizeEnum((string) ($params['priority'] ?? ''), self::VALID_PRIORITIES, 'Medium'),
                'status'                 => 'Open',
                'replies_count'          => 0,
                'first_response_minutes' => 0,
                'system_prompt_id'       => $systemPromptId > 0 ? $systemPromptId : null,
            ]);

            $ticket->load('systemPrompt');

            return Response::success($this->formatTicket($ticket, null), 'Ticket created.', 201);
        } catch (\Exception $e) {
            error_log('TicketWise AI TicketController::store — ' . $e->getMessage());
            return Response::error('Could not create ticket.', 500);
        }
    }

    /**
     * PUT /tickets/{id}
     *
     * Partial update — only fields present in the request body are changed.
     * Supports: title, freescout_id, freescout_url, customer_name, customer_email,
     *           category, priority, status, system_prompt_id.
     */
    public function update(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id     = (int) ($request->input('id') ?? 0);
        $params = $request->all();

        try {
            $ticket = Ticket::with('systemPrompt')->find($id);
            if (!$ticket) {
                return Response::notFound('Ticket not found.');
            }

            $data = [];

            if (isset($params['title'])) {
                $title = sanitize_text_field((string) $params['title']);
                if ($title === '') {
                    return Response::validationError(['title' => ['Ticket title is required.']]);
                }
                $data['title'] = $title;
            }

            if (isset($params['freescout_id'])) {
                $data['freescout_id'] = mb_substr(sanitize_text_field((string) $params['freescout_id']), 0, 20);
            }

            if (isset($params['freescout_url'])) {
                $data['freescout_url'] = esc_url_raw((string) $params['freescout_url']);
            }

            if (isset($params['customer_name'])) {
                $data['customer_name'] = mb_substr(sanitize_text_field((string) $params['customer_name']), 0, 200);
            }

            if (isset($params['customer_email'])) {
                $data['customer_email'] = mb_substr(sanitize_email((string) $params['customer_email']), 0, 200);
            }

            if (isset($params['category'])) {
                $data['category'] = $this->sanitizeEnum((string) $params['category'], self::VALID_CATEGORIES, $ticket->category ?? 'General');
            }

            if (isset($params['priority'])) {
                $data['priority'] = $this->sanitizeEnum((string) $params['priority'], self::VALID_PRIORITIES, $ticket->priority ?? 'Medium');
            }

            if (isset($params['status'])) {
                $data['status'] = $this->sanitizeEnum((string) $params['status'], self::VALID_STATUSES, $ticket->status ?? 'Open');
            }

            if (array_key_exists('system_prompt_id', $params)) {
                $systemPromptId = (int) $params['system_prompt_id'];
                if ($systemPromptId > 0 && !SystemPrompt::find($systemPromptId)) {
                    $systemPromptId = 0;
                }
                $data['system_prompt_id'] = $systemPromptId > 0 ? $systemPromptId : null;
            }

            if (!empty($data)) {
                $ticket->fill($data)->save();
            }

            $convTotals = $this->loadConvTotals([$id]);

            return Response::success($this->formatTicket($ticket->fresh(['systemPrompt']), $convTotals[$id] ?? null), 'Ticket updated.');
        } catch (\Exception $e) {
            error_log('TicketWise AI TicketController::update — ' . $e->getMessage());
            return Response::error('Could not update ticket.', 500);
        }
    }

    /**
     * GET /tickets/{id}
     *
     * Returns a single ticket with system prompt name and conversation totals.
     * Used by Ticket Detail page (Phase 3.5).
     */
    public function show(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id = (int) ($request->input('id') ?? 0);

        try {
            $ticket = Ticket::with('systemPrompt')->find($id);
            if (!$ticket) {
                return Response::notFound('Ticket not found.');
            }

            $convTotals = $this->loadConvTotals([$id]);

            return Response::success($this->formatTicket($ticket, $convTotals[$id] ?? null));
        } catch (\Exception $e) {
            error_log('TicketWise AI TicketController::show — ' . $e->getMessage());
            return Response::error('Could not load ticket.', 500);
        }
    }

    /**
     * DELETE /tickets/{id}
     *
     * Deletes a ticket. Associated conversations are left for FK cascade
     * (if configured) or become orphans — acceptable for this internal tool.
     */
    public function destroy(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id = (int) ($request->input('id') ?? 0);

        try {
            $ticket = Ticket::find($id);
            if (!$ticket) {
                return Response::notFound('Ticket not found.');
            }

            $ticket->delete();

            return Response::success(null, 'Ticket deleted.');
        } catch (\Exception $e) {
            error_log('TicketWise AI TicketController::destroy — ' . $e->getMessage());
            return Response::error('Could not delete ticket.', 500);
        }
    }

    /**
     * GET /tickets/{id}/conversations
     *
     * Returns all conversations for a ticket, ordered newest first.
     * Used by Ticket Detail chatbox (Phase 3.5).
     */
    public function conversations(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id = (int) ($request->input('id') ?? 0);

        try {
            $ticket = Ticket::find($id);
            if (!$ticket) {
                return Response::notFound('Ticket not found.');
            }

            $conversations = AiConversation::with('systemPrompt')
                ->where('parent_type', 'ticket')
                ->where('parent_id', $id)
                ->orderByDesc('created_at')
                ->get()
                ->map(fn (AiConversation $c) => $this->formatConversation($c))
                ->values()
                ->all();

            return Response::success($conversations);
        } catch (\Exception $e) {
            error_log('TicketWise AI TicketController::conversations — ' . $e->getMessage());
            return Response::error('Could not load conversations.', 500);
        }
    }

    /**
     * POST /tickets/{id}/conversations
     *
     * Creates a new conversation for a ticket.
     * Accepts: system_prompt_id, model (optional — defaults to claude-haiku-4-5-20251001).
     * Used by Ticket Detail "New chat" button (Phase 3.5).
     */
    public function newConversation(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id = (int) ($request->input('id') ?? 0);

        try {
            $ticket = Ticket::find($id);
            if (!$ticket) {
                return Response::notFound('Ticket not found.');
            }

            $params  = $request->all();
            $systemPromptId = (int) ($params['system_prompt_id'] ?? 0);
            if ($systemPromptId > 0 && !SystemPrompt::find($systemPromptId)) {
                $systemPromptId = 0;
            }

            $validModels = ['claude-haiku-4-5-20251001', 'claude-sonnet-4-20250514', 'claude-opus-4-8'];
            $model = sanitize_text_field((string) ($params['model'] ?? 'claude-haiku-4-5-20251001'));
            if (!in_array($model, $validModels, true)) {
                $model = 'claude-haiku-4-5-20251001';
            }

            $convCount    = AiConversation::where('parent_type', 'ticket')->where('parent_id', $id)->count();
            $conversation = AiConversation::create([
                'parent_type'    => 'ticket',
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
            error_log('TicketWise AI TicketController::newConversation — ' . $e->getMessage());
            return Response::error('Could not create conversation.', 500);
        }
    }

    // ── Private helpers ────────────────────────────────────────────────────────

    /**
     * Batch-load conversation totals for a set of ticket IDs.
     * Returns an array keyed by ticket (parent) ID.
     * One DB query regardless of how many tickets are in the page.
     */
    private function loadConvTotals(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        return AiConversation::whereIn('parent_id', $ids)
            ->where('parent_type', 'ticket')
            ->selectRaw('parent_id, SUM(total_tokens) as total_tokens, SUM(total_cost_usd) as total_cost_usd')
            ->groupBy('parent_id')
            ->get()
            ->keyBy('parent_id')
            ->all();
    }

    private function formatTicket(Ticket $ticket, ?object $totals): array
    {
        return [
            'id'                     => (int)    $ticket->id,
            'freescout_id'           => (string) ($ticket->freescout_id           ?? ''),
            'freescout_url'          => (string) ($ticket->freescout_url          ?? ''),
            'title'                  => (string) ($ticket->title                  ?? ''),
            'customer_name'          => (string) ($ticket->customer_name          ?? ''),
            'customer_email'         => (string) ($ticket->customer_email         ?? ''),
            'category'               => (string) ($ticket->category               ?? ''),
            'priority'               => (string) ($ticket->priority               ?? ''),
            'status'                 => (string) ($ticket->status                 ?? 'Open'),
            'replies_count'          => (int)    ($ticket->replies_count          ?? 0),
            'first_response_minutes' => (int)    ($ticket->first_response_minutes ?? 0),
            'system_prompt_id'       => $ticket->system_prompt_id ? (int) $ticket->system_prompt_id : null,
            'system_prompt_name'             => (string) ($ticket->systemPrompt?->name           ?? ''),
            'system_prompt_slug'             => (string) ($ticket->systemPrompt?->slug           ?? ''),
            'total_tokens'           => (int)    ($totals?->total_tokens          ?? 0),
            'total_cost_usd'         => round((float) ($totals?->total_cost_usd   ?? 0.0), 6),
            'created_at'             => (string) ($ticket->created_at             ?? ''),
            'updated_at'             => (string) ($ticket->updated_at             ?? ''),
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
