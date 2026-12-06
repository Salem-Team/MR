<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Normalizes in-app notification JSON (DB `data` column + broadcasts) for safe display and navigation.
 * Defense in depth alongside Vue text interpolation.
 */
final class NotificationPayloadSanitizer
{
    private const ALLOWED_TYPES = ['success', 'info', 'warning', 'error', 'activity', 'system', 'security'];

    private const ALLOWED_PRIORITIES = ['low', 'normal', 'high', 'critical'];

    /**
     * @param  array<string, mixed>  $data  Decoded notification payload
     * @return array{type: string, title: string, message: string, action_url: ?string, action_label: string, meta: array, priority: string, icon: ?string}
     */
    public static function fromStoredArray(array $data): array
    {
        $type = $data['type'] ?? 'activity';
        $type = is_string($type) && in_array($type, self::ALLOWED_TYPES, true) ? $type : 'activity';

        $priority = $data['priority'] ?? 'normal';
        $priority = is_string($priority) && in_array($priority, self::ALLOWED_PRIORITIES, true) ? $priority : 'normal';

        $icon = $data['icon'] ?? null;
        $icon = is_string($icon) ? self::sanitizeIconKey($icon) : null;

        $meta = $data['meta'] ?? [];
        $meta = is_array($meta) ? $meta : [];

        return [
            'type' => $type,
            'title' => self::plainText($data['title'] ?? '', 500),
            'message' => self::plainText($data['message'] ?? '', 2000),
            'action_url' => self::actionUrl($data['action_url'] ?? null),
            'action_label' => self::plainText($data['action_label'] ?? '', 160),
            'meta' => $meta,
            'priority' => $priority,
            'icon' => $icon,
        ];
    }

    public static function plainText(mixed $value, int $maxChars): string
    {
        $s = is_string($value) ? $value : (is_scalar($value) ? (string) $value : '');
        $s = strip_tags($s);
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '';
        $s = trim(preg_replace('/\s+/u', ' ', $s) ?? '');
        if ($maxChars < 1) {
            return '';
        }
        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            if (mb_strlen($s) > $maxChars) {
                return mb_substr($s, 0, $maxChars);
            }

            return $s;
        }
        if (strlen($s) > $maxChars) {
            return substr($s, 0, $maxChars);
        }

        return $s;
    }

    public static function actionUrl(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $s = trim(strip_tags((string) $value));
        if ($s === '') {
            return null;
        }
        $lower = strtolower($s);
        if (preg_match('#^(javascript:|data:|vbscript:|file:|mailto:|tel:)#i', $lower)) {
            return null;
        }
        if (str_starts_with($s, '//')) {
            return null;
        }

        // In-app relative path (Inertia-safe)
        if (str_starts_with($s, '/')) {
            return self::truncateUrlString($s);
        }

        // Absolute http(s): only same host as app.url (blocks open redirects / phishing)
        if (! preg_match('#^https?://#i', $s)) {
            return null;
        }

        $trustedHost = self::trustedApplicationHost();
        if ($trustedHost === null) {
            return null;
        }

        $parts = parse_url($s);
        if ($parts === false || empty($parts['host'])) {
            return null;
        }

        $targetHost = strtolower((string) $parts['host']);
        if (! self::hostsAreEquivalentForNotifications($targetHost, $trustedHost)) {
            return null;
        }

        return self::truncateUrlString($s);
    }

    private static function trustedApplicationHost(): ?string
    {
        try {
            if (! function_exists('app') || ! app()->bound('config')) {
                return null;
            }
            $url = (string) config('app.url', '');
            if ($url === '') {
                return null;
            }
            $host = parse_url($url, PHP_URL_HOST);

            return is_string($host) && $host !== '' ? strtolower($host) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Treat common local dev hostnames as one bucket so http://localhost vs http://127.0.0.1 still works.
     */
    private static function hostsAreEquivalentForNotifications(string $targetHost, string $trustedHost): bool
    {
        if ($targetHost === $trustedHost) {
            return true;
        }

        $local = ['localhost', '127.0.0.1', '[::1]'];

        return in_array($targetHost, $local, true) && in_array($trustedHost, $local, true);
    }

    private static function truncateUrlString(string $s): string
    {
        if (function_exists('mb_strlen') && mb_strlen($s) > 2048) {
            return mb_substr($s, 0, 2048);
        }
        if (strlen($s) > 2048) {
            return substr($s, 0, 2048);
        }

        return $s;
    }

    private static function sanitizeIconKey(string $icon): ?string
    {
        $icon = trim($icon);
        if ($icon === '' || strlen($icon) > 120) {
            return null;
        }
        if (! preg_match('/^[\w\-:.]+$/', $icon)) {
            return null;
        }

        return $icon;
    }
}
