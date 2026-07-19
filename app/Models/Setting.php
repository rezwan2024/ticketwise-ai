<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Models;

if (!defined('ABSPATH')) {
    exit;
}



class Setting extends BaseModel
{
    protected $table = 'settings';

    protected $fillable = ['key', 'value'];
}
