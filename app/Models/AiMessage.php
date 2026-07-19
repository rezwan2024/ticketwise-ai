<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Models;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;


class AiMessage extends BaseModel
{
    protected $table = 'ai_messages';

    protected $fillable = [
        'conversation_id', 'role', 'content', 'tokens_in', 'tokens_out', 'cost_usd', 'model', 'rating',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'conversation_id');
    }

    public function costLog(): HasMany
    {
        return $this->hasMany(ApiCostLog::class, 'message_id');
    }
}
