<?php

use TicketWiseAI\Framework\Application;
use TicketWiseAI\Framework\Http\Response;
use TicketWiseAI\Framework\View\View;
use TicketWiseAI\Framework\Support\Str;
use Illuminate\Database\Capsule\Manager as Capsule;

if (!function_exists('wpillar_app')) {
    /**
     * Get the Application instance for the given plugin slug.
     *
     * Always pass a slug in multi-plugin setups. Calling wpillar_app() with no
     * argument returns whichever plugin's instance booted last — that is
     * non-deterministic when two or more WP Pillar plugins are active.
     *
     * Preferred in service providers: use $this->app (injected instance) instead.
     */
    function wpillar_app(string $slug = ''): Application
    {
        return $slug !== '' ? Application::getInstance($slug) : Application::current();
    }
}

if (!function_exists('wpillar_config')) {
    /**
     * Get a config value for the given plugin slug.
     *
     * Always pass a slug in multi-plugin setups:
     *   wpillar_config('ticketwise-ai', 'rest_namespace')
     *
     * Calling wpillar_config() with no slug reads from whichever plugin booted
     * last — non-deterministic when multiple WP Pillar plugins are active.
     * Inside service providers, use $this->app->getConfig($key) instead.
     *
     * @param string      $slugOrKey  Plugin slug (multi-plugin) OR config key (single-plugin legacy).
     * @param string|null $key        Config key when $slugOrKey is a slug; null to get full config.
     * @param mixed       $default    Returned when the key is missing or no app has booted.
     */
    function wpillar_config(string $slugOrKey = '', ?string $key = null, mixed $default = null): mixed
    {
        try {
            // Two-arg form: wpillar_config('my-plugin', 'rest_namespace') — multi-plugin safe.
            if ($key !== null) {
                return Application::getInstance($slugOrKey)->getConfig($key) ?? $default;
            }
            // One-arg legacy form: wpillar_config('rest_namespace') — single-plugin only.
            return Application::current()->getConfig($slugOrKey) ?? $default;
        } catch (\Throwable) {
            return $default;
        }
    }
}

if (!function_exists('wpillar_response')) {
    /**
     * Get the fully-qualified Response class name for static method access.
     * Usage: wpillar_response()::success([...])
     */
    function wpillar_response(): string
    {
        return Response::class;
    }
}

if (!function_exists('wpillar_view')) {
    /**
     * Render a PHP template file and return the output as a string.
     */
    function wpillar_view(string $template, array $data = []): string
    {
        return View::render($template, $data);
    }
}

if (!function_exists('wpillar_db')) {
    /**
     * Get the Eloquent Capsule manager instance.
     * ORM::boot() must have been called before this is useful.
     */
    function wpillar_db(): Capsule
    {
        return new Capsule();
    }
}

if (!function_exists('wpillar_str')) {
    /**
     * Get the fully-qualified Str class name for static helper access.
     * Usage: wpillar_str()::slug('Hello World')
     */
    function wpillar_str(): string
    {
        return Str::class;
    }
}

if (!function_exists('wpillar_request')) {
    /**
     * Wrap a WP_REST_Request in the framework Request object.
     * Typically called inside a route callback:
     *   wpillar_request($wp_request)->input('name')
     */
    function wpillar_request(\WP_REST_Request $wp_request): \TicketWiseAI\Framework\Http\Request
    {
        return new \TicketWiseAI\Framework\Http\Request($wp_request);
    }
}
