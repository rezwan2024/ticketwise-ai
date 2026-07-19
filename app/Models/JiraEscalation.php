<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Models;

if (!defined('ABSPATH')) {
    exit;
}



class JiraEscalation extends BaseModel
{
    protected $table = 'jira_escalations';

    protected $fillable = [
        'freescout_id', 'freescout_url', 'jira_id', 'jira_url', 'summary', 'priority', 'jira_status',
        'jira_created_date', 'last_replied_date', 'my_statuses', 'notes',
    ];
}
