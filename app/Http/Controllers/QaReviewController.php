<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Http\Controllers;

if (!defined('ABSPATH')) {
    exit;
}

use TicketWiseAI\App\Models\SystemPrompt;
use TicketWiseAI\App\Models\AiConversation;
use TicketWiseAI\App\Models\AiMessage;
use TicketWiseAI\App\Models\QaReview;
use TicketWiseAI\App\Models\TicketLog;
use TicketWiseAI\App\Services\ClaudeService;
use TicketWiseAI\App\Services\SettingsService;
use WP_REST_Response;
use TicketWiseAI\Framework\Http\Controller;
use TicketWiseAI\Framework\Http\Request;
use TicketWiseAI\Framework\Http\Response;

/**
 * Handles GET /qa-reviews, POST /qa-reviews, DELETE /qa-reviews/{id}.
 *
 * POST triggers a Claude QA review for a ticket_log_id:
 *  1. Load ticket + messages
 *  2. Find QA system prompt (is_qa_prompt = 1)
 *  3. Create tw_ai_conversations record
 *  4. Call ClaudeService::sendMessage() with QA prompt
 *  5. Parse JSON scores from response
 *  6. Save to tw_qa_reviews
 */
class QaReviewController extends Controller
{
    private SettingsService $settings;
    private ClaudeService $claude;

    public function __construct(Request $request)
    {
        parent::__construct($request);
        $this->settings = new SettingsService();
        $this->claude   = new ClaudeService($this->settings);
    }

    public function index(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $search   = sanitize_text_field((string) ($request->input('search')    ?? ''));
        $status   = sanitize_text_field((string) ($request->input('status')    ?? ''));
        $category = sanitize_text_field((string) ($request->input('category')  ?? ''));
        $dateFrom = sanitize_text_field((string) ($request->input('date_from') ?? ''));
        $dateTo   = sanitize_text_field((string) ($request->input('date_to')   ?? ''));
        $page     = max(1, (int) ($request->input('page') ?? 1));
        $perPage  = 20;

        try {
            $query = QaReview::with('ticketLog');

            if ($search !== '') {
                $like = '%' . $search . '%';
                $query->whereHas('ticketLog', function ($q) use ($like) {
                    $q->where('title', 'LIKE', $like)
                      ->orWhere('freescout_id', 'LIKE', $like);
                });
            }

            if ($status !== '') {
                // status is derived from score, filter by score range
                if ($status === 'action') {
                    $query->where('overall_score', '<', 50);
                } elseif ($status === 'needs') {
                    $query->whereBetween('overall_score', [50, 79]);
                } elseif ($status === 'good') {
                    $query->where('overall_score', '>=', 80);
                }
            }

            if ($category !== '') {
                $query->whereHas('ticketLog', function ($q) use ($category) {
                    $q->where('category', $category);
                });
            }

            if ($dateFrom !== '') {
                $query->whereDate('reviewed_at', '>=', $dateFrom);
            }

            if ($dateTo !== '') {
                $query->whereDate('reviewed_at', '<=', $dateTo);
            }

            $total   = $query->count();
            $reviews = $query->orderByDesc('reviewed_at')
                             ->skip(($page - 1) * $perPage)
                             ->take($perPage)
                             ->get();

            $data = $reviews->map(fn (QaReview $r) => $this->formatRow($r))->values()->all();

            return Response::success([
                'data'      => $data,
                'total'     => $total,
                'page'      => $page,
                'per_page'  => $perPage,
                'last_page' => (int) ceil(max(1, $total) / $perPage),
                'metrics'   => $this->computeMetrics(),
            ]);
        } catch (\Exception $e) {
            error_log('TicketWise AI QaReviewController::index — ' . $e->getMessage());
            return Response::error('Could not load QA reviews.', 500);
        }
    }

