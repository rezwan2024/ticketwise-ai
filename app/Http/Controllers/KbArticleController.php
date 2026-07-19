<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Http\Controllers;

if (!defined('ABSPATH')) {
    exit;
}

use TicketWiseAI\App\Models\KbArticle;
use TicketWiseAI\Framework\Http\Request;
use TicketWiseAI\Framework\Http\Response;

class KbArticleController
{
    public function index(Request $request): \WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $search   = sanitize_text_field($request->input('search', ''));
        $category = sanitize_text_field($request->input('category', ''));

        $query = KbArticle::query()->orderBy('created_at', 'desc');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('url', 'like', "%{$search}%")
                  ->orWhere('tags', 'like', "%{$search}%");
            });
        }

        if ($category !== '') {
            $query->where('category', $category);
        }

        $articles = $query->get();

        // Summary grouped by category
        $byCategory = KbArticle::query()
            ->selectRaw('category, COUNT(*) as count')
            ->groupBy('category')
            ->get()
            ->map(fn ($r) => [
                'category' => $r->category ?: 'Uncategorised',
                'count'    => (int) $r->count,
            ])
            ->toArray();

        return Response::success([
            'articles'    => $articles->map(fn ($a) => $this->fmt($a))->toArray(),
            'by_category' => $byCategory,
            'total'       => $articles->count(),
        ]);
    }

    public function store(Request $request): \WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $title    = sanitize_text_field($request->input('title', ''));
        $url      = esc_url_raw($request->input('url', ''));
        $content  = sanitize_textarea_field($request->input('content', ''));
        $category = sanitize_text_field($request->input('category', ''));
        $tags     = sanitize_text_field($request->input('tags', ''));
        $crawlNow = (bool) $request->input('crawl_now', false);

        if ($title === '') {
            return Response::error('Title is required.', 422);
        }

        $article = KbArticle::create([
            'title'    => $title,
            'url'      => $url ?: null,
            'content'  => $content ?: null,
            'category' => $category ?: null,
            'tags'     => $tags ?: null,
        ]);

        if ($crawlNow && $article->url) {
            $article = $this->performCrawl($article);
        }

        return Response::success($this->fmt($article));
    }

    public function update(Request $request): \WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id      = (int) $request->input('id');
        $article = KbArticle::find($id);

        if (!$article) {
            return Response::error('Article not found.', 404);
        }

        $recrawl = (bool) $request->input('recrawl', false);

        if ($recrawl) {
            if (!$article->url) {
                return Response::error('No URL to crawl — add a URL first.', 422);
            }
            $article = $this->performCrawl($article);
        } else {
            $title    = sanitize_text_field($request->input('title', $article->title));
            $url      = esc_url_raw($request->input('url', $article->url ?? ''));
            $content  = sanitize_textarea_field($request->input('content', $article->content ?? ''));
            $category = sanitize_text_field($request->input('category', $article->category ?? ''));
            $tags     = sanitize_text_field($request->input('tags', $article->tags ?? ''));

            if ($title === '') {
                return Response::error('Title is required.', 422);
            }

            $article->title    = $title;
            $article->url      = $url ?: null;
            $article->content  = $content ?: null;
            $article->category = $category ?: null;
            $article->tags     = $tags ?: null;
            $article->save();
        }

        return Response::success($this->fmt($article));
    }

    public function destroy(Request $request): \WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::error('Access denied.', 403);
        }

        $id      = (int) $request->input('id');
        $article = KbArticle::find($id);

        if (!$article) {
            return Response::error('Article not found.', 404);
        }

        $article->delete();

        return Response::success(['deleted' => true]);
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    private function performCrawl(KbArticle $article): KbArticle
    {
        $response = wp_remote_get($article->url, [
            'timeout'    => 15,
            'user-agent' => 'TicketWise AI KB Crawler/1.0',
        ]);

        if (!is_wp_error($response)) {
            $html = wp_remote_retrieve_body($response);
            // Strip all HTML tags, collapse whitespace
            $text = wp_strip_all_tags($html, true);
            $text = (string) preg_replace('/\s+/', ' ', $text);
            $article->content         = trim($text);
            $article->last_crawled_at = gmdate('Y-m-d H:i:s');
            $article->save();
        }

        return $article;
    }

    private function fmt(KbArticle $a): array
    {
        return [
            'id'             => (int)    $a->id,
            'title'          => (string) $a->title,
            'url'            => (string) ($a->url ?? ''),
            'category'       => (string) ($a->category ?? ''),
            'tags'           => (string) ($a->tags ?? ''),
            'has_content'    => !empty($a->content),
            'content_length' => $a->content ? mb_strlen($a->content) : 0,
            'last_crawled_at'=> $a->last_crawled_at ? (string) $a->last_crawled_at : null,
            'created_at'     => (string) $a->created_at,
            'updated_at'     => (string) $a->updated_at,
        ];
    }
}
