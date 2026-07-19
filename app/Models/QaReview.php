<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Models;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Eloquent\Relations\BelongsTo;


class QaReview extends BaseModel
{
    public const UPDATED_AT = null;

    protected $table = 'qa_reviews';

    protected $fillable = [
        'ticket_log_id', 'conversation_id', 'score_tone', 'score_completeness',
        'score_speed', 'score_kb_usage', 'score_efficiency', 'overall_score',
        'coaching_notes', 'reviewed_at',
    ];

    public function ticketLog(): BelongsTo
    {
        return $this->belongsTo(TicketLog::class, 'ticket_log_id');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'conversation_id');
    }
}
