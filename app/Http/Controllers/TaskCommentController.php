<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Http\Controllers;

if (!defined('ABSPATH')) {
    exit;
}

use TicketWiseAI\App\Models\Task;
use TicketWiseAI\App\Models\TaskComment;
use WP_REST_Response;
use TicketWiseAI\Framework\Http\Controller;
use TicketWiseAI\Framework\Http\Request;
use TicketWiseAI\Framework\Http\Response;

class TaskCommentController extends Controller
{
    public function __construct(Request $request)
    {
        parent::__construct($request);
    }

    /**
     * GET /tasks/{id}/comments
     *
     * Returns all comments for a task, ordered oldest first.
     */
    public function index(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $taskId = (int) ($request->input('id') ?? 0);

        try {
            $task = Task::find($taskId);
            if (!$task) {
                return Response::notFound('Task not found.');
            }

            $comments = TaskComment::where('task_id', $taskId)
                ->orderBy('created_at')
                ->get()
                ->map(fn (TaskComment $c) => $this->fmt($c))
                ->values()
                ->all();

            return Response::success(['comments' => $comments]);
        } catch (\Exception $e) {
            error_log('TicketWise AI TaskCommentController::index — ' . $e->getMessage());
            return Response::error('Could not load comments.', 500);
        }
    }

    /**
     * POST /tasks/{id}/comments
     *
     * Required: content
     */
    public function store(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $taskId  = (int) ($request->input('id') ?? 0);
        $params  = $request->all();
        $content = sanitize_textarea_field((string) ($params['content'] ?? ''));

        if ($content === '') {
            return Response::validationError(['content' => ['Comment content is required.']]);
        }

        try {
            $task = Task::find($taskId);
            if (!$task) {
                return Response::notFound('Task not found.');
            }

            $comment = TaskComment::create([
                'task_id' => $taskId,
                'author'  => 'Rezwan',
                'content' => $content,
            ]);

            return Response::success($this->fmt($comment), 'Comment added.', 201);
        } catch (\Exception $e) {
            error_log('TicketWise AI TaskCommentController::store — ' . $e->getMessage());
            return Response::error('Could not add comment.', 500);
        }
    }

    // ── Private helpers ────────────────────────────────────────────────────────

    private function fmt(TaskComment $c): array
    {
        return [
            'id'         => (int)    $c->id,
            'task_id'    => (int)    $c->task_id,
            'author'     => (string) ($c->author  ?? 'Rezwan'),
            'content'    => (string) ($c->content ?? ''),
            'created_at' => (string) ($c->created_at ?? ''),
            'updated_at' => (string) ($c->updated_at ?? ''),
        ];
    }
}
