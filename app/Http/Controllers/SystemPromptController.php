<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Http\Controllers;

if (!defined('ABSPATH')) {
    exit;
}

use TicketWiseAI\App\Models\SystemPrompt;
use WP_REST_Response;
use TicketWiseAI\Framework\Http\Controller;
use TicketWiseAI\Framework\Http\Request;
use TicketWiseAI\Framework\Http\Response;

/**
 * Handles CRUD for /system-prompts.
 *
 * Security rules (security.md §1, §3):
 *   - current_user_can('manage_options') checked on every method.
 *   - All input sanitized through dedicated helpers before any DB write.
 *   - analyses_count, helpfulness_score, ratings_count are read-only — never writable via API.
 *   - is_qa_prompt is never writable via API — set only via seeder.
 */
class SystemPromptController extends Controller
{
    private const VALID_MODELS = [
        'claude-haiku-4-5-20251001',
        'claude-sonnet-4-20250514',
        'claude-opus-4-8',
    ];

    public function __construct(Request $request)
    {
        parent::__construct($request);
    }

    /**
     * GET /system-prompts
     *
     * Returns all system prompts ordered by id ascending.
     * Includes full system_prompt so the prompt editor panel can populate without a second request.
     */
    public function index(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        try {
            $prompts = SystemPrompt::orderBy('id')
                ->get()
                ->map(fn (SystemPrompt $prompt): array => $this->formatSystemPrompt($prompt))
                ->values()
                ->all();

            return Response::success($prompts);
        } catch (\Exception $e) {
            error_log('TicketWise AI SystemPromptController::index — ' . $e->getMessage());
            return Response::error('Could not load system prompts.', 500);
        }
    }

    /**
     * GET /system-prompts/{id}
     *
     * Returns a single system prompt by ID.
     */
    public function show(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id = (int) ($request->input('id') ?? 0);

        try {
            $prompt = SystemPrompt::find($id);
            if (!$prompt) {
                return Response::notFound('System prompt not found.');
            }

            return Response::success($this->formatSystemPrompt($prompt));
        } catch (\Exception $e) {
            error_log('TicketWise AI SystemPromptController::show — ' . $e->getMessage());
            return Response::error('Could not load system prompt.', 500);
        }
    }

    /**
     * POST /system-prompts
     *
     * Creates a new system prompt. Accepts: name, icon, description, system_prompt,
     * model, temperature, max_tokens, trigger_keywords, is_default.
     *
     * is_qa_prompt is always 0 on creation — only set by the seeder.
     * If is_default = 1, the previous default system prompt is unset.
     */
    public function store(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $params = $request->all();

        $name = sanitize_text_field((string) ($params['name'] ?? ''));
        if ($name === '') {
            return Response::validationError(['name' => ['Name is required.']]);
        }

        try {
            $isDefault = $this->sanitizeBool((string) ($params['is_default'] ?? '0'));

            if ($isDefault) {
                SystemPrompt::where('is_default', 1)->update(['is_default' => 0]);
            }

            $prompt = SystemPrompt::create([
                'name'             => $name,
                'slug'             => $this->makeUniqueSlug($name),
                'icon'             => mb_substr(sanitize_text_field((string) ($params['icon'] ?? '🤖')), 0, 10),
                'description'      => sanitize_textarea_field((string) ($params['description'] ?? '')),
                'system_prompt'    => sanitize_textarea_field((string) ($params['system_prompt'] ?? '')),
                'model'            => $this->sanitizeModel((string) ($params['model'] ?? '')),
                'temperature'      => $this->sanitizeTemperature((string) ($params['temperature'] ?? '0.30')),
                'max_tokens'       => $this->sanitizeMaxTokens((string) ($params['max_tokens'] ?? '2000')),
                'trigger_keywords' => sanitize_text_field((string) ($params['trigger_keywords'] ?? '')),
                'is_default'       => $isDefault,
                'is_qa_prompt'     => 0,
            ]);

            return Response::success($this->formatSystemPrompt($prompt), 'System prompt created.', 201);
        } catch (\Exception $e) {
            error_log('TicketWise AI SystemPromptController::store — ' . $e->getMessage());
            return Response::error('Could not create system prompt.', 500);
        }
    }

