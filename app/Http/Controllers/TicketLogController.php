<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Http\Controllers;

if (!defined('ABSPATH')) {
    exit;
}

use TicketWiseAI\App\Models\TicketLog;
use TicketWiseAI\App\Models\TicketLogMessage;
use Illuminate\Support\Facades\DB;
use WP_REST_Response;
use TicketWiseAI\Framework\Http\Controller;
use TicketWiseAI\Framework\Http\Request;
use TicketWiseAI\Framework\Http\Response;

/**
 * Handles CRUD for /ticket-log + detail view.
 *
 * Security rules (security.md §1, §3):
 *   - current_user_can('manage_options') checked on every method.
 *   - All input sanitized before any DB write.
 *   - ENUM fields validated against whitelist.
 *   - Raw paste parsed server-side — no user content written to v-html.
 */
class TicketLogController extends Controller
{
    private const VALID_CATEGORIES  = ['Bug', 'How-to', 'Config', 'Integration', 'App', 'General'];
    private const VALID_PRIORITIES  = ['Low', 'Medium', 'High', 'Urgent'];
    private const VALID_STATUSES    = ['Solved', 'Closed'];
    private const VALID_QA_STATUSES = ['open', 'pending', 'waiting', 'closed', 'sent'];

    public function __construct(Request $request)
    {
        parent::__construct($request);
    }

    /**
     * GET /ticket-log
     *
     * Returns paginated, filtered list + 4 metric card totals.
     * Filters: search, period, date_from, date_to, status, category, page.
     * Metrics are computed from the full dataset (not filtered).
     */
    public function index(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $search   = sanitize_text_field((string) ($request->input('search')    ?? ''));
        $period   = sanitize_text_field((string) ($request->input('period')    ?? 'all'));
        $dateFrom = sanitize_text_field((string) ($request->input('date_from') ?? ''));
        $dateTo   = sanitize_text_field((string) ($request->input('date_to')   ?? ''));
        $status   = sanitize_text_field((string) ($request->input('status')    ?? ''));
        $category = sanitize_text_field((string) ($request->input('category')  ?? ''));
        $page     = max(1, (int) ($request->input('page') ?? 1));
        $perPage  = 20;

        try {
            $query = TicketLog::query();

            if ($search !== '') {
                $like = '%' . $search . '%';
                $query->where(function ($q) use ($like) {
                    $q->where('title', 'LIKE', $like)
                      ->orWhere('freescout_id', 'LIKE', $like)
                      ->orWhere('customer_name', 'LIKE', $like)
                      ->orWhere('customer_email', 'LIKE', $like)
                      ->orWhere('tags', 'LIKE', $like)
                      ->orWhere('week_label', 'LIKE', $like);
                });
            }

            if ($status !== '' && in_array($status, self::VALID_STATUSES, true)) {
                $query->where('status', $status);
            }

            if ($category !== '' && in_array($category, self::VALID_CATEGORIES, true)) {
                $query->where('category', $category);
            }

            [$periodFrom, $periodTo] = $this->resolvePeriodRange($period);

            $effectiveFrom = $dateFrom !== '' ? $dateFrom : $periodFrom;
            $effectiveTo   = $dateTo   !== '' ? $dateTo   : $periodTo;

            if ($effectiveFrom !== null) {
                $query->whereDate('closed_date', '>=', $effectiveFrom);
            }

            if ($effectiveTo !== null) {
                $query->whereDate('closed_date', '<=', $effectiveTo);
            }

            $total   = $query->count();
            $tickets = $query->orderByDesc('closed_date')
                             ->orderByDesc('created_at')
                             ->skip(($page - 1) * $perPage)
                             ->take($perPage)
                             ->get();

            $data = $tickets
                ->map(fn (TicketLog $t) => $this->formatRow($t))
                ->values()
                ->all();

            return Response::success([
                'data'      => $data,
                'total'     => $total,
                'page'      => $page,
                'per_page'  => $perPage,
                'last_page' => (int) ceil(max(1, $total) / $perPage),
                'metrics'   => $this->computeMetrics(),
            ]);
        } catch (\Exception $e) {
            error_log('TicketWise AI TicketLogController::index — ' . $e->getMessage());
            return Response::error('Could not load ticket log.', 500);
        }
    }

