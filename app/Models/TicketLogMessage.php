<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Models;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Eloquent\Relations\BelongsTo;


class TicketLogMessage extends BaseModel
{
    public const UPDATED_AT = null;

    protected $table = 'ticket_log_messages';

    protected $fillable = ['ticket_log_id', 'sender_name', 'sender_role', 'body', 'sent_at'];

    public function ticketLog(): BelongsTo
    {
        return $this->belongsTo(TicketLog::class, 'ticket_log_id');
    }
}
