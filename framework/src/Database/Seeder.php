<?php

declare(strict_types=1);

namespace TicketWiseAI\Framework\Database;

/**
 * Abstract base class for plugin data seeders.
 *
 * Extend this class to create a seeder. Implement run() to insert
 * default rows using ORM::table() or your Eloquent models.
 *
 * Seeders are passed to Installer::activate() and run after all
 * pending migrations have been applied. The Installer tracks which
 * seeder classes have already run (keyed by class name) and skips
 * them on subsequent activations — so run() is called exactly once
 * per seeder class, even if the plugin is deactivated and reactivated.
 *
 * Use insertOrIgnore() (not updateOrInsert()) so that re-runs are
 * a true no-op even before the Installer tracking was in place.
 *
 * Usage:
 *   class SettingsSeeder extends Seeder
 *   {
 *       public function run(): void
 *       {
 *           ORM::table('settings')->insertOrIgnore([...]);
 *       }
 *   }
 */
abstract class Seeder
{
    abstract public function run(): void;
}
