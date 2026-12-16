<?php

declare(strict_types=1);

namespace App\Support\Media;

/** Pure syntax and static allowlist checks; not a network/SSRF runtime guard. */
final class SourceDefinitionPolicy
{
    public static function allowsUrl(string $url, string $type, array $profile): bool
    {
        if (($profile['source_type'] ?? null) !== $type || strlen($url) > 2048
            || !preg_match('~\Ahttps://[A-Za-z0-9.-]+(?:/[A-Za-z0-9._\~!$&\x27()+,;=:@/-]*)?\z~D', $url)) {
            return false;
        }
        $parts = parse_url($url);
        if ($parts === false || ($parts['scheme'] ?? null) !== 'https'
            || array_diff(array_keys($parts), ['scheme', 'host', 'path']) !== []) {
            return false;
        }
        $host = strtolower($parts['host'] ?? '');
        if (!filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || !str_contains($host, '.') || str_ends_with($host, '.')
            || filter_var($host, FILTER_VALIDATE_IP) !== false
            || preg_match('/\A[0-9.]+\z/', $host)
            || preg_match('~(?:\A|/)\.{1,2}(?:/|\z)~', $parts['path'] ?? '')) {
            return false;
        }
        $hosts = $profile['hosts'] ?? [];
        return is_array($hosts) && in_array($host, $hosts, true);
    }

    public static function allowsCollector(string $class, string $type, array $profile): bool
    {
        if (($profile['source_type'] ?? null) !== $type
            || strlen($class) > 255
            || !preg_match('/\AApp\\\\[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*\z/', $class)) {
            return false;
        }
        $collectors = $profile['collectors'] ?? [];
        return is_array($collectors) && in_array($class, $collectors, true);
    }

    /** Interim numeric settings only. No credentials, URLs or arbitrary nested values. */
    public static function validSettings(array $settings): bool
    {
        $limits = ['timeout_seconds' => [1, 60], 'min_interval_seconds' => [1, 3600], 'max_days_per_run' => [1, 31]];
        foreach ($settings as $key => $value) {
            if (!isset($limits[$key]) || !is_int($value)
                || $value < $limits[$key][0] || $value > $limits[$key][1]) {
                return false;
            }
        }
        return true;
    }
}
