<?php

declare(strict_types=1);

namespace TicketWiseAI\Framework\Http;

use InvalidArgumentException;
use WP_Error;
use WP_REST_Request;

/**
 * REST API router — wraps WordPress register_rest_route() with Laravel-style syntax.
 *
 * Authenticated routes (get/post/put/patch/delete): nonce verified on every request.
 * Public routes (publicGet/publicPost/…): no nonce — open to unauthenticated callers.
 *
 * MIDDLEWARE PIPELINE
 * -------------------
 * Middleware classes (extending Middleware) can be stacked on route groups or
 * individual routes. They run in the permission_callback, after nonce verification
 * and before the controller. Each middleware either calls $next($request) to
 * continue or returns false/WP_Error to stop the request.
 *
 * Group usage:
 *   $router->group(['middleware' => [AdminMiddleware::class, ThrottleMiddleware::class]], function (Router $r) {
 *       $r->get('/items',            'ItemController@index');
 *       $r->post('/items',           'ItemController@store');
 *   });
 *
 * Group with prefix:
 *   $router->group(['prefix' => '/admin', 'middleware' => [AdminMiddleware::class]], function (Router $r) {
 *       $r->get('/dashboard', 'DashboardController@index');  // → /admin/dashboard
 *   });
 *
 * Individual route with middleware array:
 *   $router->get('/items', 'ItemController@index', [AdminMiddleware::class]);
 *
 * Backward compat — single Policy string still works:
 *   $router->get('/items', 'ItemController@index', AdminPolicy::class);
 *
 * Nested groups are supported — middleware stacks are merged:
 *   $router->group(['middleware' => [AuthMiddleware::class]], function (Router $r) {
 *       $r->group(['middleware' => [ThrottleMiddleware::class]], function (Router $r) {
 *           $r->get('/items', 'ItemController@index'); // both middleware run
 *       });
 *   });
 */
class Router
{
    /** Middleware classes inherited by all routes registered inside a group() call. */
    private array $groupMiddleware = [];

    /** Route prefix inherited by all routes registered inside a group() call. */
    private string $groupPrefix = '';

    /** Whether routes inside the current group skip nonce verification. */
    private bool $groupPublic = false;

    public function __construct(
        private readonly string $namespace,
        private readonly string $controllers_namespace = 'App\\Http\\Controllers\\'
    ) {}

    // -------------------------------------------------------------------------
    // Route group
    // -------------------------------------------------------------------------

    /**
     * Register a group of routes that share middleware, a prefix, or public status.
     *
     * Options:
     *   'middleware' => string[]  — Middleware class names (must extend Middleware).
     *   'prefix'     => string    — Route prefix prepended to every route in the group.
     *   'public'     => bool      — Skip nonce verification for all routes in the group.
     *
     * Groups can be nested. Middleware stacks and prefixes are merged top-down.
     *
     * @param array{middleware?: string[], prefix?: string, public?: bool} $options
     * @param callable(Router): void $callback
     */
    public function group(array $options, callable $callback): void
    {
        // Snapshot current group state so we can restore it after the callback.
        $previousMiddleware = $this->groupMiddleware;
        $previousPrefix     = $this->groupPrefix;
        $previousPublic     = $this->groupPublic;

        // Merge new options on top of the inherited state (supports nested groups).
        $this->groupMiddleware = array_merge($this->groupMiddleware, $options['middleware'] ?? []);
        $this->groupPrefix     = $this->groupPrefix . ($options['prefix'] ?? '');
        $this->groupPublic     = $options['public'] ?? $this->groupPublic;

        $callback($this);

        // Restore the parent group state.
        $this->groupMiddleware = $previousMiddleware;
        $this->groupPrefix     = $previousPrefix;
        $this->groupPublic     = $previousPublic;
    }

    // -------------------------------------------------------------------------
    // Authenticated routes
    // -------------------------------------------------------------------------

