<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Models;

if (!defined('ABSPATH')) {
    exit;
}



class Rock extends BaseModel
{
    protected $table = 'rocks';

    protected $fillable = [
        'rock_number',
        'type',
        'title',
        'owner',
        'success_criteria',
        'quarter',
        'year',
        'auto_metric',
        'threshold_op',
        'threshold_val',
    ];

    public function entries()
    {
        return $this->hasMany(RockEntry::class)->orderBy('week_number');
    }
}
