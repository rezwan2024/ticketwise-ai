<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Models;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Eloquent\Relations\BelongsTo;


class RockWeek extends BaseModel
{
    protected $table = 'rock_weeks';

    protected $fillable = [
        'rock_id', 'week_number', 'week_label', 'status', 'metric_value', 'target_value', 'notes',
    ];

    public function rock(): BelongsTo
    {
        return $this->belongsTo(Rock::class, 'rock_id');
    }
}
