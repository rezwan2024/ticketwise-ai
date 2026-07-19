<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Http\Controllers;

if (!defined('ABSPATH')) {
    exit;
}

use TicketWiseAI\App\Models\SystemPrompt;
use TicketWiseAI\App\Models\AiConversation;
use TicketWiseAI\App\Models\AiMessage;
use TicketWiseAI\App\Models\ProdIssue;
use TicketWiseAI\App\Models\StudyTicket;
use TicketWiseAI\App\Models\Ticket;
use TicketWiseAI\App\Services\ClaudeService;
use TicketWiseAI\App\Services\SettingsService;
use WP_REST_Response;
use TicketWiseAI\Framework\Http\Controller;
use TicketWiseAI\Framework\Http\Request;
use TicketWiseAI\Framework\Http\Response;

/**
 * Shared conversation + message controller.
 *
 * Serves three parent types via `tw_ai_conversations.parent_type`:
 *   ticket | prod_issue | study_ticket
 *
 * Security (security.md §1, §8, §10):
 *   - current_user_can('manage_options') on every method.
 *   - Customer email masked before any context string is sent to Anthropic.
 *   - API errors logged server-side only; safe message returned to Vue.
 *   - API key never logged.
 */
class ConversationController extends Controller
{
    private const VALID_MODELS = [
        'claude-haiku-4-5-20251001',
        'claude-sonnet-4-20250514',
        'claude-sonnet-4-6',
        'claude-opus-4-8',
        'claude-opus-4-6',
    ];

    private const DEFAULT_SYSTEM_PROMPT =
        'You are a helpful BuddyBoss T2 technical support assistant. ' .
        'Help the support agent resolve customer tickets efficiently and professionally. ' .
        'Always be concise, accurate, and focus on actionable next steps.';

    private SettingsService $settings;
    private ClaudeService   $claude;

    public function __construct(Request $request)
    {
        parent::__construct($request);
        $this->settings = new SettingsService();
        $this->claude   = new ClaudeService($this->settings);
    }

    // ── Endpoints ──────────────────────────────────────────────────────────

    /**
     * DELETE /conversations/{id}
     *
     * Deletes a conversation and all its messages.
     */
    public function destroy(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id = (int) ($request->input('id') ?? 0);

        try {
            $conversation = AiConversation::find($id);
            if (!$conversation) {
                return Response::notFound('Conversation not found.');
            }

            AiMessage::where('conversation_id', $id)->delete();
            $conversation->delete();

            return Response::success(['id' => $id]);
        } catch (\Exception $e) {
            error_log('TicketWise AI ConversationController::destroy — ' . $e->getMessage());
            return Response::error('Could not delete conversation.', 500);
        }
    }

    /**
     * PATCH /conversations/{id}
     *
     * Lightweight update — accepts `model` (and optionally `title`).
     * Called immediately when the user changes model in the chatbox dropdown.
     */
    public function update(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id     = (int) ($request->input('id') ?? 0);
        $params = $request->all();

        try {
            $conversation = AiConversation::find($id);
            if (!$conversation) {
                return Response::notFound('Conversation not found.');
            }

            if (isset($params['model'])) {
                $model = sanitize_text_field((string) $params['model']);
                if (in_array($model, self::VALID_MODELS, true)) {
                    $conversation->model = $model;
                }
            }

            if (isset($params['title'])) {
                $conversation->title = mb_substr(sanitize_text_field((string) $params['title']), 0, 300);
            }

            $conversation->save();

            return Response::success([
                'id'    => (int)    $conversation->id,
                'model' => (string) ($conversation->model ?? ''),
                'title' => (string) ($conversation->title ?? ''),
            ]);
        } catch (\Exception $e) {
            error_log('TicketWise AI ConversationController::update — ' . $e->getMessage());
            return Response::error('Could not update conversation.', 500);
        }
    }

    /**
     * GET /conversations/{id}/messages
     *
     * Returns all messages in a conversation, ordered oldest first.
     * Used by the chatbox to render message history on load.
     */
    public function messages(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id = (int) ($request->input('id') ?? 0);

        try {
            $conversation = AiConversation::find($id);
            if (!$conversation) {
                return Response::notFound('Conversation not found.');
            }

            $messages = AiMessage::where('conversation_id', $id)
                ->orderBy('created_at')
                ->orderBy('id')
                ->get()
                ->map(fn (AiMessage $m) => $this->formatMessage($m))
                ->values()
                ->all();

            return Response::success($messages);
        } catch (\Exception $e) {
            error_log('TicketWise AI ConversationController::messages — ' . $e->getMessage());
            return Response::error('Could not load messages.', 500);
        }
    }

