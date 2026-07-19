<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Models;

if (!defined('ABSPATH')) {
    exit;
}

use Illuminate\Database\Eloquent\Relations\HasMany;


class ProdIssue extends BaseModel
{
    protected $table = 'prod_issues';

    protected $fillable = [
        'title', 'severity', 'status', 'jira_id', 'jira_url', 'component',
        'affects_version', 'workaround', 'fix_target', 'my_notes', 'freescout_ids',
    ];

    public function conversations(): HasMany
    {
        return $this->hasMany(AiConversation::class, 'parent_id')
                    ->where('parent_type', 'prod_issue');
    }
}
