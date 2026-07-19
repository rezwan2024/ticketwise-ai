<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Models;

if (!defined('ABSPATH')) {
    exit;
}



class RockEntry extends BaseModel
{
    protected $table = 'rock_entries';

    protected $fillable = [
        'rock_id',
        'week_number',
        'week_label',
        'week_date',
        'status',
        'notes',
    ];

    public function rock()
    {
        return $this->belongsTo(Rock::class);
    }
}