    /**
     * POST /conversations/{id}/messages
     *
     * Accepts a user message, calls the Anthropic API via ClaudeService,
     * persists both the user and assistant messages, logs cost, updates
     * conversation totals, and returns both messages.
     *
     * On the first turn of a new conversation the parent context (ticket /
     * PROD issue / study ticket) is prepended to the user message so the
     * assistant has full context. Subsequent turns rely on message history.
     *
     * Accepted body params:
     *   content (required) — the user's message text
     *   model   (optional) — override model for this turn
     *
     * On API error the saved user message is returned alongside the error
     * so the chatbox can still display it without crashing.
     */
    public function sendMessage(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id     = (int) ($request->input('id') ?? 0);
        $params = $request->all();

        $content = sanitize_textarea_field((string) ($params['content'] ?? ''));
        $images  = $this->extractImages($params['images'] ?? []);

        if ($content === '' && empty($images)) {
            return Response::validationError(['content' => ['Message content is required.']]);
        }

        try {
            $conversation = AiConversation::with('systemPrompt')->find($id);
            if (!$conversation) {
                return Response::notFound('Conversation not found.');
            }

            // ── Resolve model ──────────────────────────────────────────────
            $requestedModel = sanitize_text_field((string) ($params['model'] ?? ''));
            $model = in_array($requestedModel, self::VALID_MODELS, true)
                ? $requestedModel
                : ($conversation->model ?: 'claude-haiku-4-5-20251001');

            // Persist model change on the conversation if it differs.
            if ($model !== $conversation->model) {
                $conversation->model = $model;
                $conversation->save();
            }

            // ── Resolve system prompt ───────────────────────────────────────
            $prompt = $conversation->systemPrompt;

            // If no system prompt is assigned, auto-resolve by parent_type slug so
            // orphaned conversations still get the correct system prompt.
            if ($prompt === null) {
                $slugMap = [
                    'study_ticket' => 'study-ticket',
                    'prod_issue'   => 'prod-bug-analyst',
                ];
                $slug = $slugMap[$conversation->parent_type] ?? null;
                if ($slug !== null) {
                    $prompt = SystemPrompt::where('slug', $slug)->first();
                }

                // Regular tickets (and any parent_type without a dedicated slug, or
                // whose dedicated prompt was deleted) fall back to the default prompt.
                if ($prompt === null) {
                    $prompt = SystemPrompt::where('is_default', 1)->first();
                }

                // Persist the resolved system prompt on the conversation.
                if ($prompt) {
                    $conversation->system_prompt_id = $prompt->id;
                    $conversation->save();
                }
            }

            $systemPrompt = !empty($prompt?->system_prompt)
                ? (string) $prompt->system_prompt
                : self::DEFAULT_SYSTEM_PROMPT;

            $maxTokens   = (int)   ($prompt?->max_tokens  ?? 2000);
            $temperature = (float) ($prompt?->temperature ?? 0.30);

            // ── Load existing message history ──────────────────────────────
            $history = AiMessage::where('conversation_id', $id)
                ->orderBy('created_at')
                ->orderBy('id')
                ->get(['role', 'content'])
                ->map(fn (AiMessage $m) => ['role' => $m->role, 'content' => $m->content])
                ->all();

            // ── Inject parent context on first turn ────────────────────────
            $isFirstTurn = empty($history);
            $textContent = $content;

            if ($isFirstTurn) {
                $context = $this->buildContext($conversation);
                if ($context !== '') {
                    $textContent = $context . "\n\n---\n\n" . $content;
                }
            }

            // Build the API user content — multi-part array when images present,
            // plain string otherwise (both are accepted by the Anthropic API).
            if (!empty($images)) {
                $contentParts = [];
                foreach ($images as $img) {
                    $contentParts[] = [
                        'type'   => 'image',
                        'source' => [
                            'type'       => 'base64',
                            'media_type' => $img['mime_type'],
                            'data'       => $img['data'],
                        ],
                    ];
                }
                if ($textContent !== '') {
                    $contentParts[] = ['type' => 'text', 'text' => $textContent];
                }
                $userContent = $contentParts;
            } else {
                $userContent = $textContent;
            }

            // ── Save the user message first ────────────────────────────────
            // Store original text only — images are transient and not persisted.
            $userMessage = AiMessage::create([
                'conversation_id' => $id,
                'role'            => 'user',
                'content'         => $content,
                'tokens_in'       => 0,
                'tokens_out'      => 0,
                'cost_usd'        => 0,
                'model'           => $model,
                'rating'          => 0,
            ]);

            // ── Build API messages payload ─────────────────────────────────
            $apiMessages   = $history;
            $apiMessages[] = ['role' => 'user', 'content' => $userContent];

            // ── Call Anthropic API ─────────────────────────────────────────
            try {
                $response = $this->claude->sendMessage(
                    $apiMessages,
                    $model,
                    $systemPrompt,
                    $maxTokens,
                    $temperature
                );
            } catch (\RuntimeException $e) {
                // API key missing or service error.
                // Return the saved user message so the chatbox can still display it.
                $isKeyMissing = str_contains($e->getMessage(), 'API key is not configured');
                return new WP_REST_Response([
                    'success' => false,
                    'data'    => [
                        'user_message'    => $this->formatMessage($userMessage),
                        'api_key_missing' => $isKeyMissing,
                    ],
                    'message' => $e->getMessage(),
                ], $isKeyMissing ? 424 : 502);
            }

            // ── Parse response ─────────────────────────────────────────────
            $assistantContent = (string) ($response['content'][0]['text'] ?? '');
            $usage            = $response['usage'] ?? [];
            $tokensIn         = (int)   ($usage['input_tokens']  ?? 0);
            $tokensOut        = (int)   ($usage['output_tokens'] ?? 0);
            $cost             = $this->claude->calculateCost($model, $usage);

            // ── Save assistant message ─────────────────────────────────────
            $assistantMessage = AiMessage::create([
                'conversation_id' => $id,
                'role'            => 'assistant',
                'content'         => $assistantContent,
                'tokens_in'       => $tokensIn,
                'tokens_out'      => $tokensOut,
                'cost_usd'        => $cost,
                'model'           => $model,
                'rating'          => 0,
            ]);

            // ── Log cost ───────────────────────────────────────────────────
            $feature = $this->resolveFeature((string) $conversation->parent_type);
            $this->claude->logCost($id, $assistantMessage->id, $usage, $model, $feature);

            // ── Update conversation totals ─────────────────────────────────
            $totalTokens        = $tokensIn + $tokensOut;
            $newTotalTokens     = (int) $conversation->total_tokens + $totalTokens;
            $newTotalCostUsd    = (float) $conversation->total_cost_usd + $cost;
            AiConversation::where('id', $id)->increment('total_tokens', $totalTokens);
            AiConversation::where('id', $id)->increment('total_cost_usd', $cost);

            // ── Update system prompt analysis count ─────────────────────────
            if ($prompt?->id) {
                $this->claude->updateSystemPromptStats((int) $prompt->id);
            }

            return Response::success([
                'user_message'      => $this->formatMessage($userMessage),
                'assistant_message' => $this->formatMessage($assistantMessage),
                // Lets the chatbox refresh conversation-level meta (system prompt,
                // model, running token/cost totals) without a full page reload.
                'conversation'      => [
                    'id'                 => $conversation->id,
                    'system_prompt_id'   => $prompt->id   ?? null,
                    'system_prompt_name' => $prompt->name ?? null,
                    'model'              => $model,
                    'total_tokens'       => $newTotalTokens,
                    'total_cost_usd'     => $newTotalCostUsd,
                ],
            ]);

        } catch (\Exception $e) {
            error_log('TicketWise AI ConversationController::sendMessage — ' . $e->getMessage());
            return Response::error('Could not process message.', 500);
        }
    }

