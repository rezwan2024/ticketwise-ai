<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

use TicketWiseAI\App\Http\Policies\AdminPolicy;
use TicketWiseAI\Framework\Http\Router;

/**
 * TicketWise AI REST API — all routes under ticketwise-ai/v1/
 *
 * Security contract (enforced automatically by the Router):
 *   - Every authenticated route verifies X-WP-Nonce before the callback runs.
 *   - AdminPolicy::authorize() checks current_user_can('manage_options').
 *   - Controllers must ALSO call current_user_can('manage_options') per security.md §1.
 *
 * Handler format: 'ControllerClass@method'
 * Namespace prefix 'App\Http\Controllers\' is prepended by the Router automatically.
 *
 * Total routes: 60 — grouped by resource to match requirements.md section order.
 */
$router = new Router('ticketwise-ai/v1', 'TicketWiseAI\\App\\Http\\Controllers\\');

// ── Settings ─────────────────────────────────────────────────────────────────
// Phase 2.4 — must be built first; every other page depends on the API key.

$router->get(  '/settings',                  'SettingsController@index',         AdminPolicy::class);
$router->post( '/settings',                  'SettingsController@store',         AdminPolicy::class);
$router->post( '/settings/test-connection',  'SettingsController@testConnection', AdminPolicy::class);

// ── Dashboard ─────────────────────────────────────────────────────────────────

$router->get('/dashboard/summary', 'DashboardController@summary', AdminPolicy::class);

// ── Ticket Analysis ───────────────────────────────────────────────────────────

$router->get(   '/tickets',                               'TicketController@index',           AdminPolicy::class);
$router->post(  '/tickets',                               'TicketController@store',           AdminPolicy::class);
$router->get(   '/tickets/(?P<id>\d+)',                   'TicketController@show',            AdminPolicy::class);
$router->put(   '/tickets/(?P<id>\d+)',                   'TicketController@update',          AdminPolicy::class);
$router->delete('/tickets/(?P<id>\d+)',                   'TicketController@destroy',         AdminPolicy::class);
$router->get(   '/tickets/(?P<id>\d+)/conversations',     'TicketController@conversations',   AdminPolicy::class);
$router->post(  '/tickets/(?P<id>\d+)/conversations',     'TicketController@newConversation', AdminPolicy::class);

// ── Ticket Log ────────────────────────────────────────────────────────────────

$router->get(   '/ticket-log',             'TicketLogController@index',   AdminPolicy::class);
$router->post(  '/ticket-log',             'TicketLogController@store',   AdminPolicy::class);
$router->get(   '/ticket-log/(?P<id>\d+)', 'TicketLogController@show',    AdminPolicy::class);
$router->put(   '/ticket-log/(?P<id>\d+)', 'TicketLogController@update',  AdminPolicy::class);
$router->delete('/ticket-log/(?P<id>\d+)', 'TicketLogController@destroy', AdminPolicy::class);

// ── QA Reviews ────────────────────────────────────────────────────────────────

$router->get(   '/qa-reviews',             'QaReviewController@index',   AdminPolicy::class);
$router->post(  '/qa-reviews',             'QaReviewController@store',   AdminPolicy::class);
$router->delete('/qa-reviews/(?P<id>\d+)', 'QaReviewController@destroy', AdminPolicy::class);

// ── PROD Issues ───────────────────────────────────────────────────────────────

$router->get(   '/prod-issues',                               'ProdIssueController@index',           AdminPolicy::class);
$router->post(  '/prod-issues',                               'ProdIssueController@store',           AdminPolicy::class);
$router->put(   '/prod-issues/(?P<id>\d+)',                   'ProdIssueController@update',          AdminPolicy::class);
$router->delete('/prod-issues/(?P<id>\d+)',                   'ProdIssueController@destroy',         AdminPolicy::class);
$router->get(   '/prod-issues/(?P<id>\d+)/conversations',     'ProdIssueController@conversations',   AdminPolicy::class);
$router->post(  '/prod-issues/(?P<id>\d+)/conversations',     'ProdIssueController@newConversation', AdminPolicy::class);

// ── Conversations + Messages (shared across Tickets, PROD, Study Tickets) ─────

$router->patch( '/conversations/(?P<id>\d+)',          'ConversationController@update',       AdminPolicy::class);
$router->delete('/conversations/(?P<id>\d+)',          'ConversationController@destroy',      AdminPolicy::class);
$router->get(  '/conversations/(?P<id>\d+)/messages', 'ConversationController@messages',     AdminPolicy::class);
$router->post( '/conversations/(?P<id>\d+)/messages', 'ConversationController@sendMessage',  AdminPolicy::class);
$router->patch('/messages/(?P<id>\d+)/rating',        'ConversationController@updateRating', AdminPolicy::class);

// ── Jira Escalations ──────────────────────────────────────────────────────────

$router->get(   '/jira-escalations',             'JiraEscalationController@index',   AdminPolicy::class);
$router->post(  '/jira-escalations',             'JiraEscalationController@store',   AdminPolicy::class);
$router->put(   '/jira-escalations/(?P<id>\d+)', 'JiraEscalationController@update',  AdminPolicy::class);
$router->delete('/jira-escalations/(?P<id>\d+)', 'JiraEscalationController@destroy', AdminPolicy::class);

// ── Study Tickets ─────────────────────────────────────────────────────────────

