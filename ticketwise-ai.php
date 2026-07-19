<?php

/**
 * Plugin Name:       TicketWise AI
 * Plugin URI:        https://github.com/rezwan2024/ticketwise-ai
 * Description:       AI-powered support workbench for a BuddyBoss T2 support agent. Analyses tickets, generates reply drafts, runs QA reviews, tracks PROD issues, and monitors performance metrics.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      8.1
 * Author:            Rezwan
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ticketwise-ai
 * Domain Path:       /languages
 */

defined('ABSPATH') || exit;

// ── PHP version check ─────────────────────────────────────────────────────────
if (version_compare(PHP_VERSION, '8.1', '<')) {
    add_action('admin_notices', static function () {
        echo '<div class="notice notice-error"><p>';
        printf(
            '<strong>TicketWise AI</strong> requires PHP 8.1 or higher. Your server is running PHP %s. Please upgrade PHP or contact your host.',
            esc_html(PHP_VERSION)
        );
        echo '</p></div>';
    });
    return;
}

// ── WordPress version check ───────────────────────────────────────────────────
if (function_exists('get_bloginfo') && version_compare(get_bloginfo('version'), '6.3', '<')) {
    add_action('admin_notices', static function () {
        echo '<div class="notice notice-error"><p>';
        echo '<strong>TicketWise AI</strong> requires WordPress 6.3 or higher. Please update WordPress.';
        echo '</p></div>';
    });
    return;
}

// ── Multisite not supported ───────────────────────────────────────────────────
if (function_exists('is_multisite') && is_multisite()) {
    add_action('admin_notices', static function () {
        echo '<div class="notice notice-error"><p>';
        echo '<strong>TicketWise AI</strong> does not support WordPress Multisite.';
        echo '</p></div>';
    });
    if (function_exists('deactivate_plugins')) {
        deactivate_plugins(plugin_basename(__FILE__));
    }
    return;
}

// ── Plugin constants ──────────────────────────────────────────────────────────
define('TICKETWISE_AI_VERSION', '1.0.0');
define('TICKETWISE_AI_PATH',    plugin_dir_path(__FILE__));
define('TICKETWISE_AI_URL',     plugin_dir_url(__FILE__));
define('TICKETWISE_AI_SLUG',    'ticketwise-ai');

// ── Autoloader ────────────────────────────────────────────────────────────────
require_once __DIR__ . '/vendor/autoload.php';

use TicketWiseAI\Framework\Console\Installer;

// ── Migration class list (populated in Phase 1.3) ────────────────────────────
// Order must follow database.md migration order — respects FK dependencies.
$tw_migrations = [
    TicketWiseAI\Database\Migrations\CreateSettingsTable::class,
    TicketWiseAI\Database\Migrations\CreateSystemPromptsTable::class,
    TicketWiseAI\Database\Migrations\CreateTicketsTable::class,
    TicketWiseAI\Database\Migrations\CreateTicketLogTable::class,
    TicketWiseAI\Database\Migrations\CreateTicketLogMessagesTable::class,
    TicketWiseAI\Database\Migrations\CreateAiConversationsTable::class,
    TicketWiseAI\Database\Migrations\CreateAiMessagesTable::class,
    TicketWiseAI\Database\Migrations\CreateApiCostLogTable::class,
    TicketWiseAI\Database\Migrations\CreateProdIssuesTable::class,
    TicketWiseAI\Database\Migrations\CreateJiraEscalationsTable::class,
    TicketWiseAI\Database\Migrations\CreateQaReviewsTable::class,
    TicketWiseAI\Database\Migrations\CreateStudyTicketsTable::class,
    TicketWiseAI\Database\Migrations\CreateTaskProjectsTable::class,
    TicketWiseAI\Database\Migrations\CreateTasksTable::class,
    TicketWiseAI\Database\Migrations\CreateScorecardEntriesTable::class,
    TicketWiseAI\Database\Migrations\CreateRocksTable::class,
    TicketWiseAI\Database\Migrations\CreateRockWeeksTable::class,
    TicketWiseAI\Database\Migrations\AlterRocksRedesign::class,
    TicketWiseAI\Database\Migrations\CreateKbArticlesTable::class,
    TicketWiseAI\Database\Migrations\AddQaStatusToTicketLogTable::class,
    TicketWiseAI\Database\Migrations\AlterJiraEscalationsAddFreescoutUrl::class,
    TicketWiseAI\Database\Migrations\AlterStudyTicketsAddFields::class,
    TicketWiseAI\Database\Migrations\CreateTaskCommentsTable::class,
    TicketWiseAI\Database\Migrations\AlterTasksAddSubtasksColumn::class,
    TicketWiseAI\Database\Migrations\AlterScorecardEntriesAddFields::class,
    TicketWiseAI\Database\Migrations\AlterRocksAddAutoMetric::class,
];

