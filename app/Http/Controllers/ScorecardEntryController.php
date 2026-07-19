<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Http\Controllers;

if (!defined('ABSPATH')) {
    exit;
}

use TicketWiseAI\App\Models\ScorecardEntry;
use TicketWiseAI\Framework\Http\Request;
use TicketWiseAI\Framework\Http\Response;

class ScorecardEntryController
{
    public function index(Request $request): \WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $dateFrom = sanitize_text_field($request->input('date_from', ''));
        $dateTo   = sanitize_text_field($request->input('date_to', ''));
        $perPage  = min((int) ($request->input('per_page') ?? 500), 500);

        $query = ScorecardEntry::query()->orderBy('week_start_date', 'asc');

        if ($dateFrom !== '') {
            $query->whereDate('week_start_date', '>=', $dateFrom);
        }
        if ($dateTo !== '') {
            $query->whereDate('week_start_date', '<=', $dateTo);
        }

        $entries = $query->limit($perPage)->get();

        return Response::success([
            'entries' => $entries->map(fn ($e) => $this->fmt($e))->toArray(),
            'total'   => $entries->count(),
        ]);
    }

    public function store(Request $request): \WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        try {
            $entry = ScorecardEntry::create($this->sanitize($request));
            return Response::success(['entry' => $this->fmt($entry)], 'Entry created.');
        } catch (\Throwable $e) {
            error_log('[TicketWise AI] ScorecardEntryController::store — ' . $e->getMessage());
            return Response::error('Failed to create entry.', 500);
        }
    }

    public function update(Request $request): \WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id    = (int) $request->input('id');
        $entry = ScorecardEntry::find($id);

        if (!$entry) {
            return Response::error('Entry not found.', 404);
        }

        try {
            $entry->update($this->sanitize($request));
            return Response::success(['entry' => $this->fmt($entry->fresh())]);
        } catch (\Throwable $e) {
            error_log('[TicketWise AI] ScorecardEntryController::update — ' . $e->getMessage());
            return Response::error('Failed to update entry.', 500);
        }
    }

    public function destroy(Request $request): \WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id    = (int) $request->input('id');
        $entry = ScorecardEntry::find($id);

        if (!$entry) {
            return Response::error('Entry not found.', 404);
        }

        $entry->delete();

        return Response::success([], 'Entry deleted.');
    }

    private function fmt(ScorecardEntry $e): array
    {
        return [
            'id'                       => (int) $e->id,
            'week_label'               => $e->week_label ?? '',
            'week_start_date'          => $e->week_start_date ?? '',
            'tickets_joined'           => (int) $e->tickets_joined,
            'tickets_resolved'         => (int) $e->tickets_resolved,
            'first_response_avg'       => (int) $e->first_response_avg,
            'avg_response_time'        => $e->avg_response_time !== null ? (float) $e->avg_response_time : null,
            'avg_resolution_time'      => $e->avg_resolution_time !== null ? (float) $e->avg_resolution_time : null,
            'resolved_first_reply_pct' => $e->resolved_first_reply_pct !== null ? (int) $e->resolved_first_reply_pct : null,
            'replies_to_resolve'       => $e->replies_to_resolve !== null ? (float) $e->replies_to_resolve : null,
            'csat_score'               => $e->csat_score !== null ? (float) $e->csat_score : null,
            'trustpilot_requests'      => (int) $e->trustpilot_requests,
            'escalations_t3'           => (int) $e->escalations_t3,
            'ai_bot_feedback'          => $e->ai_bot_feedback !== null ? (float) $e->ai_bot_feedback : null,
            'notes'                    => $e->notes ?? '',
            'created_at'               => (string) $e->created_at,
            'updated_at'               => (string) $e->updated_at,
        ];
    }

    private function sanitize(Request $request): array
    {
        $data = [];

        $strVal = fn (string $k): string => sanitize_text_field((string) ($request->input($k) ?? ''));
        $numOrNull = function (string $k) use ($request): mixed {
            $v = $request->input($k);
            return ($v === null || $v === '') ? null : $v;
        };

        if ($request->input('week_label') !== null) {
            $data['week_label'] = mb_substr($strVal('week_label'), 0, 20);
        }
        if ($request->input('week_start_date') !== null) {
            $raw = $strVal('week_start_date');
            $data['week_start_date'] = $raw !== '' ? $raw : null;
        }
        if ($request->input('tickets_joined') !== null) {
            $data['tickets_joined'] = max(0, (int) $request->input('tickets_joined'));
        }
        if ($request->input('tickets_resolved') !== null) {
            $data['tickets_resolved'] = max(0, (int) $request->input('tickets_resolved'));
        }
        if ($request->input('first_response_avg') !== null) {
            $data['first_response_avg'] = max(0, (int) $request->input('first_response_avg'));
        }
        if ($request->input('avg_response_time') !== null) {
            $data['avg_response_time'] = $numOrNull('avg_response_time') !== null ? (float) $request->input('avg_response_time') : null;
        }
        if ($request->input('avg_resolution_time') !== null) {
            $data['avg_resolution_time'] = $numOrNull('avg_resolution_time') !== null ? (float) $request->input('avg_resolution_time') : null;
        }
        if ($request->input('resolved_first_reply_pct') !== null) {
            $data['resolved_first_reply_pct'] = $numOrNull('resolved_first_reply_pct') !== null ? max(0, min(100, (int) $request->input('resolved_first_reply_pct'))) : null;
        }
        if ($request->input('replies_to_resolve') !== null) {
            $data['replies_to_resolve'] = $numOrNull('replies_to_resolve') !== null ? (float) $request->input('replies_to_resolve') : null;
        }
        if ($request->input('csat_score') !== null) {
            $data['csat_score'] = $numOrNull('csat_score') !== null ? min(100, max(0, (float) $request->input('csat_score'))) : null;
        }
        if ($request->input('trustpilot_requests') !== null) {
            $data['trustpilot_requests'] = max(0, (int) $request->input('trustpilot_requests'));
        }
        if ($request->input('escalations_t3') !== null) {
            $data['escalations_t3'] = max(0, (int) $request->input('escalations_t3'));
        }
        if ($request->input('ai_bot_feedback') !== null) {
            $data['ai_bot_feedback'] = $numOrNull('ai_bot_feedback') !== null ? min(100, max(0, (float) $request->input('ai_bot_feedback'))) : null;
        }
        if ($request->input('notes') !== null) {
            $data['notes'] = sanitize_textarea_field((string) ($request->input('notes') ?? ''));
        }

        return $data;
    }
}
