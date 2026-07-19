<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Models;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;


class AiConversation extends BaseModel
{
    protected $table = 'ai_conversations';

    protected $fillable = [
        'parent_type', 'parent_id', 'title', 'system_prompt_id', 'model', 'total_tokens', 'total_cost_usd',
    ];

    public function systemPrompt(): BelongsTo
    {
        return $this->belongsTo(SystemPrompt::class, 'system_prompt_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class, 'conversation_id');
    }

    public function costLog(): HasMany
    {
        return $this->hasMany(ApiCostLog::class, 'conversation_id');
    }

    public function qaReview(): HasOne
    {
        return $this->hasOne(QaReview::class, 'conversation_id');
    }

    public function scopeForTicket(Builder $query, int $parentId): Builder
    {
        return $query->where('parent_type', 'ticket')->where('parent_id', $parentId);
    }

    public function scopeForTicketLog(Builder $query, int $parentId): Builder
    {
        return $query->where('parent_type', 'ticket_log')->where('parent_id', $parentId);
    }

    public function scopeForProdIssue(Builder $query, int $parentId): Builder
    {
        return $query->where('parent_type', 'prod_issue')->where('parent_id', $parentId);
    }

    public function scopeForStudyTicket(Builder $query, int $parentId): Builder
    {
        return $query->where('parent_type', 'study_ticket')->where('parent_id', $parentId);
    }
}