$router->get(   '/study-tickets',                             'StudyTicketController@index',          AdminPolicy::class);
$router->post(  '/study-tickets',                             'StudyTicketController@store',          AdminPolicy::class);
$router->get(   '/study-tickets/(?P<id>\d+)',                 'StudyTicketController@show',           AdminPolicy::class);
$router->put(   '/study-tickets/(?P<id>\d+)',                 'StudyTicketController@update',         AdminPolicy::class);
$router->delete('/study-tickets/(?P<id>\d+)',                 'StudyTicketController@destroy',        AdminPolicy::class);
$router->post(  '/study-tickets/(?P<id>\d+)/conversations',   'StudyTicketController@newConversation', AdminPolicy::class);

// ── Task Projects ─────────────────────────────────────────────────────────────

$router->get(   '/task-projects',             'TaskProjectController@index',   AdminPolicy::class);
$router->post(  '/task-projects',             'TaskProjectController@store',   AdminPolicy::class);
$router->delete('/task-projects/(?P<id>\d+)', 'TaskProjectController@destroy', AdminPolicy::class);

// ── Tasks ─────────────────────────────────────────────────────────────────────

$router->get(   '/tasks',                             'TaskController@index',         AdminPolicy::class);
$router->post(  '/tasks',                             'TaskController@store',         AdminPolicy::class);
$router->put(   '/tasks/(?P<id>\d+)',                 'TaskController@update',        AdminPolicy::class);
$router->delete('/tasks/(?P<id>\d+)',                 'TaskController@destroy',       AdminPolicy::class);
$router->get(   '/tasks/(?P<id>\d+)/comments',        'TaskCommentController@index',  AdminPolicy::class);
$router->post(  '/tasks/(?P<id>\d+)/comments',        'TaskCommentController@store',  AdminPolicy::class);

// ── AI Agents ─────────────────────────────────────────────────────────────────

$router->get(   '/system-prompts',             'SystemPromptController@index',   AdminPolicy::class);
$router->post(  '/system-prompts',             'SystemPromptController@store',   AdminPolicy::class);
$router->get(   '/system-prompts/(?P<id>\d+)', 'SystemPromptController@show',    AdminPolicy::class);
$router->put(   '/system-prompts/(?P<id>\d+)', 'SystemPromptController@update',  AdminPolicy::class);
$router->delete('/system-prompts/(?P<id>\d+)', 'SystemPromptController@destroy', AdminPolicy::class);

// ── Knowledge Base ────────────────────────────────────────────────────────────

$router->get(   '/kb-articles',             'KbArticleController@index',   AdminPolicy::class);
$router->post(  '/kb-articles',             'KbArticleController@store',   AdminPolicy::class);
$router->put(   '/kb-articles/(?P<id>\d+)', 'KbArticleController@update',  AdminPolicy::class);
$router->delete('/kb-articles/(?P<id>\d+)', 'KbArticleController@destroy', AdminPolicy::class);

// ── Scorecard Entries ─────────────────────────────────────────────────────────

$router->get(   '/scorecard-entries',             'ScorecardEntryController@index',   AdminPolicy::class);
$router->post(  '/scorecard-entries',             'ScorecardEntryController@store',   AdminPolicy::class);
$router->put(   '/scorecard-entries/(?P<id>\d+)', 'ScorecardEntryController@update',  AdminPolicy::class);
$router->delete('/scorecard-entries/(?P<id>\d+)', 'ScorecardEntryController@destroy', AdminPolicy::class);

// ── Rocks ─────────────────────────────────────────────────────────────────────

$router->get(   '/rocks',                         'RockController@index',                  AdminPolicy::class);
$router->post(  '/rocks',                         'RockController@store',                  AdminPolicy::class);
$router->post(  '/rocks/calculate-from-scorecard','RockController@calculateFromScorecard', AdminPolicy::class);
$router->put(   '/rocks/(?P<id>\d+)',             'RockController@update',                 AdminPolicy::class);
$router->delete('/rocks/(?P<id>\d+)',             'RockController@destroy',                AdminPolicy::class);

// ── Rock Entries ──────────────────────────────────────────────────────────────

$router->post(  '/rock-entries',             'RockEntryController@store',   AdminPolicy::class);
$router->delete('/rock-entries/(?P<id>\d+)', 'RockEntryController@destroy', AdminPolicy::class);

// ── API Cost Log ──────────────────────────────────────────────────────────────

$router->get('/api-cost-log', 'ApiCostLogController@index', AdminPolicy::class);

// ── Google Sheets sync ────────────────────────────────────────────────────────

$router->get( '/google/auth-url',        'ScorecardSyncController@authUrl',    AdminPolicy::class);
$router->post('/scorecard-entries/sync', 'ScorecardSyncController@sync',       AdminPolicy::class);
$router->post('/google/disconnect',      'ScorecardSyncController@disconnect', AdminPolicy::class);

// Google OAuth callback is public (no nonce/auth — Google redirects here).
// publicGet() was added in WP Pillar v1.1; fall back to register_rest_route()
// for compatibility when an older WP Pillar version is loaded by another plugin.
if (method_exists($router, 'publicGet')) {
    $router->publicGet('/google/callback', 'ScorecardSyncController@callback');
} else {
    register_rest_route('ticketwise-ai/v1', '/google/callback', [
        'methods'             => \WP_REST_Server::READABLE,
        'callback'            => static function (\WP_REST_Request $wpRequest) {
            $request    = new \TicketWiseAI\Framework\Http\Request($wpRequest);
            $controller = new \App\Http\Controllers\ScorecardSyncController($request);
            $controller->callback($request);
        },
        'permission_callback' => '__return_true',
    ]);
}
