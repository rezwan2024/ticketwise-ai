<?php

declare(strict_types=1);

namespace TicketWiseAI\Framework\Http;

use WP_Error;
use WP_REST_Request;

/**
 * Abstract base class for WP Pillar route middleware.
 *
 * Middleware runs inside the REST permission_callback pipeline, after nonce
 * verification and before the controller. Each middleware either passes the
 * request to the next step by calling $next($request), or short-circuits the
 * pipeline by returning false or a WP_Error.
 *
 * Usage — register on a route group:
 *
 *   $router->group(['middleware' => [AdminMiddleware::class, ThrottleMiddleware::class]], function (Router $r) {
 *       $r->get('/items',       'ItemController@index');
 *       $r->post('/items',      'ItemController@store');
 *       $r->delete('/items/(?P<id>\d+)', 'ItemController@destroy');
 *   });
 *
 * Usage — single route:
 *
 *   $router->get('/items', 'ItemController@index', [AdminMiddleware::class]);
 *
 * Example implementation:
 *
 *   class AdminMiddleware extends Middleware
 *   {
 *       public function handle(WP_REST_Request $request, callable $next): bool|WP_Error
 *       {
 *           if (!current_user_can('manage_options')) {
 *               return new WP_Error('forbidden', 'Admins only.', ['status' => 403]);
 *           }
 *           return $next($request);
 *       }
 *   }
 *
 *   class ThrottleMiddleware extends Middleware
 *   {
 *       public function handle(WP_REST_Request $request, callable $next): bool|WP_Error
 *       {
 *           $key = 'throttle_' . get_current_user_id();
 *           if (get_transient($key) >= 60) {
 *               return new WP_Error('too_many_requests', 'Slow down.', ['status' => 429]);
 *           }
 *           set_transient($key, (int) get_transient($key) + 1, 60);
 *           return $next($request);
 *       }
 *   }
 */
abstract class Middleware
{
    /**
     * Handle the incoming REST request.
     *
     * @param WP_REST_Request                          $request The incoming request.
     * @param callable(WP_REST_Request): bool|WP_Error $next    The next middleware or terminal check.
     * @return bool|WP_Error  Return $next($request) to continue, false/WP_Error to deny.
     */
    abstract public function handle(WP_REST_Request $request, callable $next): bool|WP_Error;
}
