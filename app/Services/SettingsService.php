<?php

declare(strict_types=1);

namespace TicketWiseAI\App\Services;

if (!defined('ABSPATH')) {
    exit;
}

use TicketWiseAI\App\Models\Setting;

/**
 * Read/write plugin settings from tw_settings.
 *
 * This is the ONLY place in the plugin that reads or writes settings.
 * Never use wp_options. Never access tw_settings directly outside this class.
 *
 * API key handling:
 *   - Stored encrypted (AES-256-CBC) using AUTH_KEY + AUTH_SALT.
 *   - get('anthropic_api_key') returns the decrypted key for internal use.
 *   - all() masks the key — never exposes the raw value to REST responses.
 */
class SettingsService
{
    /** Request-lifetime cache: key → raw stored value (encrypted where applicable). */
    private array $cache       = [];
    private bool  $cacheLoaded = false;

    /**
     * Get a setting value by key.
     *
     * The anthropic_api_key is decrypted transparently so callers receive
     * the usable plaintext key. All other values are returned as stored.
     *
     * @param string $key     Setting key, e.g. 'default_model'.
     * @param mixed  $default Returned when the key does not exist.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $this->loadCache();

        if (!array_key_exists($key, $this->cache)) {
            return $default;
        }

        $value = $this->cache[$key];

        if ($key === 'anthropic_api_key' && !empty($value)) {
            return $this->decrypt($value);
        }

        return $value;
    }

    /**
     * Persist a setting value.
     *
     * The anthropic_api_key is encrypted transparently before storage.
     * Uses Eloquent updateOrCreate — relies on the UNIQUE index on `key`.
     *
     * @param string $key   Setting key — must already exist or will be inserted.
     * @param mixed  $value Setting value; cast to string before storage.
     */
    public function set(string $key, mixed $value): void
    {
        $storedValue = ($key === 'anthropic_api_key' && !empty($value))
            ? $this->encrypt((string) $value)
            : (string) $value;

        Setting::updateOrCreate(
            ['key' => $key],
            ['value' => $storedValue]
        );

        // Invalidate so the next read reflects the new value from DB.
        $this->cacheLoaded = false;
        $this->cache       = [];
    }

    /**
     * Return all settings as a flat key → value array.
     *
     * The anthropic_api_key is masked (sk-ant-...XXXX) — never expose
     * the raw encrypted blob or the decrypted key to REST responses.
     *
     * @return array<string, string>
     */
    public function all(): array
    {
        $this->loadCache();

        $result = $this->cache;

        if (!empty($result['anthropic_api_key'])) {
            $decrypted                   = $this->decrypt($result['anthropic_api_key']);
            $result['anthropic_api_key'] = $this->mask($decrypted);
        }

        return $result;
    }

    // ── Private helpers ──────────────────────────────────────────────────────

    /**
     * Populate the request-level cache from tw_settings.
     * No-ops on subsequent calls within the same request.
     */
    private function loadCache(): void
    {
        if ($this->cacheLoaded) {
            return;
        }

        // pluck('value', 'key') → ['key_name' => 'stored_value', ...]
        $this->cache       = Setting::all(['key', 'value'])->pluck('value', 'key')->all();
        $this->cacheLoaded = true;
    }

    /**
     * Mask an API key for safe display in the Settings UI.
     * Shows only "sk-ant-..." + the last 4 characters.
     */
    private function mask(string $value): string
    {
        if (empty($value)) {
            return '';
        }

        return 'sk-ant-...' . substr($value, -4);
    }

    /**
     * Encrypt a value with AES-256-CBC using AUTH_KEY + AUTH_SALT.
     *
     * Storage format: base64( raw_iv[16] . base64_ciphertext )
     */
    private function encrypt(string $value): string
    {
        $key = AUTH_KEY . AUTH_SALT;
        $iv  = openssl_random_pseudo_bytes(16);
        $enc = openssl_encrypt($value, 'AES-256-CBC', $key, 0, $iv);

        return base64_encode($iv . $enc);
    }

    /**
     * Decrypt a value produced by self::encrypt().
     *
     * Returns an empty string on malformed input or decryption failure
     * so corrupt data never leaks partial secrets.
     */
    private function decrypt(string $value): string
    {
        if (empty($value)) {
            return '';
        }

        $key  = AUTH_KEY . AUTH_SALT;
        $data = base64_decode($value, true);

        // Minimum valid payload: 16-byte IV + at least 1 byte of ciphertext.
        if ($data === false || strlen($data) < 17) {
            return '';
        }

        $iv  = substr($data, 0, 16);
        $enc = substr($data, 16);
        $dec = openssl_decrypt($enc, 'AES-256-CBC', $key, 0, $iv);

        return $dec !== false ? $dec : '';
    }
}
