<?php

namespace App\Support;

/**
 * Decides whether a browser Origin header matches a site's allowed origins.
 *
 * An origin is scheme + host + port with no path ("https://shop.example.com", "http://localhost:5174").
 * A pattern is an origin whose host may start with "*." to match any number of subdomains
 * ("https://*.example.com" matches "https://a.example.com" and "https://a.b.example.com",
 * but not the apex "https://example.com"). Default ports (80/443) are equivalent to no port.
 *
 * Everything unparseable is rejected, on either side: the policy fails closed.
 */
final class OriginPolicy
{
    private const DEFAULT_PORTS = ['http' => 80, 'https' => 443];

    private const PATTERN = '~^(?<scheme>https?)://(?<wildcard>\*\.)?(?<host>[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)*)(?::(?<port>\d{1,5}))?$~i';

    /** @param  array<int, mixed>|null  $patterns */
    public static function allows(?array $patterns, ?string $origin): bool
    {
        if (empty($patterns) || $origin === null) {
            return false;
        }

        $candidate = self::parse($origin);

        if ($candidate === null || $candidate['wildcard']) {
            return false;
        }

        foreach ($patterns as $pattern) {
            $parsed = is_string($pattern) ? self::parse($pattern) : null;

            if ($parsed !== null && self::matches($parsed, $candidate)) {
                return true;
            }
        }

        return false;
    }

    public static function isValidPattern(string $pattern): bool
    {
        return self::parse($pattern) !== null;
    }

    /**
     * @param  array{scheme: string, host: string, port: int, wildcard: bool}  $pattern
     * @param  array{scheme: string, host: string, port: int, wildcard: bool}  $origin
     */
    private static function matches(array $pattern, array $origin): bool
    {
        if ($pattern['scheme'] !== $origin['scheme'] || $pattern['port'] !== $origin['port']) {
            return false;
        }

        if (! $pattern['wildcard']) {
            return $pattern['host'] === $origin['host'];
        }

        return str_ends_with($origin['host'], '.'.$pattern['host']);
    }

    /** @return array{scheme: string, host: string, port: int, wildcard: bool}|null */
    private static function parse(string $value): ?array
    {
        if (! preg_match(self::PATTERN, $value, $m)) {
            return null;
        }

        $scheme = strtolower($m['scheme']);
        $host = strtolower($m['host']);
        $wildcard = $m['wildcard'] !== '';
        $port = isset($m['port']) && $m['port'] !== '' ? (int) $m['port'] : self::DEFAULT_PORTS[$scheme];

        if ($port < 1 || $port > 65535 || strlen($host) > 253) {
            return null;
        }

        if ($wildcard) {
            $labels = explode('.', $host);

            // "*.com" or "*.127.0.0.1" would be far too broad / meaningless.
            if (count($labels) < 2 || ctype_digit(end($labels))) {
                return null;
            }
        }

        return compact('scheme', 'host', 'port', 'wildcard');
    }
}
