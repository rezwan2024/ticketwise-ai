<?php

declare(strict_types=1);

namespace TicketWiseAI\Database\Seeders;

if (!defined('ABSPATH')) {
    exit;
}

use TicketWiseAI\Framework\Database\ORM;
use TicketWiseAI\Framework\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            'anthropic_api_key'      => '',
            'default_model'          => 'claude-sonnet-4-20250514',
            'haiku_model'            => 'claude-haiku-4-5-20251001',
            'default_temperature'    => '0.3',
            'agent_name'             => 'Rezwan',
            'agent_role'             => 'Support Agent',
            'agent_avatar'           => 'RA',
            'kb_base_url'            => 'https://www.buddyboss.com/resources/',
            'prompt_caching_enabled'   => '1',
            'response_caching_enabled' => '1',
            'cache_ttl'                => '24h',
            'cache_mode'               => 'system+kb',
            'notify_qa_low'            => '1',
            'notify_prod_p1'           => '1',
            'notify_weekly_summary'    => '0',
            'notification_email'       => '',
            'exclude_private_notes'    => '1',
            'delete_cache_30d'         => '0',
            'retention_period'         => '90d',
            'api_credit_purchased'     => '0',
            // Google Sheets sync
            'google_client_id'         => '',
            'google_client_secret'     => '',
            'google_sheet_id'          => '',
            'google_sheet_tab'         => 'Scorecard Metrics',
            'google_owner_name'        => 'Rezwan',
            'google_refresh_token'     => '',
            'google_access_token'      => '',
            'google_token_expires'     => '0',
            'google_last_sync'         => '',
            'google_oauth_state'       => '',
        ];

        // insertOrIgnore relies on the UNIQUE constraint on `key` — skips silently if row exists.
        // Never use updateOrInsert here: re-activation must not overwrite the user's API key or settings.
        foreach ($defaults as $key => $value) {
            ORM::table('settings')->insertOrIgnore(['key' => $key, 'value' => $value]);
        }
    }
}
