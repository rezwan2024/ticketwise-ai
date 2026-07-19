<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Models;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Eloquent\Relations\HasMany;


class TaskProject extends BaseModel
{
    protected $table = 'task_projects';

    protected $fillable = ['name', 'description', 'sort_order'];

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'project_id');
    }
}
