<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Services;

if (!defined('ABSPATH')) {
    exit;
}

use TicketWiseAI\App\Models\SystemPrompt;
use TicketWiseAI\App\Models\ApiCostLog;
use TicketWiseAI\App\Models\KbArticle;
use TicketWiseAI\App\Models\Ticket;
use TicketWiseAI\App\Models\TicketLog;
use TicketWiseAI\App\Models\ProdIssue;
use TicketWiseAI\App\Models\StudyTicket;
use RuntimeException;

/**
 * All Anthropic Claude API calls live here — nowhere else in the plugin.
 *
 * sendMessage() is the only method that calls the API. After every response,
 * callers must: save the AiMessage, call logCost(), and update conversation
 * totals — see the "After every Anthropic API response" block in CLAUDE.md.
 */
class ClaudeService
{
    private const API_URL = 'https://api.anthropic.com/v1/messages';

    /**
     * Per-million-token pricing by model family prefix.
     * Matched via str_contains() so full versioned IDs work:
     *   e.g. 'claude-haiku-4-5-20251001' matches 'claude-haiku-4-5'.
     * Cache write = 1.25× input price; cache read = 0.10× input price.
     */
    private const MODEL_PRICING = [
        'claude-haiku-4-5'  => ['input' => 0.80,  'output' => 4.00],
        'claude-haiku-4'    => ['input' => 0.80,  'output' => 4.00],
        'claude-sonnet-4'   => ['input' => 3.00,  'output' => 15.00],
        'claude-opus-4'     => ['input' => 15.00, 'output' => 75.00],
    ];

    public function __construct(private readonly SettingsService $settings) {}

    // ── Public API ───────────────────────────────────────────────────────────

    /**
     * Send a chat message to the Anthropic API and return the parsed response.
     *
     * This method is a pure API call — it does NOT persist anything. After
     * calling this, callers must save the AiMessage, call logCost(), and
     * update conversation totals (total_tokens + total_cost_usd).
     *
     * @param array  $messages     Anthropic messages array: [['role' => 'user', 'content' => '...'], ...]
     * @param string $model        Full model ID, e.g. 'claude-haiku-4-5-20251001'.
     * @param string $systemPrompt Agent system prompt text.
     * @param int    $maxTokens    Maximum output tokens. Default 2000.
     * @param float  $temperature  Sampling temperature 0.0–1.0. Default 0.3.
     *
     * @return array Parsed Anthropic response body.
     * @throws RuntimeException on API failure — safe message, no key leakage.
     */
    public function sendMessage(
        array  $messages,
        string $model,
        string $systemPrompt,
        int    $maxTokens   = 2000,
        float  $temperature = 0.3
    ): array {
        $apiKey = $this->settings->get('anthropic_api_key', '');

        if (empty($apiKey)) {
            throw new RuntimeException('Anthropic API key is not configured. Please add it in Settings.');
        }

        $cachingEnabled = $this->settings->get('prompt_caching_enabled', '0') === '1';

        $headers = [
            'x-api-key'         => $apiKey,
            'anthropic-version' => '2023-06-01',
            'content-type'      => 'application/json',
        ];

        if ($cachingEnabled) {
            $headers['anthropic-beta'] = 'prompt-caching-2024-07-31';
        }

        // System prompt: plain string normally; structured block with cache_control when caching enabled.
        $system = $cachingEnabled
            ? [['type' => 'text', 'text' => $systemPrompt, 'cache_control' => ['type' => 'ephemeral']]]
            : $systemPrompt;

        $body = [
            'model'       => $model,
            'max_tokens'  => $maxTokens,
            'temperature' => $temperature,
            'system'      => $system,
            'messages'    => $messages,
        ];

        $response = wp_remote_post(self::API_URL, [
            'headers' => $headers,
            'body'    => wp_json_encode($body),
            'timeout' => 90,
        ]);

        // Network / transport failure — log safe details only, never the key.
        if (is_wp_error($response)) {
            error_log('TicketWise AI: Anthropic connection error — ' . $response->get_error_message());
            throw new RuntimeException('Could not reach the AI service. Check your internet connection and try again.');
        }

        $statusCode = (int) wp_remote_retrieve_response_code($response);
        $parsed     = json_decode(wp_remote_retrieve_body($response), true) ?? [];

        if ($statusCode !== 200) {
            $errType = $parsed['error']['type']    ?? 'unknown';
            $errMsg  = $parsed['error']['message'] ?? 'Unexpected API error';
            error_log("TicketWise AI: Anthropic API [{$statusCode}] {$errType} — {$errMsg}");
            throw new RuntimeException('AI service returned an error. Please try again or check your API key in Settings.');
        }

        return $parsed;
    }

