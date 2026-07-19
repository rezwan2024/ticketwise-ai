<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Models;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Eloquent\Relations\BelongsTo;


class ApiCostLog extends BaseModel
{
    public const UPDATED_AT = null;

    protected $table = 'api_cost_log';

    protected $fillable = [
        'conversation_id', 'message_id', 'model', 'tokens_in', 'tokens_out',
        'cost_usd', 'feature', 'logged_at',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'conversation_id');
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(AiMessage::class, 'message_id');
    }
}