    public function store(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $ticketLogId = (int) ($request->input('ticket_log_id') ?? 0);
        if ($ticketLogId === 0) {
            return Response::validationError(['ticket_log_id' => ['ticket_log_id is required.']]);
        }

        $apiKey = $this->settings->get('anthropic_api_key', '');
        if (empty($apiKey)) {
            return Response::error('Anthropic API key is not configured. Please add it in Settings.', 424);
        }

        // Optional model override from the request (selected in the QA popover).
        $requestedModel = sanitize_text_field((string) ($request->input('model') ?? ''));
        $validModels    = [
            'claude-haiku-4-5-20251001',
            'claude-sonnet-4-6',
            'claude-opus-4-6',
            'claude-sonnet-4-20250514',
            'claude-opus-4-8',
        ];

        try {
            $ticket = TicketLog::with('messages')->find($ticketLogId);
            if (!$ticket) {
                return Response::notFound('Ticket log entry not found.');
            }

            // Find the QA system prompt
            $qaAgent = SystemPrompt::where('is_qa_prompt', 1)->first();
            if (!$qaAgent) {
                return Response::error('QA system prompt not found. Please ensure the default system prompts are seeded.', 500);
            }

            // Use the user-selected model if valid; fall back to the agent's configured model.
            $model = in_array($requestedModel, $validModels, true)
                ? $requestedModel
                : (string) ($qaAgent->model ?? 'claude-haiku-4-5-20251001');

            // Create conversation record
            $conversation = AiConversation::create([
                'parent_type'    => 'ticket_log',
                'parent_id'      => $ticketLogId,
                'system_prompt_id' => $qaAgent->id,
                'title'          => 'QA Review — ' . mb_substr((string) ($ticket->title ?? 'Ticket'), 0, 80),
                'model'          => $model,
                'total_tokens'   => 0,
                'total_cost_usd' => 0.0,
            ]);

            // Build QA prompt and call Claude
            $context      = $this->claude->buildQaContext($ticket);
            $systemPrompt = (string) ($qaAgent->system_prompt ?? 'You are a QA reviewer for support tickets.');
            $temperature  = (float) ($qaAgent->temperature ?? 0.2);

            $apiResponse = $this->claude->sendMessage(
                [['role' => 'user', 'content' => $context]],
                $model,
                $systemPrompt,
                1500,
                $temperature
            );

            $rawText = (string) ($apiResponse['content'][0]['text'] ?? '');
            $usage   = $apiResponse['usage'] ?? ['input_tokens' => 0, 'output_tokens' => 0];

            // Save assistant message
            $cost      = $this->claude->calculateCost($model, $usage);
            $aiMessage = AiMessage::create([
                'conversation_id' => $conversation->id,
                'role'            => 'assistant',
                'content'         => $rawText,
                'tokens_in'       => (int) ($usage['input_tokens']  ?? 0),
                'tokens_out'      => (int) ($usage['output_tokens'] ?? 0),
                'cost_usd'        => $cost,
                'model'           => $model,
            ]);

            // Log cost + update conversation totals
            $this->claude->logCost($conversation->id, $aiMessage->id, $usage, $model, 'qa_review');
            $totalTokens = ((int) ($usage['input_tokens'] ?? 0)) + ((int) ($usage['output_tokens'] ?? 0));
            $conversation->increment('total_tokens', $totalTokens);
            $conversation->increment('total_cost_usd', $cost);
            $this->claude->updateSystemPromptStats($qaAgent->id);

            // Parse scores from AI JSON response
            $scores = $this->parseScores($rawText);

            // Persist QA review
            $review = QaReview::create([
                'ticket_log_id'      => $ticketLogId,
                'conversation_id'    => $conversation->id,
                'score_tone'         => $scores['score_tone'],
                'score_completeness' => $scores['score_completeness'],
                'score_speed'        => $scores['score_speed'],
                'score_kb_usage'     => $scores['score_kb_usage'],
                'score_efficiency'   => $scores['score_efficiency'],
                'overall_score'      => $scores['overall_score'],
                'coaching_notes'     => wp_json_encode($scores['coaching']),
                'reviewed_at'        => gmdate('Y-m-d H:i:s'),
            ]);

            // Mark ticket log as QA-reviewed ('sent' is the valid enum value)
            $ticket->update(['qa_status' => 'sent']);

            $review->load('ticketLog');
            return Response::success($this->formatRow($review), 'QA review completed.', 201);
        } catch (\Exception $e) {
            error_log('TicketWise AI QaReviewController::store — ' . $e->getMessage());
            return Response::error('Could not run QA review: ' . $e->getMessage(), 500);
        }
    }