    /**
     * PUT /system-prompts/{id}
     *
     * Partial update — only fields present in the request body are changed.
     * is_qa_prompt and stats fields (analyses_count, helpfulness_score, ratings_count)
     * are always ignored even if submitted.
     *
     * If is_default = 1, the previous default system prompt is unset first.
     * system_prompt-only saves (from the prompt editor panel) are supported:
     * submit just { system_prompt: "..." } to update only the prompt.
     */
    public function update(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id     = (int) ($request->input('id') ?? 0);
        $params = $request->all();

        try {
            $prompt = SystemPrompt::find($id);
            if (!$prompt) {
                return Response::notFound('System prompt not found.');
            }

            $data = [];

            if (isset($params['name'])) {
                $name = sanitize_text_field((string) $params['name']);
                if ($name === '') {
                    return Response::validationError(['name' => ['Name is required.']]);
                }
                $data['name'] = $name;
            }

            if (isset($params['icon'])) {
                $data['icon'] = mb_substr(sanitize_text_field((string) $params['icon']), 0, 10);
            }

            if (isset($params['description'])) {
                $data['description'] = sanitize_textarea_field((string) $params['description']);
            }

            if (isset($params['system_prompt'])) {
                $data['system_prompt'] = sanitize_textarea_field((string) $params['system_prompt']);
            }

            if (isset($params['model'])) {
                $data['model'] = $this->sanitizeModel((string) $params['model']);
            }

            if (isset($params['temperature'])) {
                $data['temperature'] = $this->sanitizeTemperature((string) $params['temperature']);
            }

            if (isset($params['max_tokens'])) {
                $data['max_tokens'] = $this->sanitizeMaxTokens((string) $params['max_tokens']);
            }

            if (isset($params['trigger_keywords'])) {
                $data['trigger_keywords'] = sanitize_text_field((string) $params['trigger_keywords']);
            }

            if (isset($params['is_default'])) {
                $isDefault = $this->sanitizeBool((string) $params['is_default']);
                if ($isDefault) {
                    SystemPrompt::where('is_default', 1)
                        ->where('id', '!=', $id)
                        ->update(['is_default' => 0]);
                }
                $data['is_default'] = $isDefault;
            }

            if (!empty($data)) {
                $prompt->fill($data)->save();
            }

            return Response::success($this->formatSystemPrompt($prompt->fresh()), 'System prompt updated.');
        } catch (\Exception $e) {
            error_log('TicketWise AI SystemPromptController::update — ' . $e->getMessage());
            return Response::error('Could not update system prompt.', 500);
        }
    }

    /**
     * DELETE /system-prompts/{id}
     *
     * Deletes a system prompt. The seeded default system prompts can be deleted if the user
     * chooses — there is no protection on deletion.
     */
    public function destroy(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id = (int) ($request->input('id') ?? 0);

        try {
            $prompt = SystemPrompt::find($id);
            if (!$prompt) {
                return Response::notFound('System prompt not found.');
            }

            $prompt->delete();

            return Response::success(null, 'System prompt deleted.');
        } catch (\Exception $e) {
            error_log('TicketWise AI SystemPromptController::destroy — ' . $e->getMessage());
            return Response::error('Could not delete system prompt.', 500);
        }
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    private function formatSystemPrompt(SystemPrompt $prompt): array
    {
        return [
            'id'               => (int)    $prompt->id,
            'name'             => (string) ($prompt->name             ?? ''),
            'slug'             => (string) ($prompt->slug             ?? ''),
            'icon'             => (string) ($prompt->icon             ?? '🤖'),
            'description'      => (string) ($prompt->description      ?? ''),
            'system_prompt'    => (string) ($prompt->system_prompt    ?? ''),
            'model'            => (string) ($prompt->model            ?? 'claude-haiku-4-5-20251001'),
            'temperature'      => (float)  ($prompt->temperature      ?? 0.30),
            'max_tokens'       => (int)    ($prompt->max_tokens       ?? 2000),
            'trigger_keywords' => (string) ($prompt->trigger_keywords ?? ''),
            'is_default'       => (bool)   $prompt->is_default,
            'is_qa_prompt'     => (bool)   $prompt->is_qa_prompt,
            'analyses_count'   => (int)    ($prompt->analyses_count   ?? 0),
            'helpfulness_score'=> (int)    ($prompt->helpfulness_score ?? 0),
            'ratings_count'    => (int)    ($prompt->ratings_count    ?? 0),
            'created_at'       => (string) ($prompt->created_at       ?? ''),
            'updated_at'       => (string) ($prompt->updated_at       ?? ''),
        ];
    }

    /** Generate a unique slug from a name, appending -N if the base slug already exists. */
    private function makeUniqueSlug(string $name): string
    {
        $base = sanitize_title($name);
        $slug = $base;
        $i    = 1;

        while (SystemPrompt::where('slug', $slug)->exists()) {
            $slug = $base . '-' . $i;
            $i++;
        }

        return $slug;
    }

    private function sanitizeModel(string $model): string
    {
        return in_array($model, self::VALID_MODELS, true) ? $model : 'claude-haiku-4-5-20251001';
    }

    private function sanitizeTemperature(string $value): float
    {
        return round(min(1.0, max(0.0, (float) $value)), 2);
    }

    /** Clamps max_tokens between 100 and 8192 to prevent absurdly large or zero values. */
    private function sanitizeMaxTokens(string $value): int
    {
        return min(8192, max(100, (int) $value));
    }

    private function sanitizeBool(string $value): int
    {
        return in_array($value, ['1', 'true'], true) ? 1 : 0;
    }
}
