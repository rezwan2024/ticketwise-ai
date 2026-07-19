<?php

declare(strict_types=1);

namespace TicketWiseAI\Framework\Database;

use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Schema\Builder as SchemaBuilder;
use Illuminate\Events\Dispatcher;
use RuntimeException;

/**
 * Eloquent ORM bootstrap — wraps Capsule for WordPress.
 *
 * Uses WordPress DB constants; prefix always from plugin config, never hardcoded.
 * Call ORM::boot($config) once per plugin during initialisation (boot/app.php).
 *
 * MULTI-PLUGIN DESIGN
 * -------------------
 * All WP Pillar plugins share the same PHP class (same FQCN, same statics). A
 * naive `new Capsule()` + `bootEloquent()` per plugin overwrites Eloquent's global
 * connection resolver, breaking every other plugin's models.
 *
 * Fix: a single shared Capsule is created on first boot. Subsequent plugins add
 * a named connection keyed by their plugin slug. `bootEloquent()` is called only
 * once.
 *
 * MODEL ROUTING (FRAMEWORK-LEVEL — ZERO PER-PLUGIN BOILERPLATE)
 * --------------------------------------------------------------
 * Each plugin declares 'model_namespace' in config/plugin.php:
 *
 *   'model_namespace' => 'MyPlugin\\App\\Models'
 *
 * ORM::boot() stores a namespace → slug map. Model::getConnection() calls
 * ORM::resolveSlugForClass(static::class), which walks the map and returns the
 * matching slug. Plugin models extend the framework Model directly — no per-plugin
 * BaseModel or $ormSlug property needed.
 *
 * Plugins that already declare a per-plugin BaseModel with $ormSlug continue to
 * work — $ormSlug is used as a fallback when namespace lookup finds no match.
 */
class ORM
{
    /** Shared Capsule created on the first ORM::boot() call. */
    private static ?Capsule $capsule = null;

    /**
     * Active connection slug for ORM::schema() / ORM::table() / ORM::connection().
     * Set automatically by boot() and explicitly by useSlug() (e.g. inside Installer).
     */
    private static ?string $currentSlug = null;

    /**
     * Map of PHP namespace prefix → plugin slug.
     * Populated by boot() from each plugin's 'model_namespace' config key.
     * Used by resolveSlugForClass() to auto-route model queries to the right connection.
     *
     * @var array<string, string>  namespace => slug
     */
    private static array $namespaceMap = [];

    /**
     * Register this plugin's database connection.
     *
     * First call: creates the shared Capsule and bootstraps Eloquent.
     * Subsequent calls: adds a named connection — Eloquent is NOT re-bootstrapped,
     * preventing the global resolver from being overwritten.
     *
     * @param array{slug: string, db_prefix: string, model_namespace?: string} $config Plugin config.
     */
    public static function boot(array $config): void
    {
        $slug = $config['slug'];

        // Register namespace → slug so Model::getConnection() can auto-route queries.
        if (!empty($config['model_namespace'])) {
            static::$namespaceMap[$config['model_namespace']] = $slug;
        }

        $connectionConfig = [
            'driver'         => 'mysql',
            'host'           => DB_HOST,
            'database'       => DB_NAME,
            'username'       => DB_USER,
            'password'       => DB_PASSWORD,
            'charset'        => 'utf8mb4',
            'collation'      => 'utf8mb4_unicode_ci',
            'prefix'         => $config['db_prefix'],
            'prefix_indexes' => true,
        ];

        if (static::$capsule === null) {
            // First plugin to boot — create and bootstrap the shared Capsule.
            // Also register this connection as 'default' so bare ORM::schema() calls
            // (e.g. in migrations run before useSlug() is called) have a fallback.
            static::$capsule = new Capsule();
            static::$capsule->setEventDispatcher(new Dispatcher(new Container()));
            static::$capsule->addConnection($connectionConfig);        // 'default'
            static::$capsule->addConnection($connectionConfig, $slug); // named
            static::$capsule->setAsGlobal();
            static::$capsule->bootEloquent(); // called ONCE — never again
        } else {
            // Subsequent plugin — add a named connection only; never re-bootstrap.
            // Re-calling bootEloquent() would overwrite EloquentModel::$resolver for
            // ALL plugins, which is the root cause of cross-plugin prefix corruption.
            static::$capsule->addConnection($connectionConfig, $slug);
        }

        static::$currentSlug = $slug;
    }

    /**
     * Set the active connection slug for ORM::schema(), ORM::table(), ORM::connection().
     *
     * Call this before running a plugin's migrations or seeders so DDL operations
     * target the correct prefixed connection, regardless of plugin load order.
     *
     *   ORM::useSlug('ticketwise-ai');
     *   // run migrations …
     *   ORM::useSlug(null); // restore to last-booted slug
     */
    public static function useSlug(?string $slug): void
    {
        static::$currentSlug = $slug;
    }

    /**
     * Get the underlying database connection for the current slug.
     *
     * @throws RuntimeException if ORM::boot() has not been called.
     */
    public static function connection(): Connection
    {
        return static::capsule()->getDatabaseManager()->connection(static::$currentSlug);
    }

    /**
     * Get the schema builder for DDL operations (CREATE TABLE, ALTER TABLE, etc.).
     * Uses the connection registered for the current slug.
     *
     * @throws RuntimeException if ORM::boot() has not been called.
     */
    public static function schema(): SchemaBuilder
    {
        return static::capsule()->getDatabaseManager()->connection(static::$currentSlug)->getSchemaBuilder();
    }

    /**
     * Get a query builder for the given table name.
     * The plugin db_prefix for the current slug is prepended automatically.
     *
     * @throws RuntimeException if ORM::boot() has not been called.
     */
    public static function table(string $table): QueryBuilder
    {
        return static::capsule()->getDatabaseManager()->connection(static::$currentSlug)->table($table);
    }

    /**
     * Resolve the named connection slug for a model class using the namespace map.
     *
     * Walks the registered namespace prefixes (longest first, so a more specific
     * sub-namespace beats a parent namespace) and returns the slug whose prefix
     * matches the given class name. Returns null if no namespace was registered or
     * no prefix matches — in that case Model::getConnection() falls back to the
     * per-model $ormSlug property for backward compatibility.
     *
     * @param string $class Fully-qualified class name (e.g. from `static::class`).
     * @return string|null  Plugin slug, or null if no match.
     */
    public static function resolveSlugForClass(string $class): ?string
    {
        if (empty(static::$namespaceMap)) {
            return null;
        }

        // Sort longest namespace first — most specific match wins.
        $map = static::$namespaceMap;
        uksort($map, static fn(string $a, string $b): int => strlen($b) - strlen($a));

        foreach ($map as $namespace => $slug) {
            if (str_starts_with($class, rtrim($namespace, '\\') . '\\') || $class === $namespace) {
                return $slug;
            }
        }

        return null;
    }

    /**
     * Get the raw Capsule manager instance.
     *
     * @throws RuntimeException if ORM::boot() has not been called.
     */
    public static function capsule(): Capsule
    {
        if (static::$capsule === null) {
            throw new RuntimeException(
                'ORM not booted. Call ORM::boot($config) before using the database.'
            );
        }

        return static::$capsule;
    }
}