    /**
     * PATCH /messages/{id}/rating
     *
     * Updates the thumbs rating on an AI message.
     * Accepted values: 1 (thumbs up), -1 (thumbs down), 0 (reset).
     *
     * When transitioning from unrated (0) to rated, the system prompt's helpfulness
     * score and ratings_count are updated with a running weighted average:
     *   new_score = (old_score × old_count + value) / new_count
     * where value = 100 for thumbs_up, 0 for thumbs_down.
     */
    public function updateRating(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id     = (int) ($request->input('id') ?? 0);
        $params = $request->all();
        $rating = (int) ($params['rating'] ?? 0);

        if (!in_array($rating, [-1, 0, 1], true)) {
            return Response::validationError(['rating' => ['Rating must be 1, 0, or -1.']]);
        }

        try {
            $message = AiMessage::with(['conversation.systemPrompt'])->find($id);
            if (!$message) {
                return Response::notFound('Message not found.');
            }

            $previousRating = (int) ($message->rating ?? 0);
            $message->rating = $rating;
            $message->save();

            // Update system prompt helpfulness only when transitioning from unrated → rated.
            if ($previousRating === 0 && $rating !== 0) {
                $prompt = $message->conversation?->systemPrompt;
                if ($prompt) {
                    $oldCount = (int) ($prompt->ratings_count    ?? 0);
                    $oldScore = (int) ($prompt->helpfulness_score ?? 0);
                    $newCount = $oldCount + 1;
                    $value    = $rating === 1 ? 100 : 0;
                    $newScore = (int) round(($oldScore * $oldCount + $value) / $newCount);
                    $prompt->update([
                        'helpfulness_score' => max(0, min(100, $newScore)),
                        'ratings_count'     => $newCount,
                    ]);
                }
            }

            return Response::success($this->formatMessage($message));
        } catch (\Exception $e) {
            error_log('TicketWise AI ConversationController::updateRating — ' . $e->getMessage());
            return Response::error('Could not update rating.', 500);
        }
    }