    public function destroy(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id = (int) ($request->input('id') ?? 0);

        try {
            $review = QaReview::find($id);
            if (!$review) {
                return Response::notFound('QA review not found.');
            }

            $review->delete();
            return Response::success(null, 'QA review deleted.');
        } catch (\Exception $e) {
            error_log('TicketWise AI QaReviewController::destroy — ' . $e->getMessage());
            return Response::error('Could not delete QA review.', 500);
        }
    }

    // ── Private helpers ────────────────────────────────────────────────────────

    private function computeMetrics(): array
    {
        global $wpdb;
        $table = 'tw_qa_reviews';

        $weekStart = date('Y-m-d', strtotime('monday this week'));

        $reviewedThisWeek = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE DATE(reviewed_at) >= %s",
            $weekStart
        ));

        $avgScore = (int) round((float) ($wpdb->get_var("SELECT AVG(overall_score) FROM {$table}") ?? 0));

        $actionRequired = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE overall_score < 50");

        $avgKb = (int) round((float) ($wpdb->get_var("SELECT AVG(score_kb_usage) FROM {$table}") ?? 0));

        return [
            'reviewed_this_week' => $reviewedThisWeek,
            'avg_qa_score'       => $avgScore,
            'action_required'    => $actionRequired,
            'kb_usage_rate'      => $avgKb,
        ];
    }

    private function formatRow(QaReview $r): array
    {
        $tl = $r->ticketLog;

        $coaching = [];
        if (!empty($r->coaching_notes)) {
            $decoded = json_decode((string) $r->coaching_notes, true);
            if (is_array($decoded)) {
                $coaching = $decoded;
            }
        }

        return [
            'id'                 => (int) $r->id,
            'ticket_log_id'      => (int) $r->ticket_log_id,
            'freescout_id'       => (string) ($tl->freescout_id ?? ''),
            'title'              => (string) ($tl->title ?? ''),
            'category'           => (string) ($tl->category ?? ''),
            'replies_count'      => (int) ($tl->replies_count ?? 0),
            'csat_score'         => null,
            'score_tone'         => (int) $r->score_tone,
            'score_completeness' => (int) $r->score_completeness,
            'score_speed'        => (int) $r->score_speed,
            'score_kb_usage'     => (int) $r->score_kb_usage,
            'score_efficiency'   => (int) $r->score_efficiency,
            'overall_score'      => (int) $r->overall_score,
            'coaching'           => $coaching,
            'reviewed_at'        => (string) ($r->reviewed_at ?? ''),
            'status'             => $this->deriveQaStatus((int) $r->overall_score),
        ];
    }

    private function deriveQaStatus(int $score): string
    {
        if ($score < 50) {
            return 'action';
        }
        if ($score < 80) {
            return 'needs';
        }
        return 'good';
    }

    /**
     * Parse Claude's JSON response for QA scores and coaching notes.
     *
     * Handles two response formats:
     *   Format A (desired): separate verdict/what_well/mistake/improve/how_handle fields
     *   Format B (fallback): single coaching_notes markdown string Claude sometimes returns
     */
    private function parseScores(string $text): array
    {
        $result = [
            'score_tone'         => 0,
            'score_completeness' => 0,
            'score_speed'        => 0,
            'score_kb_usage'     => 0,
            'score_efficiency'   => 0,
            'overall_score'      => 0,
            'coaching' => [
                'verdict'    => '',
                'what_well'  => '',
                'mistake'    => '',
                'improve'    => '',
                'how_handle' => '',
            ],
        ];

        if (preg_match('/\{[\s\S]*\}/u', $text, $match)) {
            $decoded = json_decode($match[0], true);
            if (is_array($decoded)) {
                $clamp = static fn ($v) => max(0, min(100, (int) ($v ?? 0)));

                $result['score_tone']         = $clamp($decoded['score_tone']         ?? 0);
                $result['score_completeness'] = $clamp($decoded['score_completeness'] ?? 0);
                $result['score_speed']        = $clamp($decoded['score_speed']        ?? 0);
                $result['score_kb_usage']     = $clamp($decoded['score_kb_usage']     ?? 0);
                $result['score_efficiency']   = $clamp($decoded['score_efficiency']   ?? 0);

                $result['overall_score'] = (int) round(
                    ($result['score_tone'] + $result['score_completeness'] +
                     $result['score_speed'] + $result['score_kb_usage'] +
                     $result['score_efficiency']) / 5
                );

                // Format A: separate fields (ideal)
                $verdict    = sanitize_textarea_field((string) ($decoded['verdict']    ?? ''));
                $what_well  = sanitize_textarea_field((string) ($decoded['what_well']  ?? ''));
                $mistake    = sanitize_textarea_field((string) ($decoded['mistake']    ?? ''));
                $improve    = sanitize_textarea_field((string) ($decoded['improve']    ?? ''));
                $how_handle = sanitize_textarea_field((string) ($decoded['how_handle'] ?? ''));

                // Format B fallback: Claude returned a single coaching_notes string
                if ($verdict === '' && $what_well === '' && isset($decoded['coaching_notes'])) {
                    $notes = (string) $decoded['coaching_notes'];
                    $extracted = $this->extractMarkdownSections($notes);
                    $what_well  = sanitize_textarea_field($extracted['what_well']);
                    $mistake    = sanitize_textarea_field($extracted['mistake']);
                    $improve    = sanitize_textarea_field($extracted['improve']);
                    $how_handle = sanitize_textarea_field($extracted['how_handle']);
                    $verdict    = sanitize_textarea_field(mb_substr($notes, 0, 1000));
                }

                $result['coaching'] = [
                    'verdict'    => $verdict,
                    'what_well'  => $what_well,
                    'mistake'    => $mistake,
                    'improve'    => $improve,
                    'how_handle' => $how_handle,
                ];

                return $result;
            }
        }

        if (!empty($text)) {
            $result['coaching']['verdict'] = mb_substr(sanitize_textarea_field($text), 0, 2000);
        }

        return $result;
    }

    /**
     * Parse markdown-section coaching_notes into separate fields.
     * Handles headers like "**What was done well:**", "**Areas for improvement:**", etc.
     */
    private function extractMarkdownSections(string $notes): array
    {
        $out = ['what_well' => '', 'mistake' => '', 'improve' => '', 'how_handle' => ''];

        preg_match_all('/\*\*([^*]+)\*\*:?\s*(.*?)(?=\s*\*\*[^*]+\*\*|\z)/su', $notes, $matches, PREG_SET_ORDER);

        foreach ($matches as $m) {
            $header  = strtolower(trim($m[1]));
            $content = trim($m[2]);

            if (str_contains($header, 'well') || str_contains($header, 'did well') || str_contains($header, 'done well')) {
                $out['what_well'] = $content;
            } elseif (str_contains($header, 'mistake') || str_contains($header, 'could improve') || str_contains($header, 'improvement')) {
                $out['mistake'] = $content;
            } elseif (str_contains($header, 'recommendation') || str_contains($header, 'improve') || str_contains($header, 'next time')) {
                $out['improve'] = $content;
            } elseif (str_contains($header, 'handle') || str_contains($header, 'step') || str_contains($header, 'guide')) {
                $out['how_handle'] = $content;
            }
        }

        return $out;
    }
}
