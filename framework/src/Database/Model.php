<?php

declare(strict_types=1);

namespace TicketWiseAI\Framework\Database;

use Illuminate\Database\Eloquent\Model as EloquentModel;

/**
 * WP Pillar base Eloquent model.
 *
 * Plugin models can extend this class directly — no per-plugin BaseModel needed.
 * Just declare 'model_namespace' in config/plugin.php and ORM::boot() will
 * register the namespace → slug mapping automatically.
 *
 * Example (config/plugin.php):
 *   'model_namespace' => 'MyPlugin\\App\\Models'
 *
 * Then every model under that namespace is auto-routed to the correct connection:
 *   class Example extends \TicketWiseAI\Framework\Database\Model { ... }
 *
 * BACKWARD COMPAT — plugins that already have a per-plugin BaseModel:
 *   abstract class BaseModel extends \TicketWiseAI\Framework\Database\Model
 *   {
 *       protected static string $ormSlug = 'my-plugin-slug'; // still works
 *   }
 * $ormSlug is used as a fallback when namespace lookup finds no match.
 */
abstract class Model extends EloquentModel
{
    public $timestamps = true;

    protected $guarded = [];

    /**
     * Backward-compat slug for plugins that override this in a per-plugin BaseModel.
     * Preferred approach: declare 'model_namespace' in config/plugin.php instead.
     */
    protected static string $ormSlug = '';

    /**
     * Always resolve to this plugin's named ORM connection.
     *
     * Overriding getConnection() bypasses EloquentModel::$resolver (the global
     * static set by bootEloquent). This is the isolation mechanism that prevents
     * one WP Pillar plugin's boot() from corrupting another's model queries.
     *
     * Resolution order:
     *   1. Namespace registry — ORM::resolveSlugForClass() maps the model's PHP
     *      namespace to a slug registered via 'model_namespace' in config/plugin.php.
     *      Framework-level: zero per-plugin boilerplate.
     *   2. $ormSlug — backward compat for plugins with a per-plugin BaseModel.
     *   3. null — Capsule 'default' connection (single-plugin setups).
     */
    public function getConnection()
    {
        // Framework-level auto-routing via namespace registry.
        $slug = ORM::resolveSlugForClass(static::class);

        // Backward compat: explicit $ormSlug on a plugin BaseModel.
        if ($slug === null && static::$ormSlug !== '') {
            $slug = static::$ormSlug;
        }

        return ORM::capsule()->getDatabaseManager()->connection($slug);
    }

    /**
     * Get the fully-prefixed table name for this model.
     * Useful when referencing the table name in raw schema operations.
     */
    public static function getTableName(): string
    {
        return (new static())->getTable();
    }
}