// ── Lifecycle hooks ───────────────────────────────────────────────────────────
register_activation_hook(__FILE__, static function () use ($tw_migrations) {
    try {
        // Force ORM with TW's prefix before migrations run — boot/app.php would
        // normally do this, but the PluginState guard may skip it on re-activation.
        $twConfig = require __DIR__ . '/config/plugin.php';
        \TicketWiseAI\Framework\Database\ORM::boot(array_merge($twConfig, [
            'plugin_path' => __DIR__ . '/',
            'plugin_url'  => '',
        ]));

        // Rewrite old class names stored before the namespace rename
        // (Database\Migrations\* → TicketWiseAI\Database\Migrations\*)
        $ranKey = 'ticketwise-ai_ran_migrations';
        $stored = (array) get_option($ranKey, []);
        $rewritten = array_map(static function (string $cls): string {
            return str_starts_with($cls, 'Database\\') ? 'TicketWiseAI\\' . $cls : $cls;
        }, $stored);
        if ($rewritten !== $stored) {
            update_option($ranKey, $rewritten);
        }

        Installer::activate('ticketwise-ai', $tw_migrations, [
            new TicketWiseAI\Database\Seeders\SettingsSeeder(),
            new TicketWiseAI\Database\Seeders\SystemPromptsSeeder(),
        ]);
    } catch (\Throwable $e) {
        error_log('[TicketWise AI] Activation error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        wp_die(
            '<strong>TicketWise AI activation failed:</strong><br>' . esc_html($e->getMessage()) .
            '<br><em>' . esc_html(str_replace(ABSPATH, '', $e->getFile())) . ' line ' . (int) $e->getLine() . '</em>',
            'TicketWise AI Activation Error',
            ['back_link' => true]
        );
    }
});

register_deactivation_hook(__FILE__, static function () {
    Installer::deactivate();
});

// Uninstall callback must be a named static method — closures cannot be serialised.
class TicketWiseAIUninstaller
{
    public static function run(): void
    {
        require_once __DIR__ . '/vendor/autoload.php';
        $twConfig = require __DIR__ . '/config/plugin.php';
        \TicketWiseAI\Framework\Database\ORM::boot(array_merge($twConfig, [
            'plugin_path' => __DIR__ . '/',
            'plugin_url'  => '',
        ]));

        \TicketWiseAI\Framework\Console\Installer::uninstall('ticketwise-ai', [
            TicketWiseAI\Database\Migrations\CreateSettingsTable::class,
            TicketWiseAI\Database\Migrations\CreateSystemPromptsTable::class,
            TicketWiseAI\Database\Migrations\CreateTicketsTable::class,
            TicketWiseAI\Database\Migrations\CreateTicketLogTable::class,
            TicketWiseAI\Database\Migrations\CreateTicketLogMessagesTable::class,
            TicketWiseAI\Database\Migrations\CreateAiConversationsTable::class,
            TicketWiseAI\Database\Migrations\CreateAiMessagesTable::class,
            TicketWiseAI\Database\Migrations\CreateApiCostLogTable::class,
            TicketWiseAI\Database\Migrations\CreateProdIssuesTable::class,
            TicketWiseAI\Database\Migrations\CreateJiraEscalationsTable::class,
            TicketWiseAI\Database\Migrations\CreateQaReviewsTable::class,
            TicketWiseAI\Database\Migrations\CreateStudyTicketsTable::class,
            TicketWiseAI\Database\Migrations\CreateTaskProjectsTable::class,
            TicketWiseAI\Database\Migrations\CreateTasksTable::class,
            TicketWiseAI\Database\Migrations\CreateScorecardEntriesTable::class,
            TicketWiseAI\Database\Migrations\AlterRocksRedesign::class,
            TicketWiseAI\Database\Migrations\CreateKbArticlesTable::class,
            TicketWiseAI\Database\Migrations\AddQaStatusToTicketLogTable::class,
            TicketWiseAI\Database\Migrations\AlterJiraEscalationsAddFreescoutUrl::class,
            TicketWiseAI\Database\Migrations\AlterStudyTicketsAddFields::class,
            TicketWiseAI\Database\Migrations\CreateTaskCommentsTable::class,
            TicketWiseAI\Database\Migrations\AlterTasksAddSubtasksColumn::class,
            TicketWiseAI\Database\Migrations\AlterScorecardEntriesAddFields::class,
        ]);
    }
}

register_uninstall_hook(__FILE__, ['TicketWiseAIUninstaller', 'run']);

// ── Boot ──────────────────────────────────────────────────────────────────────
add_action('plugins_loaded', static function () {
    try {
        require_once __DIR__ . '/boot/app.php';
    } catch (\Throwable $e) {
        add_action('admin_notices', static function () use ($e) {
            echo '<div class="notice notice-error"><p>';
            echo '<strong>TicketWise AI — Boot Error:</strong> ';
            echo esc_html($e->getMessage());
            echo ' <em>in ' . esc_html(str_replace(ABSPATH, '', $e->getFile())) . ' on line ' . (int) $e->getLine() . '</em>';
            echo '</p></div>';
        });
        error_log('[TicketWise AI] Boot error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    }
}, 1);