    /**
     * Register a GET route.
     *
     * @param string|string[]|null $middleware  Policy class string (legacy) or array of Middleware classes.
     */
    public function get(string $route, string $handler, string|array|null $middleware = null): void
    {
        $this->register('GET', $route, $handler, $middleware);
    }

    /**
     * Register a POST route.
     *
     * @param string|string[]|null $middleware
     */
    public function post(string $route, string $handler, string|array|null $middleware = null): void
    {
        $this->register('POST', $route, $handler, $middleware);
    }

    /**
     * Register a PUT route.
     *
     * @param string|string[]|null $middleware
     */
    public function put(string $route, string $handler, string|array|null $middleware = null): void
    {
        $this->register('PUT', $route, $handler, $middleware);
    }

    /**
     * Register a PATCH route.
     *
     * @param string|string[]|null $middleware
     */
    public function patch(string $route, string $handler, string|array|null $middleware = null): void
    {
        $this->register('PATCH', $route, $handler, $middleware);
    }

    /**
     * Register a DELETE route.
     *
     * @param string|string[]|null $middleware
     */
    public function delete(string $route, string $handler, string|array|null $middleware = null): void
    {
        $this->register('DELETE', $route, $handler, $middleware);
    }

    // -------------------------------------------------------------------------
    // Public (unauthenticated) routes
    // -------------------------------------------------------------------------

    /**
     * Register a public GET route — no nonce required.
     *
     * @param string|string[]|null $middleware
     */
    public function publicGet(string $route, string $handler, string|array|null $middleware = null): void
    {
        $this->register('GET', $route, $handler, $middleware, requiresNonce: false);
    }

    /**
     * Register a public POST route — no nonce required.
     *
     * @param string|string[]|null $middleware
     */
    public function publicPost(string $route, string $handler, string|array|null $middleware = null): void
    {
        $this->register('POST', $route, $handler, $middleware, requiresNonce: false);
    }

    /**
     * Register a public PUT route — no nonce required.
     *
     * @param string|string[]|null $middleware
     */
    public function publicPut(string $route, string $handler, string|array|null $middleware = null): void
    {
        $this->register('PUT', $route, $handler, $middleware, requiresNonce: false);
    }

    /**
     * Register a public PATCH route — no nonce required.
     *
     * @param string|string[]|null $middleware
     */
    public function publicPatch(string $route, string $handler, string|array|null $middleware = null): void
    {
        $this->register('PATCH', $route, $handler, $middleware, requiresNonce: false);
    }

    /**
     * Register a public DELETE route — no nonce required.
     *
     * @param string|string[]|null $middleware
     */
    public function publicDelete(string $route, string $handler, string|array|null $middleware = null): void
    {
        $this->register('DELETE', $route, $handler, $middleware, requiresNonce: false);
    }

    // -------------------------------------------------------------------------
    // Internal
    // -------------------------------------------------------------------------

    /**
     * Resolve the $middleware argument into (middlewareClasses[], legacyPolicy|null).
     *
     * Accepts:
     *   null                           → no middleware, no policy
     *   'AdminPolicy::class' (string)  → legacy single Policy class (backward compat)
     *   ['Mw1::class', 'Mw2::class']   → array of Middleware class names
     *
     * @return array{0: string[], 1: string|null}  [middlewareClasses, legacyPolicyClass|null]
     */
    private function resolveMiddleware(string|array|null $middleware): array
    {
        if ($middleware === null) {
            return [[], null];
        }

        if (is_string($middleware)) {
            // Backward compat: single string is treated as a legacy Policy class.
            return [[], $middleware];
        }

        // Array: all entries are Middleware class names.
        return [$middleware, null];
    }

