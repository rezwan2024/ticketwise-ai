<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Models;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Eloquent\Relations\BelongsTo;


class TaskComment extends BaseModel
{
    protected $table = 'task_comments';

    protected $fillable = ['task_id', 'author', 'content'];

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'task_id');
    }
}
