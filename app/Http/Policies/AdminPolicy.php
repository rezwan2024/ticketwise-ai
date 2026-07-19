<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Http\Policies;

if (!defined('ABSPATH')) {
    exit;
}

use TicketWiseAI\Framework\Auth\Policy;

/**
 * Access policy for all TicketWise AI REST endpoints.
 *
 * All endpoints require manage_options — this is a single-user admin-only plugin.
 * Pass this policy to every route in api.php.
 */
class AdminPolicy extends Policy
{
    public function authorize(string $capability = 'manage_options'): bool
    {
        return current_user_can('manage_options');
    }
}
