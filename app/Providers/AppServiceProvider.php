<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Providers;

if (!defined('ABSPATH')) {
    exit;
}

use TicketWiseAI\App\PluginState;

/**
 * Main service provider for TicketWise AI.
 *
 * Does NOT extend TicketWiseAI\Framework\Support\ServiceProvider — that base class
 * depends on TicketWiseAI\Framework\Application which is owned by WP Notes (or
 * whichever WP Pillar plugin loaded first). Using it would corrupt WP Notes'
 * Application singleton.
 *
 * register() — hooks REST route registration into rest_api_init.
 * boot()     — registers the admin menu page and enqueues Vite-built assets.
 */
class AppServiceProvider
{
    public function __construct(private readonly PluginState $state) {}

    public function register(): void
    {
        $pluginPath = $this->state->getConfig('plugin_path');
        add_action('rest_api_init', static function () use ($pluginPath) {
            require_once $pluginPath . 'app/Http/Routes/api.php';
        });
    }

    public function boot(): void
    {
        add_action('admin_menu', [$this, 'registerAdminMenu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
    }

    public function registerAdminMenu(): void
    {
        add_menu_page(
            __('TicketWise AI', 'ticketwise-ai'),
            __('TicketWise AI', 'ticketwise-ai'),
            'manage_options',
            $this->state->getConfig('slug'),
            [$this, 'renderApp'],
            'dashicons-tickets-alt',
            28
        );
    }

    public function renderApp(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(__('You do not have permission to access this page.'));
        }
        echo '<div id="ticketwise-ai-app"></div>';
    }

    public function enqueueAssets(string $hook): void
    {
        $slug    = $this->state->getConfig('slug');
        $version = $this->state->getConfig('version');
        $baseUrl = $this->state->getConfig('plugin_url');

        if (strpos($hook, $slug) === false) {
            return;
        }

        wp_enqueue_script($slug, $baseUrl . 'dist/main.js', [], $version, true);

        wp_add_inline_style('wp-admin', '
            body.toplevel_page_ticketwise-ai #wpcontent { padding: 0; }
            body.toplevel_page_ticketwise-ai #wpbody-content { padding-bottom: 0; }
            body.toplevel_page_ticketwise-ai #wpfooter { display: none; }
        ');

        wp_localize_script($slug, 'ticketwiseAI', [
            'nonce'       => wp_create_nonce('wp_rest'),
            'restUrl'     => rest_url($this->state->getConfig('rest_namespace') . '/'),
            'agentName'   => 'Rezwan',
            'agentRole'   => 'Support Agent',
            'agentAvatar' => 'RA',
        ]);
    }
}
