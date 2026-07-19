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

class TaskProjectController extends Controller
{
    public function __construct(Request $request)
    {
        parent::__construct($request);
    }

    /**
     * GET /task-projects
     *
     * Returns all projects ordered by sort_order then created_at,
     * each with a tasks_count attached.
     */
    public function index(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        try {
            $projects = TaskProject::withCount('tasks')
                ->orderBy('sort_order')
                ->orderBy('created_at')
                ->get()
                ->map(fn (TaskProject $p) => $this->fmt($p))
                ->values()
                ->all();

            return Response::success(['projects' => $projects]);
        } catch (\Exception $e) {
            error_log('TicketWise AI TaskProjectController::index — ' . $e->getMessage());
            return Response::error('Could not load projects.', 500);
        }
    }

    /**
     * POST /task-projects
     *
     * Required: name
     * Optional: description
     */
    public function store(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $params = $request->all();
        $name   = sanitize_text_field((string) ($params['name'] ?? ''));

        if ($name === '') {
            return Response::validationError(['name' => ['Project name is required.']]);
        }

        try {
            $p = TaskProject::create([
                'name'        => mb_substr($name, 0, 200),
                'description' => sanitize_textarea_field((string) ($params['description'] ?? '')),
                'sort_order'  => 0,
            ]);

            $data             = $this->fmt($p);
            $data['tasks_count'] = 0;

            return Response::success($data, 'Project created.', 201);
        } catch (\Exception $e) {
            error_log('TicketWise AI TaskProjectController::store — ' . $e->getMessage());
            return Response::error('Could not create project.', 500);
        }
    }

    /**
     * DELETE /task-projects/{id}
     *
     * Deletes project and all its tasks (cascade in PHP since no FK cascade).
     */
    public function destroy(Request $request): WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id = (int) ($request->input('id') ?? 0);

        try {
            $p = TaskProject::find($id);
            if (!$p) {
                return Response::notFound('Project not found.');
            }

            Task::where('project_id', $id)->delete();
            $p->delete();

            return Response::success(null, 'Project deleted.');
        } catch (\Exception $e) {
            error_log('TicketWise AI TaskProjectController::destroy — ' . $e->getMessage());
            return Response::error('Could not delete project.', 500);
        }
    }

    // ── Private helpers ────────────────────────────────────────────────────────

    private function fmt(TaskProject $p): array
    {
        return [
            'id'          => (int)    $p->id,
            'name'        => (string) ($p->name        ?? ''),
            'description' => (string) ($p->description ?? ''),
            'sort_order'  => (int)    ($p->sort_order  ?? 0),
            'tasks_count' => (int)    ($p->tasks_count ?? 0),
            'created_at'  => (string) ($p->created_at  ?? ''),
        ];
    }
}
