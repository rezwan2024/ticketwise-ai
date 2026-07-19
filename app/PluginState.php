<?php

declare(strict_types=1);

namespace TicketWiseAI\App;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Lightweight plugin-state holder for TicketWise AI.
 *
 * Replaces TicketWiseAI\Framework\Application as TW's config/boot registry so that
 * TW never touches WP Notes' (or any other WP Pillar plugin's) Application singleton.
 */
class PluginState
{
    private static ?self $instance = null;
    private array $config          = [];
    private bool  $booted          = false;

    private function __construct() {}

    public static function getInstance(): static
    {
        if (static::$instance === null) {
            static::$instance = new static();
        }
        return static::$instance;
    }

    public function setConfig(array $config): void
    {
        $this->config = $config;
    }

    /** Returns the full config array when $key is null, or a single value by key. */
    public function getConfig(?string $key = null): mixed
    {
        if ($key === null) {
            return $this->config;
        }
        return $this->config[$key] ?? null;
    }

    public function isBooted(): bool
    {
        return $this->booted;
    }

    public function markBooted(): void
    {
        $this->booted = true;
    }
}
