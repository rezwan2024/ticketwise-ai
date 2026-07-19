<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Models;

if (!defined('ABSPATH')) {
    exit;
}



class ScorecardEntry extends BaseModel
{
    protected $table = 'scorecard_entries';

    protected $fillable = [
        'week_label',
        'week_start_date',
        'tickets_joined',
        'tickets_resolved',
        'first_response_avg',
        'avg_response_time',
        'avg_resolution_time',
        'resolved_first_reply_pct',
        'replies_to_resolve',
        'csat_score',
        'trustpilot_requests',
        'escalations_t3',
        'ai_bot_feedback',
        'notes',
    ];
}
