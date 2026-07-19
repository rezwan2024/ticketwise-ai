<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Http\Controllers;

if (!defined('ABSPATH')) {
    exit;
}

use TicketWiseAI\App\Models\Rock;
use TicketWiseAI\App\Models\RockEntry;
use TicketWiseAI\Framework\Http\Request;
use TicketWiseAI\Framework\Http\Response;

class RockEntryController
{
    public function store(Request $request): \WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $rockId     = (int) $request->input('rock_id');
        $weekNumber = (int) $request->input('week_number');
        $status     = sanitize_text_field($request->input('status', ''));
        $notes      = sanitize_textarea_field((string) ($request->input('notes') ?? ''));
        $weekLabel  = sanitize_text_field($request->input('week_label') ?: 'Wk ' . $weekNumber);
        $weekDate   = sanitize_text_field($request->input('week_date', ''));

        if (!in_array($status, ['on_track', 'off_track'], true)) {
            return Response::error('Invalid status.', 400);
        }

        if ($rockId < 1 || $weekNumber < 1 || $weekNumber > 13) {
            return Response::error('Invalid rock or week number.', 400);
        }

        if (!Rock::find($rockId)) {
            return Response::error('Rock not found.', 404);
        }

        try {
            $entry = RockEntry::updateOrCreate(
                ['rock_id' => $rockId, 'week_number' => $weekNumber],
                [
                    'week_label' => $weekLabel,
                    'week_date'  => $weekDate !== '' ? $weekDate : null,
                    'status'     => $status,
                    'notes'      => $notes,
                ]
            );

            return Response::success(['entry' => $this->fmt($entry)], 'Entry saved.');
        } catch (\Throwable $e) {
            error_log('[TicketWise AI] RockEntryController::store — ' . $e->getMessage());
            return Response::error('Failed to save entry.', 500);
        }
    }

    public function destroy(Request $request): \WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id    = (int) $request->input('id');
        $entry = RockEntry::find($id);

        if (!$entry) {
            return Response::error('Entry not found.', 404);
        }

        $entry->delete();

        return Response::success([], 'Entry cleared.');
    }

    private function fmt(RockEntry $e): array
    {
        return [
            'id'          => (int) $e->id,
            'rock_id'     => (int) $e->rock_id,
            'week_number' => (int) $e->week_number,
            'week_label'  => $e->week_label ?? '',
            'week_date'   => $e->week_date ?? null,
            'status'      => $e->status ?? '',
            'notes'       => $e->notes ?? '',
        ];
    }
}