    /**
     * Register a route with WordPress REST API.
     *
     * Merges group-level middleware with any route-level middleware, then
     * builds a permission_callback pipeline that runs them in order.
     *
     * @param string|string[]|null $middleware
     */
    private function register(
        string $method,
        string $route,
        string $handler,
        string|array|null $middleware,
        bool $requiresNonce = true
    ): void {
        [$routeMiddleware, $legacyPolicy] = $this->resolveMiddleware($middleware);

        // Merge group middleware (outer) with route middleware (inner).
        $allMiddleware = array_merge($this->groupMiddleware, $routeMiddleware);

        // Group may mark routes as public.
        $nonce = $requiresNonce && !$this->groupPublic;

        register_rest_route($this->namespace, $this->groupPrefix . $route, [
            'methods'             => $method,
            'callback'            => $this->buildCallback($handler),
            'permission_callback' => $this->buildPermissionCallback($allMiddleware, $legacyPolicy, $nonce),
        ]);
    }

    /**
     * Build the route callback that resolves and invokes the controller method.
     * ValidationException is caught here and converted to a 422 response automatically.
     */
    private function buildCallback(string $handler): callable
    {
        [$class, $method] = $this->resolveHandler($handler);
        $controllerClass  = $this->controllers_namespace . $class;

        return function (WP_REST_Request $wpRequest) use ($controllerClass, $method) {
            try {
                $request    = new Request($wpRequest);
                $controller = new $controllerClass($request);

                return $controller->{$method}($request);
            } catch (ValidationException $e) {
                return Response::validationError($e->getErrors());
            }
        };
    }

    /**
     * Build the permission callback with a full middleware pipeline.
     *
     * Execution order for authenticated routes:
     *   1. Nonce verification  — returns 403 WP_Error on failure
     *   2. Middleware pipeline — each class must call $next() or return false/WP_Error
     *   3. Terminal check      — legacy Policy::authorize(), or is_user_logged_in() fallback
     *
     * For public routes ($requiresNonce = false):
     *   Step 1 is skipped. Steps 2–3 still run.
     *
     * @param string[]    $middleware    Middleware class names (extend Middleware).
     * @param string|null $legacyPolicy  Legacy Policy class name for backward compat.
     */
    private function buildPermissionCallback(
        array $middleware,
        ?string $legacyPolicy,
        bool $requiresNonce = true
    ): callable {
        return function (WP_REST_Request $request) use ($middleware, $legacyPolicy, $requiresNonce): bool|WP_Error {
            // Step 1 — Nonce verification.
            if ($requiresNonce && !$this->verifyNonce($request)) {
                return new WP_Error(
                    'invalid_nonce',
                    'Invalid or missing nonce.',
                    ['status' => 403]
                );
            }

            // Step 3 — Terminal check (runs after all middleware passes).
            $terminal = function () use ($legacyPolicy, $requiresNonce): bool|WP_Error {
                if ($legacyPolicy !== null) {
                    $policyInstance = new $legacyPolicy();
                    return $policyInstance->authorize();
                }
                return $requiresNonce ? is_user_logged_in() : true;
            };

            // Step 2 — Build and run the middleware pipeline (right-to-left).
            if (empty($middleware)) {
                return $terminal();
            }

            $pipeline = $terminal;
            foreach (array_reverse($middleware) as $middlewareClass) {
                $next     = $pipeline;
                $pipeline = static function () use ($middlewareClass, $request, $next): bool|WP_Error {
                    return (new $middlewareClass())->handle($request, $next);
                };
            }

            return $pipeline();
        };
    }

    /**
     * Parse a 'ControllerName@methodName' handler string.
     *
     * @return array{0: string, 1: string} [class, method]
     * @throws InvalidArgumentException on invalid format.
     */
    private function resolveHandler(string $handler): array
    {
        $parts = explode('@', $handler, 2);

        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            throw new InvalidArgumentException(
                "Router handler [{$handler}] must use 'ControllerName@methodName' format."
            );
        }

        return $parts;
    }

    /**
     * Verify the WordPress REST API nonce from the X-WP-Nonce request header.
     *
     * SECURITY: This check runs before every controller method on authenticated routes.
     */
    private function verifyNonce(WP_REST_Request $request): bool
    {
        $nonce = $request->get_header('X-WP-Nonce');

        if (empty($nonce)) {
            return false;
        }

        return (bool) wp_verify_nonce($nonce, 'wp_rest');
    }
}
