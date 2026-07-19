<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Models;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Eloquent\Relations\HasMany;


class StudyTicket extends BaseModel
{
    protected $table = 'study_tickets';

    protected $fillable = [
        'freescout_id', 'freescout_url', 'title', 'category', 'priority', 'study_status',
        'qa_score', 'replies_count', 'why_study', 'key_lesson', 'tags',
    ];

    public function conversations(): HasMany
    {
        return $this->hasMany(AiConversation::class, 'parent_id')
                    ->where('parent_type', 'study_ticket');
    }
}