    // ── Private helpers ────────────────────────────────────────────────────

    /**
     * Build the context string for the first turn of a conversation.
     * Delegates to ClaudeService based on parent_type.
     * Returns empty string on any error so the conversation still continues.
     */
    private function buildContext(AiConversation $conversation): string
    {
        try {
            return match ($conversation->parent_type) {
                'ticket'       => $this->ticketContext((int) $conversation->parent_id),
                'prod_issue'   => $this->prodContext((int) $conversation->parent_id),
                'study_ticket' => $this->studyContext((int) $conversation->parent_id),
                default        => '',
            };
        } catch (\Exception) {
            return '';
        }
    }

    private function ticketContext(int $id): string
    {
        $ticket = Ticket::find($id);
        return $ticket ? $this->claude->buildTicketContext($ticket) : '';
    }

    private function prodContext(int $id): string
    {
        $issue = ProdIssue::find($id);
        return $issue ? $this->claude->buildProdContext($issue) : '';
    }

    private function studyContext(int $id): string
    {
        $ticket = StudyTicket::find($id);
        return $ticket ? $this->claude->buildStudyContext($ticket) : '';
    }

    /** Map parent_type to a human-readable feature label for tw_api_cost_log. */
    private function resolveFeature(string $parentType): string
    {
        return match ($parentType) {
            'ticket'       => 'ticket_analysis',
            'prod_issue'   => 'prod_analysis',
            'study_ticket' => 'study_analysis',
            default        => 'conversation',
        };
    }

    /**
     * Validate and extract image data from the request `images` param.
     * Only jpeg, png, gif, and webp are accepted; base64 data capped at ~5 MB.
     *
     * @param mixed $raw Raw value from request body.
     * @return array<int, array{mime_type: string, data: string}>
     */
    private function extractImages(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $allowed  = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $maxBytes = 7_000_000; // ~5 MB binary after base64 overhead

        $out = [];
        foreach ($raw as $img) {
            if (!is_array($img)) {
                continue;
            }
            $mimeType = sanitize_text_field((string) ($img['mime_type'] ?? ''));
            $data     = (string) ($img['data'] ?? '');

            if (!in_array($mimeType, $allowed, true)) {
                continue;
            }
            if (empty($data) || strlen($data) > $maxBytes) {
                continue;
            }
            // Verify it is valid base64.
            if (base64_decode($data, true) === false) {
                continue;
            }
            $out[] = ['mime_type' => $mimeType, 'data' => $data];
        }

        return $out;
    }

    private function formatMessage(AiMessage $m): array
    {
        return [
            'id'              => (int)    $m->id,
            'conversation_id' => (int)    $m->conversation_id,
            'role'            => (string) ($m->role       ?? 'user'),
            'content'         => (string) ($m->content    ?? ''),
            'tokens_in'       => (int)    ($m->tokens_in  ?? 0),
            'tokens_out'      => (int)    ($m->tokens_out ?? 0),
            'cost_usd'        => round((float) ($m->cost_usd ?? 0.0), 6),
            'model'           => (string) ($m->model      ?? ''),
            'rating'          => (int)    ($m->rating     ?? 0),
            'created_at'      => (string) ($m->created_at ?? ''),
            'updated_at'      => (string) ($m->updated_at ?? ''),
        ];
    }
}
