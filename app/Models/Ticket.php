<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Models;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;


class Ticket extends BaseModel
{
    protected $table = 'tickets';

    protected $fillable = [
        'freescout_id', 'freescout_url', 'title', 'customer_name', 'customer_email',
        'category', 'priority', 'status', 'replies_count', 'first_response_minutes', 'system_prompt_id',
    ];

    public function systemPrompt(): BelongsTo
    {
        return $this->belongsTo(SystemPrompt::class, 'system_prompt_id');
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(AiConversation::class, 'parent_id')
                    ->where('parent_type', 'ticket');
    }
}
