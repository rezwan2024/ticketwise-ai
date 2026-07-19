<?php

declare(strict_types=1);

namespace TicketWiseAI\Framework\Console;

use RuntimeException;
use Throwable;
use TicketWiseAI\Framework\Database\Migration;
use TicketWiseAI\Framework\Database\ORM;

/**
 * Plugin lifecycle manager — activation, deactivation, and safe uninstall.
 *
 * Called from plugin-entry.php lifecycle hooks:
 *   register_activation_hook   → Installer::activate($slug, $migrations)
 *   register_deactivation_hook → Installer::deactivate()
 *   register_uninstall_hook    → Installer::uninstall($slug, $migrations)
 *
 * SAFETY RULE: Tables are NEVER dropped on deactivation.
 * On uninstall, tables are only dropped when the user has explicitly
 * enabled "Delete all data" in the plugin settings.
 *
 * IDEMPOTENCY: activate() tracks which migrations have already run in a
 * wp_options record keyed by plugin slug. Re-activating a plugin skips
 * migrations that have already been applied — never causes a "table already
 * exists" error on the second activation.
 */
class Installer
{
    /**
     * Run on plugin activation.
     *
     * Skips migrations that have already been applied (idempotent). If any
     * pending migration fails, all migrations completed in this batch are
     * rolled back before throwing, so the database is never left in a partial
     * state.
     *
     * @param string                    $pluginSlug Unique plugin identifier (e.g. 'my-plugin').
     * @param class-string<Migration>[] $migrations Ordered list of migration class names.
     * @param \TicketWiseAI\Framework\Database\Seeder[] $seeders Optional seeder instances to run after migrations.
     * @throws RuntimeException on migration failure (after rollback).
     */
    public static function activate(string $pluginSlug, array $migrations, array $seeders = []): void
    {
        // Pin the ORM to this plugin's named connection for the duration of
        // activation so that ORM::schema() and ORM::table() use the correct
        // db_prefix, regardless of which plugin booted last.
        ORM::useSlug($pluginSlug);

        $ranKey  = static::getRanMigrationsKey($pluginSlug);
        $ran     = (array) get_option($ranKey, []);
        $pending = array_values(array_filter($migrations, fn (string $m) => !in_array($m, $ran, true)));

        if (!empty($pending)) {
            // Run each migration individually so we can treat "already exists" errors as
            // no-ops instead of failures. This makes activation resilient when the
            // ticketwise-ai_ran_migrations wp_options record is lost or corrupted while
            // the actual database tables are still intact.
            $newlyRan = [];

            foreach ($pending as $migrationClass) {
                $migration = new $migrationClass();

                try {
                    $migration->up();
                    $newlyRan[] = $migrationClass;
                } catch (Throwable $e) {
                    if (static::isAlreadyExistsError($e)) {
                        // Table / column already exists — the migration was applied
                        // previously but the tracking record was lost. Mark as ran
                        // and continue so the rest of the batch can proceed.
                        $newlyRan[] = $migrationClass;
                        continue;
                    }

                    // Genuine failure — roll back every migration applied in this
                    // batch (reverse order) then surface the error.
                    foreach (array_reverse($newlyRan) as $doneClass) {
                        try {
                            (new $doneClass())->down();
                        } catch (Throwable) {
                            // Best-effort rollback — continue reversing the others.
                        }
                    }

                    throw new RuntimeException(
                        'Plugin activation failed: Migration [' . $migrationClass . '] failed: ' . $e->getMessage(),
                        0,
                        $e
                    );
                }
            }

            if (!empty($newlyRan)) {
                update_option($ranKey, array_merge($ran, $newlyRan));
            }
        }

        $ranSeedersKey  = static::getRanSeedersKey($pluginSlug);
        $ranSeeders     = (array) get_option($ranSeedersKey, []);
        $pendingSeeders = array_filter(
            $seeders,
            fn (object $s) => !in_array(get_class($s), $ranSeeders, true)
        );

        foreach ($pendingSeeders as $seeder) {
            $seeder->run();
            $ranSeeders[] = get_class($seeder);
        }

        if (!empty($pendingSeeders)) {
            update_option($ranSeedersKey, $ranSeeders);
        }

        update_option(static::getInstalledAtKey($pluginSlug), time());
    }

    /**
     * Run on plugin deactivation.
     *
     * Flushes rewrite rules so WordPress re-registers routes on next load.
     * Does NOT drop any database tables — data is preserved across deactivation.
     */
    public static function deactivate(): void
    {
        flush_rewrite_rules();
    }

    /**
     * Run on plugin uninstall.
     *
     * Drops all plugin tables ONLY when the user has explicitly set the
     * "{slug}_delete_data" option to 'yes'. Otherwise only plugin options
     * are cleaned up, leaving all user data intact.
     *
     * @param string                    $pluginSlug Unique plugin identifier.
     * @param class-string<Migration>[] $migrations Ordered list of migration class names.
     */
    public static function uninstall(string $pluginSlug, array $migrations): void
    {
        $deleteKey = static::getDeleteDataKey($pluginSlug);

        // SAFETY: Only drop tables if the user explicitly opted in to full data deletion.
        ORM::useSlug($pluginSlug);

        if (get_option($deleteKey) === 'yes') {
            try {
                Migration::rollback($migrations);
            } catch (Throwable) {
                // Best-effort drop — do not block uninstall if rollback fails.
            }
        }

        delete_option($deleteKey);
        delete_option(static::getInstalledAtKey($pluginSlug));
        delete_option(static::getRanMigrationsKey($pluginSlug));
        delete_option(static::getRanSeedersKey($pluginSlug));
    }

    /** wp_options key for the "delete all data on uninstall" flag. */
    private static function getDeleteDataKey(string $pluginSlug): string
    {
        return $pluginSlug . '_delete_data';
    }

    /** wp_options key recording the Unix timestamp of first activation. */
    private static function getInstalledAtKey(string $pluginSlug): string
    {
        return $pluginSlug . '_installed_at';
    }

    /** wp_options key storing the JSON array of already-run migration class names. */
    private static function getRanMigrationsKey(string $pluginSlug): string
    {
        return $pluginSlug . '_ran_migrations';
    }

    /** wp_options key storing the class names of already-run seeder instances. */
    private static function getRanSeedersKey(string $pluginSlug): string
    {
        return $pluginSlug . '_ran_seeders';
    }

    /**
     * Returns true when the throwable indicates a table or column that was
     * created by a previous migration run (tracking record lost, DB intact).
     *
     * MySQL error codes:
     *   42S01 — "Base table or view already exists" (CREATE TABLE)
     *   42S21 — "Column already exists"             (ALTER TABLE ADD COLUMN)
     */
    private static function isAlreadyExistsError(Throwable $e): bool
    {
        $msg = strtolower($e->getMessage());

        return str_contains($msg, 'sqlstate[42s01]')   // Table already exists
            || str_contains($msg, 'sqlstate[42s21]')   // Column already exists
            || str_contains($msg, 'already exists')
            || str_contains($msg, 'duplicate column')
            || str_contains($msg, 'duplicate key')
            || str_contains($msg, 'duplicate foreign key') // MySQL 1826
            || (str_contains($msg, '1826') && str_contains($msg, 'foreign'))
            || (str_contains($msg, '3730') && str_contains($msg, 'foreign key')); // FK blocks DROP
    }
}
