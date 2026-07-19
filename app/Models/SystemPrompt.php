<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Models;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Eloquent\Relations\HasMany;


class SystemPrompt extends BaseModel
{
    protected $table = 'system_prompts';

    protected $fillable = [
        'name', 'slug', 'icon', 'description', 'system_prompt',
        'model', 'temperature', 'max_tokens', 'trigger_keywords',
        'is_default', 'is_qa_prompt', 'analyses_count', 'helpfulness_score', 'ratings_count',
    ];

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'system_prompt_id');
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(AiConversation::class, 'system_prompt_id');
    }
}