    /**
     * GET /ticket-log/{id}
     *
     * Returns a single ticket log entry with its parsed messages.
     * Used by Ticket Log Detail page (Phase 3.7).
     */
    public function show(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id = (int) ($request->input('id') ?? 0);

        try {
            $ticket = TicketLog::with(['messages', 'qaReview'])->find($id);
            if (!$ticket) {
                return Response::notFound('Ticket log entry not found.');
            }

            return Response::success($this->formatDetail($ticket));
        } catch (\Exception $e) {
            error_log('TicketWise AI TicketLogController::show — ' . $e->getMessage());
            return Response::error('Could not load ticket log entry.', 500);
        }
    }

    /**
     * POST /ticket-log
     *
     * Creates a ticket log entry and its messages.
     * Accepts raw_paste text — parsed server-side into tw_ticket_log_messages rows.
     * If raw_paste is provided and certain fields are empty, auto-extracts them.
     */
    public function store(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $params = $request->all();

        $rawPaste = (string) ($params['raw_paste'] ?? '');
        if ($rawPaste !== '') {
            $params = $this->autofillFromPaste($params, $rawPaste);
        }

        $title = sanitize_text_field((string) ($params['title'] ?? ''));
        if ($title === '') {
            return Response::validationError(['title' => ['Ticket title is required.']]);
        }

        try {
            $portfolioNote = sanitize_textarea_field((string) ($params['portfolio_note'] ?? ''));
            $needsNote     = ($portfolioNote === '' || strlen($portfolioNote) < 18) ? 1 : 0;

            $ticket = TicketLog::create([
                'freescout_id'            => mb_substr(sanitize_text_field((string) ($params['freescout_id']   ?? '')), 0, 20),
                'freescout_url'           => esc_url_raw((string) ($params['freescout_url'] ?? '')),
                'title'                   => $title,
                'customer_name'           => mb_substr(sanitize_text_field((string) ($params['customer_name']  ?? '')), 0, 200),
                'customer_email'          => mb_substr(sanitize_email((string)       ($params['customer_email'] ?? '')), 0, 200),
                'category'                => $this->sanitizeEnum((string) ($params['category'] ?? ''), self::VALID_CATEGORIES, 'General'),
                'priority'                => $this->sanitizeEnum((string) ($params['priority'] ?? ''), self::VALID_PRIORITIES, 'Medium'),
                'status'                  => $this->sanitizeEnum((string) ($params['status']   ?? ''), self::VALID_STATUSES, 'Solved'),
                'week_label'              => mb_substr(sanitize_text_field((string) ($params['week_label']   ?? '')), 0, 20),
                'closed_date'             => $this->sanitizeDate((string) ($params['closed_date'] ?? '')),
                'portfolio_note'          => $portfolioNote,
                'ai_summary'              => sanitize_textarea_field((string) ($params['ai_summary'] ?? '')),
                'tags'                    => mb_substr(sanitize_text_field((string) ($params['tags'] ?? '')), 0, 500),
                'needs_note'              => $needsNote,
                'qa_status'               => $this->sanitizeNullableEnum((string) ($params['qa_status'] ?? ''), self::VALID_QA_STATUSES),
                'replies_count'           => 0,
                'first_response_minutes'  => 0,
            ]);

            $messages = $this->resolveMessages($rawPaste, $params, $ticket->customer_name);
            $this->saveMessages($ticket->id, $messages);

            if (!empty($messages)) {
                $ticket->update(['replies_count' => count($messages)]);
            }

            $ticket->load('messages');

            return Response::success($this->formatDetail($ticket), 'Ticket log entry created.', 201);
        } catch (\Exception $e) {
            error_log('TicketWise AI TicketLogController::store — ' . $e->getMessage());
            return Response::error('Could not create ticket log entry.', 500);
        }
    }

