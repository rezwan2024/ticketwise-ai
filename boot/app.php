<?php

declare(strict_types=1);

// Load TW's global helpers if no other WP Pillar plugin has defined them yet.
require_once __DIR__ . '/../framework/src/Support/helpers.php';

use TicketWiseAI\App\PluginState;
use TicketWiseAI\App\Providers\AppServiceProvider;
use TicketWiseAI\Framework\Database\ORM;

$state = PluginState::getInstance();

// Guard against double-boot within a single request.
if ($state->isBooted()) {
    return $state;
}

$pluginConfig = require __DIR__ . '/../config/plugin.php';

$state->setConfig(array_merge($pluginConfig, [
    'plugin_path' => defined('TICKETWISE_AI_PATH') ? TICKETWISE_AI_PATH : dirname(__DIR__) . '/',
    'plugin_url'  => defined('TICKETWISE_AI_URL')  ? TICKETWISE_AI_URL  : '',
]));

// Bootstrap Eloquent ORM — uses WP DB constants + tw_ prefix from config.
ORM::boot($state->getConfig());

// Boot TW's service provider directly — no WPPillar Application involved.
$provider = new AppServiceProvider($state);
$provider->register();
$provider->boot();

$state->markBooted();

return $state;
