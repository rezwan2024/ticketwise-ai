<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Models;

if (!defined('ABSPATH')) {
    exit;
}



class KbArticle extends BaseModel
{
    protected $table = 'kb_articles';

    protected $fillable = ['title', 'url', 'content', 'category', 'tags', 'last_crawled_at'];
}