    /**
     * PUT /ticket-log/{id}
     *
     * Partial update. If raw_paste or messages are provided, replaces all messages.
     */
    public function update(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id     = (int) ($request->input('id') ?? 0);
        $params = $request->all();

        try {
            $ticket = TicketLog::find($id);
            if (!$ticket) {
                return Response::notFound('Ticket log entry not found.');
            }

            $data = [];

            if (isset($params['title'])) {
                $title = sanitize_text_field((string) $params['title']);
                if ($title === '') {
                    return Response::validationError(['title' => ['Ticket title is required.']]);
                }
                $data['title'] = $title;
            }

            foreach (['freescout_id'] as $field) {
                if (isset($params[$field])) {
                    $data[$field] = mb_substr(sanitize_text_field((string) $params[$field]), 0, 20);
                }
            }

            if (isset($params['freescout_url'])) {
                $data['freescout_url'] = esc_url_raw((string) $params['freescout_url']);
            }

            foreach (['customer_name'] as $field) {
                if (isset($params[$field])) {
                    $data[$field] = mb_substr(sanitize_text_field((string) $params[$field]), 0, 200);
                }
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
                $data['status'] = $this->sanitizeEnum((string) $params['status'], self::VALID_STATUSES, $ticket->status ?? 'Solved');
            }

            if (isset($params['week_label'])) {
                $data['week_label'] = mb_substr(sanitize_text_field((string) $params['week_label']), 0, 20);
            }

            if (isset($params['closed_date'])) {
                $data['closed_date'] = $this->sanitizeDate((string) $params['closed_date']);
            }

            if (isset($params['tags'])) {
                $data['tags'] = mb_substr(sanitize_text_field((string) $params['tags']), 0, 500);
            }

            if (isset($params['portfolio_note'])) {
                $note          = sanitize_textarea_field((string) $params['portfolio_note']);
                $data['portfolio_note'] = $note;
                $data['needs_note']     = ($note === '' || strlen($note) < 18) ? 1 : 0;
            }

            if (isset($params['ai_summary'])) {
                $data['ai_summary'] = sanitize_textarea_field((string) $params['ai_summary']);
            }

            if (isset($params['qa_status'])) {
                $data['qa_status'] = $this->sanitizeNullableEnum((string) $params['qa_status'], self::VALID_QA_STATUSES);
            }

            $rawPaste = (string) ($params['raw_paste'] ?? '');
            $hasMessages = $rawPaste !== '' || isset($params['messages']);

            if ($hasMessages) {
                $messages = $this->resolveMessages($rawPaste, $params, $ticket->customer_name ?? '');
                TicketLogMessage::where('ticket_log_id', $id)->delete();
                $this->saveMessages($id, $messages);
                $data['replies_count'] = count($messages);
            }

            if (!empty($data)) {
                $ticket->fill($data)->save();
            }

            $ticket->load('messages');

            return Response::success($this->formatDetail($ticket->fresh()), 'Ticket log entry updated.');
        } catch (\Exception $e) {
            error_log('TicketWise AI TicketLogController::update — ' . $e->getMessage());
            return Response::error('Could not update ticket log entry.', 500);
        }
    }

    /**
     * DELETE /ticket-log/{id}
     *
     * Deletes the entry. Messages are deleted first (no DB-level cascade defined).
     */
    public function destroy(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id = (int) ($request->input('id') ?? 0);

        try {
            $ticket = TicketLog::find($id);
            if (!$ticket) {
                return Response::notFound('Ticket log entry not found.');
            }

            TicketLogMessage::where('ticket_log_id', $id)->delete();
            $ticket->delete();

            return Response::success(null, 'Ticket log entry deleted.');
        } catch (\Exception $e) {
            error_log('TicketWise AI TicketLogController::destroy — ' . $e->getMessage());
            return Response::error('Could not delete ticket log entry.', 500);
        }
    }

