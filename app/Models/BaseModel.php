<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Models;

if (!defined('ABSPATH')) {
    exit;
}

use TicketWiseAI\Framework\Database\Model;

/**
 * TicketWise AI base model.
 *
 * Declares $ormSlug = 'ticketwise-ai' so that all TW models always resolve to
 * the 'ticketwise-ai' named Capsule connection (prefix: tw_), even when other
 * WP Pillar plugins are active and have called ORM::boot() with a different slug.
 *
 * All TicketWise AI models extend this class instead of the framework Model directly.
 */
abstract class BaseModel extends Model
{
    protected static string $ormSlug = 'ticketwise-ai';
}