    /**
     * Build a context string for a Ticket Analysis conversation.
     *
     * Injects: ticket metadata, similar resolved tickets (same category),
     * and relevant KB articles. Customer email is masked per security.md §8.
     */
    public function buildTicketContext(Ticket $ticket): string
    {
        // Mask customer email — never send real addresses to Anthropic.
        $maskedEmail = !empty($ticket->customer_email)
            ? preg_replace('/[^@]+@/', '[masked]@', $ticket->customer_email)
            : '[no email]';

        $lines = [
            'TICKET CONTEXT',
            '==============',
            "Ticket ID:        #{$ticket->freescout_id}",
            "Title:            {$ticket->title}",
            "Customer:         {$ticket->customer_name} <{$maskedEmail}>",
            "Category:         {$ticket->category}",
            "Priority:         {$ticket->priority}",
            "Status:           {$ticket->status}",
            "Replies so far:   {$ticket->replies_count}",
            "First response:   {$ticket->first_response_minutes} minutes",
        ];

        if (!empty($ticket->freescout_url)) {
            $lines[] = "FreeScout URL:    {$ticket->freescout_url}";
        }

        // Similar resolved tickets from tw_ticket_log (same category, latest 3).
        $similar = TicketLog::where('category', $ticket->category)
            ->orderByDesc('closed_date')
            ->limit(3)
            ->get(['freescout_id', 'title', 'portfolio_note', 'ai_summary']);

        if ($similar->isNotEmpty()) {
            $lines[] = '';
            $lines[] = 'SIMILAR RESOLVED TICKETS (same category)';
            $lines[] = '========================================';
            foreach ($similar as $s) {
                $lines[] = "- #{$s->freescout_id}: {$s->title}";
                if (!empty($s->portfolio_note)) {
                    $lines[] = "  Resolution: {$s->portfolio_note}";
                }
                if (!empty($s->ai_summary)) {
                    $lines[] = "  AI summary: {$s->ai_summary}";
                }
            }
        }

        // Relevant KB articles (matched by category, latest crawled first, max 3).
        $articles = KbArticle::where('category', 'like', '%' . $ticket->category . '%')
            ->orderByDesc('last_crawled_at')
            ->limit(3)
            ->get(['title', 'url', 'content']);

        if ($articles->isNotEmpty()) {
            $lines[] = '';
            $lines[] = 'RELEVANT KB ARTICLES';
            $lines[] = '====================';
            foreach ($articles as $a) {
                $lines[] = "- {$a->title}";
                $lines[] = "  URL: {$a->url}";
                if (!empty($a->content)) {
                    $snippet = mb_substr(strip_tags((string) $a->content), 0, 300);
                    if ($snippet !== '') {
                        $lines[] = "  Excerpt: {$snippet}...";
                    }
                }
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Build a context string for a PROD Issues conversation.
     */
    public function buildProdContext(ProdIssue $issue): string
    {
        $lines = [
            'PROD ISSUE CONTEXT',
            '==================',
            "Title:          {$issue->title}",
            "Jira ID:        {$issue->jira_id}",
            "Severity:       {$issue->severity}",
            "Status:         {$issue->status}",
            "Component:      {$issue->component}",
            "Affects:        {$issue->affects_version}",
            "Workaround:     " . ($issue->workaround ?: 'None yet'),
            "Fix target:     " . ($issue->fix_target  ?: 'TBD'),
        ];

        if (!empty($issue->jira_url)) {
            $lines[] = "Jira URL:       {$issue->jira_url}";
        }

        if (!empty($issue->my_notes)) {
            $lines[] = '';
            $lines[] = 'INVESTIGATION NOTES';
            $lines[] = '-------------------';
            $lines[] = $issue->my_notes;
        }

        if (!empty($issue->freescout_ids)) {
            $lines[] = '';
            $lines[] = "Affected FreeScout tickets: {$issue->freescout_ids}";
        }

        return implode("\n", $lines);
    }

    /**
     * Build a context string for a Study Ticket conversation.
     */
    public function buildStudyContext(StudyTicket $ticket): string
    {
        $lines = [
            'STUDY TICKET CONTEXT',
            '====================',
            "Ticket ID:  #{$ticket->freescout_id}",
            "Title:      {$ticket->title}",
            "Category:   {$ticket->category}",
        ];

        if (!empty($ticket->why_study)) {
            $lines[] = '';
            $lines[] = 'WHY STUDYING THIS TICKET';
            $lines[] = '------------------------';
            $lines[] = $ticket->why_study;
        }

        if (!empty($ticket->key_lesson)) {
            $lines[] = '';
            $lines[] = 'KEY LESSON LEARNED';
            $lines[] = '------------------';
            $lines[] = $ticket->key_lesson;
        }

        if (!empty($ticket->tags)) {
            $lines[] = '';
            $lines[] = "Tags: {$ticket->tags}";
        }

        if (!empty($ticket->freescout_url)) {
            $lines[] = "FreeScout URL: {$ticket->freescout_url}";
        }

        return implode("\n", $lines);
    }

    /**
     * Build a QA review prompt for a TicketLog entry.
     *
     * Includes the full conversation thread and instructs Claude to return
     * a structured JSON object with 5 scores + 4 coaching sections.
     */
    public function buildQaContext(TicketLog $ticket): string
    {
        $maskedEmail = !empty($ticket->customer_email)
            ? preg_replace('/[^@]+@/', '[masked]@', $ticket->customer_email)
            : '[no email]';

        $lines = [
            'QA REVIEW REQUEST',
            '=================',
            "Ticket ID:  #{$ticket->freescout_id}",
            "Title:      {$ticket->title}",
            "Customer:   {$ticket->customer_name} <{$maskedEmail}>",
            "Category:   {$ticket->category}",
            "Status:     {$ticket->status}",
            "Replies:    {$ticket->replies_count}",
            "Closed:     {$ticket->closed_date}",
            '',
            'CONVERSATION THREAD',
            '===================',
        ];

        $messages = $ticket->messages ?? collect();
        foreach ($messages as $msg) {
            $role = ($msg->sender_role === 'agent') ? 'AGENT (Rezwan)' : 'CUSTOMER';
            $time = !empty($msg->sent_at) ? " [{$msg->sent_at}]" : '';
            $lines[] = "--- {$role}{$time} ---";
            $lines[] = (string) ($msg->body ?? '');
            $lines[] = '';
        }

        $lines[] = 'SCORING INSTRUCTIONS';
        $lines[] = '====================';
        $lines[] = 'Evaluate the conversation above. Return ONLY a single valid JSON object.';
        $lines[] = 'No markdown fences, no preamble, no explanation. Start with { and end with }.';
        $lines[] = 'Use EXACTLY these field names — no other field names are accepted:';
        $lines[] = '';
        $lines[] = '{';
        $lines[] = '  "score_tone": 85,';
        $lines[] = '  "score_completeness": 70,';
        $lines[] = '  "score_speed": 75,';
        $lines[] = '  "score_kb_usage": 60,';
        $lines[] = '  "score_efficiency": 80,';
        $lines[] = '  "verdict": "2-3 sentence overall QA assessment of this ticket.",';
        $lines[] = '  "what_well": "What the agent did well — concrete examples from this ticket.",';
        $lines[] = '  "mistake": "What the agent got wrong or missed — specific failures.",';
        $lines[] = '  "improve": "Specific improvement actions for next time — actionable steps.",';
        $lines[] = '  "how_handle": "Step-by-step guide for handling similar tickets in the future."';
        $lines[] = '}';
        $lines[] = '';
        $lines[] = 'Scoring criteria (0-100 integers):';
        $lines[] = '  score_tone:         professionalism, empathy, clarity of writing';
        $lines[] = '  score_completeness: issue fully addressed and resolved';
        $lines[] = '  score_speed:        timely, efficient response cadence';
        $lines[] = '  score_kb_usage:     appropriate use of KB / documentation';
        $lines[] = '  score_efficiency:   concise replies, minimal back-and-forth';
        $lines[] = '';
        $lines[] = 'CRITICAL: Do NOT use coaching_notes, coaching, or any other field names.';
        $lines[] = 'The JSON must contain exactly those 10 fields and nothing else.';

        return implode("\n", $lines);
    }

    /**
     * Write one row to tw_api_cost_log for a completed API call.
     *
     * Call this after every sendMessage() response — one row per API call.
     *
     * @param int    $conversationId The tw_ai_conversations.id this call belongs to.
     * @param int    $messageId      The tw_ai_messages.id of the saved assistant message.
     * @param array  $usage          Anthropic usage object from the response.
     * @param string $model          Full model ID used for the call.
     * @param string $feature        Feature label, e.g. 'ticket_analysis', 'qa_review'.
     */
    public function logCost(
        int    $conversationId,
        int    $messageId,
        array  $usage,
        string $model,
        string $feature
    ): void {
        ApiCostLog::create([
            'conversation_id' => $conversationId,
            'message_id'      => $messageId,
            'model'           => $model,
            'tokens_in'       => (int) ($usage['input_tokens']  ?? 0),
            'tokens_out'      => (int) ($usage['output_tokens'] ?? 0),
            'cost_usd'        => $this->calculateCost($model, $usage),
            'feature'         => $feature,
            'logged_at'       => gmdate('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Increment tw_system_prompts.analyses_count for the given system prompt.
     * Call once per completed AI analysis.
     */
    public function updateSystemPromptStats(int $agentId): void
    {
        SystemPrompt::where('id', $agentId)->increment('analyses_count');
    }

    /**
     * Calculate the USD cost of one API call.
     *
     * Handles prompt caching token types:
     *   cache_creation_input_tokens = 1.25× input price (cache write)
     *   cache_read_input_tokens     = 0.10× input price (cache hit — 90% discount)
     *
     * @param string $model Full or partial model ID.
     * @param array  $usage Anthropic usage object from the API response.
     *
     * @return float Cost rounded to 6 decimal places (matches DECIMAL(10,6) column).
     */
    public function calculateCost(string $model, array $usage): float
    {
        $price = $this->resolveModelPrice($model);

        $inputTokens      = (int) ($usage['input_tokens']                ?? 0);
        $outputTokens     = (int) ($usage['output_tokens']               ?? 0);
        $cacheWriteTokens = (int) ($usage['cache_creation_input_tokens'] ?? 0);
        $cacheReadTokens  = (int) ($usage['cache_read_input_tokens']     ?? 0);

        // Regular input = total input minus any cache-specific tokens.
        $regularInput = max(0, $inputTokens - $cacheWriteTokens - $cacheReadTokens);

        $cost =
            ($regularInput      / 1_000_000) * $price['input']          +
            ($cacheWriteTokens  / 1_000_000) * $price['input']  * 1.25  +
            ($cacheReadTokens   / 1_000_000) * $price['input']  * 0.10  +
            ($outputTokens      / 1_000_000) * $price['output'];

        return round($cost, 6);
    }

    // ── Private helpers ──────────────────────────────────────────────────────

    /**
     * Resolve the pricing array for a given model ID using prefix matching.
     * Falls back to Sonnet pricing for unknown models.
     */
    private function resolveModelPrice(string $model): array
    {
        foreach (self::MODEL_PRICING as $family => $price) {
            if (str_contains($model, $family)) {
                return $price;
            }
        }

        // Unknown model — log once and fall back to Sonnet pricing.
        error_log("TicketWise AI: unknown model '{$model}' for cost calculation; using Sonnet pricing.");

        return self::MODEL_PRICING['claude-sonnet-4'];
    }
}