    // ── Private helpers ────────────────────────────────────────────────────────

    /**
     * Compute the 4 metric card values from the full dataset.
     */
    private function computeMetrics(): array
    {
        global $wpdb;
        $table = 'tw_ticket_log';

        $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");

        [$weekStart, $weekEnd] = $this->resolvePeriodRange('week');
        $weekCount = 0;
        if ($weekStart !== null && $weekEnd !== null) {
            $weekCount = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE closed_date >= %s AND closed_date <= %s",
                $weekStart,
                $weekEnd
            ));
        }

        $topCategoryRow = $wpdb->get_row(
            "SELECT category, COUNT(*) AS cnt FROM {$table} GROUP BY category ORDER BY cnt DESC LIMIT 1"
        );
        $topCategory = $topCategoryRow ? (string) $topCategoryRow->category : '—';

        $needsNote = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$table} WHERE needs_note = 1"
        );

        return [
            'logged_this_week' => $weekCount,
            'total_references' => $total,
            'top_category'     => $topCategory,
            'needs_note'       => $needsNote,
        ];
    }

    /**
     * Resolve period (week/month/quarter/all) to [from, to] as YYYY-MM-DD strings.
     * Returns [null, null] for 'all'.
     *
     * @return array{0: string|null, 1: string|null}
     */
    private function resolvePeriodRange(string $period): array
    {
        $now = new \DateTime('now', new \DateTimeZone('UTC'));

        switch ($period) {
            case 'week':
                $dow   = (int) $now->format('w');
                $start = (clone $now)->modify("-{$dow} days");
                $end   = (clone $start)->modify('+6 days');
                return [$start->format('Y-m-d'), $end->format('Y-m-d')];

            case 'month':
                return [
                    $now->format('Y-m-01'),
                    $now->format('Y-m-t'),
                ];

            case 'quarter':
                $month    = (int) $now->format('n');
                $qStart   = (int) (floor(($month - 1) / 3) * 3) + 1;
                $qEnd     = $qStart + 2;
                $startStr = $now->format('Y') . '-' . str_pad((string) $qStart, 2, '0', STR_PAD_LEFT) . '-01';
                $endStr   = (new \DateTime($now->format('Y') . '-' . str_pad((string) $qEnd, 2, '0', STR_PAD_LEFT) . '-01'))
                                ->modify('last day of this month')
                                ->format('Y-m-d');
                return [$startStr, $endStr];

            default:
                return [null, null];
        }
    }

    /**
     * Parse raw FreeScout paste text into a messages array.
     *
     * PHP port of the JS parseTicketLogPaste() function in the prototype.
     * Splits on blank lines first; falls back to name/date-line detection.
     *
     * @return array<int, array{sender_name: string, sender_role: string, sent_at: string|null, body: string}>
     */
    private function parseRawPaste(string $raw, string $fallbackCustomer): array
    {
        $raw = trim(str_replace("\r", '', $raw));
        if ($raw === '') {
            return [];
        }

        // Step 1: Split by blank lines into rough blocks.
        $roughBlocks = array_values(array_filter(
            array_map('trim', preg_split('/\n\s*\n+/', $raw) ?: [])
        ));

        if (empty($roughBlocks)) {
            $roughBlocks = [$raw];
        }

        // Step 2: Inline split — FreeScout sometimes appends AI Bot notes directly
        // after an agent reply with no blank line separator. Split each rough block
        // at any "AI Bot" line that is not the very first line of that block.
        $expanded = [];
        foreach ($roughBlocks as $block) {
            $bLines  = explode("\n", $block);
            $current = [];
            foreach ($bLines as $bLine) {
                $t = trim($bLine);
                if (!empty($current) && preg_match('/^AI\s+Bot\b/i', $t)) {
                    $sub = trim(implode("\n", $current));
                    if ($sub !== '') {
                        $expanded[] = $sub;
                    }
                    $current = [];
                }
                $current[] = $bLine;
            }
            if (!empty($current)) {
                $sub = trim(implode("\n", $current));
                if ($sub !== '') {
                    $expanded[] = $sub;
                }
            }
        }
        $roughBlocks = array_values(array_filter($expanded));

        // Step 3: Merge consecutive blocks that have no message header back into
        // the preceding block — they are paragraph continuations of one reply.
        if (count($roughBlocks) > 1) {
            $blocks = [];
            foreach ($roughBlocks as $block) {
                if (!empty($blocks) && !$this->hasMessageHeader($block)) {
                    $blocks[count($blocks) - 1] .= "\n\n" . $block;
                } else {
                    $blocks[] = $block;
                }
            }
        } else {
            // Fallback: split on lines that look like a new message header
            $split = preg_split(
                '/\n(?=(?:Customer|Support|Agent|You|Me|Rezwan|Pending|[A-Z][A-Za-z .\'-]{1,45})\s*(?:-|–|\|)|(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)\s+\d{1,2})/u',
                $raw
            );
            $blocks = array_values(array_filter(array_map('trim', $split ?: [])));
            if (empty($blocks)) {
                $blocks = [$raw];
            }
        }

        $messages = [];

        foreach ($blocks as $index => $block) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", $block))));
            if (empty($lines)) {
                continue;
            }

            $dateIndex = -1;
            $roleIndex = -1;

            foreach ($lines as $i => $line) {
                if ($dateIndex === -1 && $this->looksLikeDate($line)) {
                    $dateIndex = $i;
                }
                if ($roleIndex === -1 && preg_match('/^(customer|support|agent|you|me|pending)$/i', $line)) {
                    $roleIndex = $i;
                }
            }

            $roleLine   = $roleIndex >= 0 ? $lines[$roleIndex] : '';
            $firstLine  = $lines[0] ?? '';
            $isAgent    = (bool) preg_match('/\b(support|agent|you|me|rezwan|pending)\b/i', $roleLine . ' ' . $firstLine);
            $role       = $isAgent ? 'agent' : 'customer';

            $fromLine = null;
            foreach ($lines as $i => $line) {
                if ($i === $dateIndex || $i === $roleIndex) {
                    continue;
                }
                if ($this->looksLikeDate($line)) {
                    continue;
                }
                if (preg_match('/^(from|to|cc|bcc|status|assigned|mailbox|created|closed|solved|reply)$/i', $line)) {
                    continue;
                }
                if (preg_match('/^https?:/i', $line)) {
                    continue;
                }
                $fromLine = $line;
                break;
            }

            if ($fromLine === null) {
                $fromLine = $role === 'agent' ? 'Rezwan' : ($fallbackCustomer ?: 'Customer');
            }

            $from = trim((string) preg_replace('/\s*[-–|].*$/u', '', (string) preg_replace('/\s*<[^>]+>/', '', $fromLine)));
            if ($from === '') {
                $from = $role === 'agent' ? 'Rezwan' : ($fallbackCustomer ?: 'Customer');
            }

            // FreeScout shows the logged-in agent's messages as "you", "me", or "Pending".
            // Map all three to the agent's real name and force the role to agent.
            if (preg_match('/^(you|me|pending)$/i', $from)) {
                $from = 'Rezwan';
                $role = 'agent';
            }

            // Guard: if the block has no role keyword and no date line, the first
            // content line we detected as a "name" may actually be message body text.
            // A real sender name is short and has no sentence-ending punctuation.
            // If it fails that check, reset to fallback and include the whole block as body.
            if ($dateIndex === -1 && $roleIndex === -1
                && (mb_strlen($from) > 60 || preg_match('/[.!?,;:]\s*$/u', $from))
            ) {
                $from      = $role === 'agent' ? 'Rezwan' : ($fallbackCustomer ?: 'Customer');
                $fromLine  = null; // prevent body loop from skipping the first line
                $time      = '';
                $bodyStart = 0;
            } else {
                $time      = $dateIndex >= 0 ? $lines[$dateIndex] : '';
                $bodyStart = $dateIndex >= 0 ? $dateIndex + 1 : max($roleIndex + 1, 1);
            }

            $bodyLines = [];
            for ($i = $bodyStart; $i < count($lines); $i++) {
                $line = $lines[$i];
                if ($line === $fromLine) {
                    continue;
                }
                if (preg_match('/^(customer|support|agent|you|me|rezwan|pending)$/i', $line)) {
                    continue;
                }
                $bodyLines[] = $line;
            }

            $body = implode("\n", $bodyLines);
            if (trim($body) === '') {
                $body = $block;
            }

            $messages[] = [
                'sender_name' => $from,
                'sender_role' => $role,
                'sent_at'     => $time !== '' ? $this->parseSentAt($time) : null,
                'body'        => $body,
            ];
        }

        return $messages;
    }

    /**
     * Returns true if the line looks like a date or timestamp string.
     * Handles absolute dates, relative FreeScout timestamps ("42 min ago"),
     * and common time-of-day patterns.
     */
    private function looksLikeDate(string $line): bool
    {
        return (bool) preg_match(
            '/(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)\s+\d{1,2},?\s+\d{4}'  // Jan 5, 2026
            . '|\d{4}-\d{2}-\d{2}'                                                       // 2026-01-05
            . '|\d{1,2}\/\d{1,2}\/\d{2,4}'                                               // 5/1/26
            . '|\d{1,3}\s+(?:min|mins|minute|minutes|hour|hours|hr|hrs|day|days|week|weeks)\s+ago'  // 42 min ago
            . '|(?:today|yesterday)\s+at\s+\d{1,2}:\d{2}'                                // Today at 3:45
            . '|\d{1,2}:\d{2}\s*(?:AM|PM|am|pm)'                                         // 3:45 PM
            . '|(?:Mon|Tue|Wed|Thu|Fri|Sat|Sun),?\s+\d{1,2}\s+(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)'  // Thu, 4 Jun
            . '/i',
            $line
        );
    }

    /**
     * Returns true if the block is an automated bot/feedback block that must be excluded.
     *
     * Two cases:
     *   1. First line starts with "AI Bot" (FreeScout pastes it as "AI Bot 23 hours ago" etc.)
     *   2. Content contains FreeScout feedback-reminder markers regardless of sender name
     *      (covers "Final Feedback Reminder" blocks sent from info@... addresses)
     */
    private function isBotBlock(string $block): bool
    {
        $lines  = array_values(array_filter(array_map('trim', explode("\n", $block))));
        $sender = $lines[0] ?? '';

        if (preg_match('/^AI\s+Bot\b/i', $sender)) {
            return true;
        }

        if (preg_match(
            '/Generated\s+by\s+FreeScout\s+AI\s+Agent|feedback\s+reminder|Rate\s+AI\s+Analysis/i',
            $block
        )) {
            return true;
        }

        return false;
    }

    /**
     * Returns true if the block starts with a recognisable FreeScout message header:
     * a short name-like line (≤50 chars, no sentence punctuation) followed within
     * the first 3 lines by either a role keyword (Customer/Support) or a date line.
     *
     * Used to decide whether a blank-line-separated block is a NEW message or a
     * paragraph continuation of the previous message.
     */
    private function hasMessageHeader(string $block): bool
    {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $block))));
        if (empty($lines)) {
            return false;
        }

        // AI Bot lines always start their own block — even single-line blocks.
        // FreeScout pastes AI Bot notes as "AI Bot 23 hours ago" (name + timestamp on one line).
        if (preg_match('/^AI\s+Bot\b/i', $lines[0])) {
            return true;
        }

        if (count($lines) < 2) {
            return false;
        }

        // Check up to the first 5 lines for a date/role — FreeScout message headers
        // follow the pattern: Name / From: / To: / Timestamp (line 4), so 3 lines
        // is not enough to catch the date.
        $first5  = array_slice($lines, 0, min(5, count($lines)));
        $hasRole = false;
        $hasDate = false;
        $hasName = false;

        foreach ($first5 as $i => $line) {
            if (preg_match('/^(customer|support|agent|you|me|pending)$/i', $line)) {
                $hasRole = true;
            }
            if ($this->looksLikeDate($line)) {
                $hasDate = true;
            }
            if ($i === 0
                && mb_strlen($line) <= 50
                && preg_match('/^[A-Za-zÀ-ÿ][\w\s.\'-]{0,49}$/u', $line)
                && !preg_match('/[.!?,;:]\s*$/u', $line)
            ) {
                $hasName = true;
            }
        }

        return $hasName && ($hasRole || $hasDate);
    }

    /**
     * Parses a date-ish string to MySQL DATETIME. Returns null on failure.
     */
    private function parseSentAt(string $time): ?string
    {
        $ts = strtotime($time);
        if ($ts === false || $ts === -1) {
            return null;
        }
        return gmdate('Y-m-d H:i:s', $ts);
    }

    /**
     * Auto-fill missing fields from raw paste (mirrors JS autofillTicketLogFromPaste).
     */
    private function autofillFromPaste(array $params, string $raw): array
    {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $raw))));

        if (empty($params['freescout_id']) || $params['freescout_id'] === '') {
            if (preg_match('/#?(\d{5,})/', $raw, $m)) {
                $params['freescout_id'] = $m[1];
            }
        }

        if (empty($params['freescout_url']) || $params['freescout_url'] === '') {
            if (preg_match('/https?:\/\/\S+/i', $raw, $m)) {
                $params['freescout_url'] = rtrim($m[0], ').,');
            }
        }

        if (empty($params['customer_email']) || $params['customer_email'] === '') {
            if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $raw, $m)) {
                $params['customer_email'] = $m[0];
            }
        }

        if (empty($params['title']) || $params['title'] === '') {
            foreach ($lines as $line) {
                if (preg_match('/^#?\d{5,}$/i', $line)) {
                    continue;
                }
                if (preg_match('/^(customer|support|status|assigned|mailbox|created|closed|solved|https?:)/i', $line)) {
                    continue;
                }
                if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $line)) {
                    continue;
                }
                if ($this->looksLikeDate($line)) {
                    continue;
                }
                $params['title'] = $line;
                break;
            }
        }

        return $params;
    }

    /**
     * Determine messages to save: prefer raw_paste parsing,
     * then fall back to pre-parsed messages array in params.
     *
     * @return array<int, array{sender_name: string, sender_role: string, sent_at: string|null, body: string}>
     */
    private function resolveMessages(string $rawPaste, array $params, string $customerName): array
    {
        if ($rawPaste !== '') {
            return $this->parseRawPaste($rawPaste, $customerName);
        }

        if (!empty($params['messages']) && is_array($params['messages'])) {
            $out = [];
            foreach ($params['messages'] as $m) {
                if (!is_array($m)) {
                    continue;
                }
                $senderName = sanitize_text_field((string) ($m['sender_name'] ?? ($m['from'] ?? '')));
                $roleRaw    = strtolower(trim((string) ($m['sender_role'] ?? ($m['role'] ?? ''))));
                $role       = in_array($roleRaw, ['agent', 'support'], true) ? 'agent' : 'customer';
                $body       = sanitize_textarea_field((string) ($m['body'] ?? ''));
                if ($body === '') {
                    continue;
                }
                $out[] = [
                    'sender_name' => $senderName ?: 'Unknown',
                    'sender_role' => $role,
                    'sent_at'     => $this->parseSentAt((string) ($m['sent_at'] ?? ($m['time'] ?? ''))),
                    'body'        => $body,
                ];
            }
            return $out;
        }

        return [];
    }

    /**
     * Bulk-insert parsed messages for a ticket log entry.
     *
     * @param array<int, array{sender_name: string, sender_role: string, sent_at: string|null, body: string}> $messages
     */
    private function saveMessages(int $ticketLogId, array $messages): void
    {
        foreach ($messages as $msg) {
            TicketLogMessage::create([
                'ticket_log_id' => $ticketLogId,
                'sender_name'   => mb_substr(sanitize_text_field($msg['sender_name']), 0, 200),
                'sender_role'   => in_array($msg['sender_role'], ['agent', 'customer', 'system'], true)
                                       ? $msg['sender_role']
                                       : 'customer',
                'body'          => sanitize_textarea_field($msg['body']),
                'sent_at'       => $msg['sent_at'],
            ]);
        }
    }

    /**
     * Sanitize a date value; accept YYYY-MM-DD or any PHP-parseable date.
     * Returns null if unparseable, keeping the column nullable.
     */
    private function sanitizeDate(string $value): ?string
    {
        $value = sanitize_text_field($value);
        if ($value === '') {
            return null;
        }
        $ts = strtotime($value);
        if ($ts === false || $ts === -1) {
            return null;
        }
        return gmdate('Y-m-d', $ts);
    }

    private function sanitizeEnum(string $value, array $valid, string $default): string
    {
        return in_array($value, $valid, true) ? $value : $default;
    }

    private function sanitizeNullableEnum(string $value, array $valid): ?string
    {
        return in_array($value, $valid, true) ? $value : null;
    }

    /**
     * Format a ticket log row for the list endpoint (no messages).
     */
    private function formatRow(TicketLog $t): array
    {
        return [
            'id'                     => (int)    $t->id,
            'freescout_id'           => (string) ($t->freescout_id   ?? ''),
            'freescout_url'          => (string) ($t->freescout_url  ?? ''),
            'title'                  => (string) ($t->title          ?? ''),
            'customer_name'          => (string) ($t->customer_name  ?? ''),
            'customer_email'         => (string) ($t->customer_email ?? ''),
            'category'               => (string) ($t->category       ?? ''),
            'priority'               => (string) ($t->priority       ?? 'Medium'),
            'status'                 => (string) ($t->status         ?? 'Solved'),
            'replies_count'          => (int)    ($t->replies_count  ?? 0),
            'first_response_minutes' => (int)    ($t->first_response_minutes ?? 0),
            'week_label'             => (string) ($t->week_label     ?? ''),
            'closed_date'            => (string) ($t->closed_date    ?? ''),
            'portfolio_note'         => (string) ($t->portfolio_note ?? ''),
            'ai_summary'             => (string) ($t->ai_summary     ?? ''),
            'tags'                   => (string) ($t->tags           ?? ''),
            'needs_note'             => (bool)   ($t->needs_note     ?? true),
            'qa_status'              => ($t->qa_status !== null && $t->qa_status !== '') ? (string) $t->qa_status : null,
            'created_at'             => (string) ($t->created_at     ?? ''),
            'updated_at'             => (string) ($t->updated_at     ?? ''),
        ];
    }

    /**
     * Format a ticket log entry with its messages for the detail endpoint.
     */
    private function formatDetail(TicketLog $t): array
    {
        $row      = $this->formatRow($t);
        $messages = ($t->messages ?? collect())->map(fn (TicketLogMessage $m) => [
            'id'          => (int)    $m->id,
            'sender_name' => (string) ($m->sender_name ?? ''),
            'sender_role' => (string) ($m->sender_role ?? 'customer'),
            'body'        => (string) ($m->body        ?? ''),
            'sent_at'     => (string) ($m->sent_at     ?? ''),
            'created_at'  => (string) ($m->created_at  ?? ''),
        ])->values()->all();

        $row['messages']       = $messages;
        $row['replies_count']  = count($messages); // authoritative: actual stored messages
        $row['qa_review'] = $t->qaReview ? [
            'overall_score' => (int) ($t->qaReview->overall_score ?? 0),
            'reviewed_at'   => (string) ($t->qaReview->reviewed_at ?? ''),
        ] : null;

        return $row;
    }
}
