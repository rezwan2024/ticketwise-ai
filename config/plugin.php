<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * TicketWise AI plugin configuration.
 *
 * Accessed anywhere via wpillar_config('key').
 * Never hardcode these values elsewhere in the plugin.
 */
return [
    'name'            => 'TicketWise AI',
    'slug'            => 'ticketwise-ai',
    'version'         => '1.0.2',
    'db_prefix'       => 'tw_',
    'rest_namespace'  => 'ticketwise-ai/v1',
    'text_domain'     => 'ticketwise-ai',
    'model_namespace' => 'TicketWiseAI\\App\\Models',
    'min_php'         => '8.1',
    'min_wp'          => '6.3',
];
