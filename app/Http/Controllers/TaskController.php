<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Http\Controllers;

if (!defined('ABSPATH')) {
    exit;
}

use TicketWiseAI\App\Models\Task;
use TicketWiseAI\App\Models\TaskProject;
use WP_REST_Response;
use TicketWiseAI\Framework\Http\Controller;
use TicketWiseAI\Framework\Http\Request;
use TicketWiseAI\Framework\Http\Response;

class TaskController extends Controller
{
    private const VALID_PRIORITIES = ['Low', 'Medium', 'High', 'Urgent'];
    private const VALID_STATUSES   = ['Todo', 'In Progress', 'Done'];

    public function __construct(Request $request)
    {
        parent::__construct($request);
    }

    /**
     * GET /tasks?project_id={id}
     *
     * Returns all tasks for a project (optionally filtered by search, status, due_date).
     */
    public function index(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $projectId = (int) ($request->input('project_id') ?? 0);
        $search    = sanitize_text_field((string) ($request->input('search')   ?? ''));
        $status    = sanitize_text_field((string) ($request->input('status')   ?? ''));
        $dueDate   = sanitize_text_field((string) ($request->input('due_date') ?? ''));

        try {
            $query = Task::withCount('comments');

            if ($projectId > 0) {
                $query->where('project_id', $projectId);
            }

            if ($search !== '') {
                $query->where('name', 'LIKE', '%' . $search . '%');
            }

            if ($status !== '' && in_array($status, self::VALID_STATUSES, true)) {
                $query->where('status', $status);
            }

            if ($dueDate !== '') {
                $query->whereDate('due_date', $dueDate);
            }

            $tasks = $query
                ->orderBy('sort_order')
                ->orderByDesc('created_at')
                ->get()
                ->map(fn (Task $t) => $this->fmt($t))
                ->values()
                ->all();

            return Response::success(['tasks' => $tasks]);
        } catch (\Exception $e) {
            error_log('TicketWise AI TaskController::index — ' . $e->getMessage());
            return Response::error('Could not load tasks.', 500);
        }
    }

    /**
     * POST /tasks
     *
     * Required: project_id, name
     * Optional: description, priority (default: Medium), due_date
     */
    public function store(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $params    = $request->all();
        $name      = sanitize_text_field((string) ($params['name']       ?? ''));
        $projectId = (int) ($params['project_id'] ?? 0);

        if ($name === '') {
            return Response::validationError(['name' => ['Task name is required.']]);
        }

        if ($projectId <= 0 || !TaskProject::find($projectId)) {
            return Response::validationError(['project_id' => ['A valid project is required.']]);
        }

        $priority = in_array($params['priority'] ?? '', self::VALID_PRIORITIES, true)
            ? $params['priority']
            : 'Medium';

        $dueDate  = sanitize_text_field((string) ($params['due_date'] ?? ''));
        $subtasks = $this->parseSubtasks($params['subtasks'] ?? null);

        try {
            $task = Task::create([
                'project_id'   => $projectId,
                'name'         => mb_substr($name, 0, 500),
                'description'  => sanitize_textarea_field((string) ($params['description'] ?? '')),
                'priority'     => $priority,
                'status'       => 'Todo',
                'due_date'     => $dueDate !== '' ? $dueDate : null,
                'completed_at' => null,
                'sort_order'   => 0,
                'subtasks'     => $subtasks,
            ]);

            return Response::success($this->fmt($task), 'Task created.', 201);
        } catch (\Exception $e) {
            error_log('TicketWise AI TaskController::store — ' . $e->getMessage());
            return Response::error('Could not create task.', 500);
        }
    }

    /**
     * PUT /tasks/{id}
     *
     * Partial update — only fields present in the request body are changed.
     * Status toggle: when status → Done, sets completed_at; when status ← Done, clears it.
     */
    public function update(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id     = (int) ($request->input('id') ?? 0);
        $params = $request->all();

        try {
            $task = Task::find($id);
            if (!$task) {
                return Response::notFound('Task not found.');
            }

            $data = [];

            if (isset($params['name'])) {
                $name = sanitize_text_field((string) $params['name']);
                if ($name === '') {
                    return Response::validationError(['name' => ['Task name is required.']]);
                }
                $data['name'] = mb_substr($name, 0, 500);
            }

            if (isset($params['description'])) {
                $data['description'] = sanitize_textarea_field((string) $params['description']);
            }

            if (isset($params['priority']) && in_array($params['priority'], self::VALID_PRIORITIES, true)) {
                $data['priority'] = $params['priority'];
            }

            if (array_key_exists('due_date', $params)) {
                $due = sanitize_text_field((string) $params['due_date']);
                $data['due_date'] = $due !== '' ? $due : null;
            }

            if (isset($params['status']) && in_array($params['status'], self::VALID_STATUSES, true)) {
                $data['status'] = $params['status'];
                if ($params['status'] === 'Done' && $task->status !== 'Done') {
                    $data['completed_at'] = current_time('mysql');
                } elseif ($params['status'] !== 'Done') {
                    $data['completed_at'] = null;
                }
            }

            if (array_key_exists('subtasks', $params)) {
                $data['subtasks'] = $this->parseSubtasks($params['subtasks']);
            }

            if (!empty($data)) {
                $task->fill($data)->save();
            }

            return Response::success($this->fmt($task->fresh()), 'Task updated.');
        } catch (\Exception $e) {
            error_log('TicketWise AI TaskController::update — ' . $e->getMessage());
            return Response::error('Could not update task.', 500);
        }
    }

    /**
     * DELETE /tasks/{id}
     */
    public function destroy(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id = (int) ($request->input('id') ?? 0);

        try {
            $task = Task::find($id);
            if (!$task) {
                return Response::notFound('Task not found.');
            }

            $task->delete();

            return Response::success(null, 'Task deleted.');
        } catch (\Exception $e) {
            error_log('TicketWise AI TaskController::destroy — ' . $e->getMessage());
            return Response::error('Could not delete task.', 500);
        }
    }

    // ── Private helpers ────────────────────────────────────────────────────────

    private function fmt(Task $t): array
    {
        return [
            'id'             => (int)    $t->id,
            'project_id'     => (int)    $t->project_id,
            'name'           => (string) ($t->name         ?? ''),
            'description'    => (string) ($t->description  ?? ''),
            'priority'       => (string) ($t->priority     ?? 'Medium'),
            'status'         => (string) ($t->status       ?? 'Todo'),
            'due_date'       => $t->due_date     ? (string) $t->due_date     : null,
            'completed_at'   => $t->completed_at ? (string) $t->completed_at : null,
            'sort_order'     => (int)    ($t->sort_order   ?? 0),
            'subtasks'       => is_array($t->subtasks) ? $t->subtasks : [],
            'comments_count' => (int)    ($t->comments_count ?? 0),
            'created_at'     => (string) ($t->created_at   ?? ''),
            'updated_at'     => (string) ($t->updated_at   ?? ''),
        ];
    }

    private function parseSubtasks(mixed $raw): array
    {
        if (is_array($raw)) {
            return array_values(array_filter(array_map('sanitize_text_field', $raw)));
        }
        if (is_string($raw) && $raw !== '') {
            return array_values(array_filter(array_map(
                'sanitize_text_field',
                explode("\n", $raw)
            ), fn(string $s) => $s !== ''));
        }
        return [];
    }
}
