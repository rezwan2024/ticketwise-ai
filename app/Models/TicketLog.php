<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Models;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;


class TicketLog extends BaseModel
{
    protected $table = 'ticket_log';

    protected $fillable = [
        'freescout_id', 'freescout_url', 'title', 'customer_name', 'customer_email',
        'category', 'priority', 'status', 'replies_count', 'first_response_minutes',
        'week_label', 'closed_date', 'portfolio_note', 'ai_summary', 'tags', 'needs_note', 'qa_status',
    ];

    public function messages(): HasMany
    {
        return $this->hasMany(TicketLogMessage::class, 'ticket_log_id');
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(AiConversation::class, 'parent_id')
                    ->where('parent_type', 'ticket_log');
    }

    public function qaReview(): HasOne
    {
        return $this->hasOne(QaReview::class, 'ticket_log_id');
    }
}
