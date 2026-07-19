<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Models;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;


class Task extends BaseModel
{
    protected $table = 'tasks';

    protected $fillable = [
        'project_id', 'name', 'description', 'priority', 'status',
        'due_date', 'completed_at', 'sort_order', 'subtasks',
    ];

    protected $casts = [
        'subtasks' => 'array',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(TaskProject::class, 'project_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class, 'task_id');
    }
}
