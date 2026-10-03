<?php

namespace Tests\Unit;

use App\Support\OriginPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OriginPolicyTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function allowedProvider(): array
    {
        return [
            'exact' => ['https://shop.example.com', 'https://shop.example.com'],
            'case-insensitive pattern' => ['https://SHOP.example.com', 'https://shop.example.com'],
            'case-insensitive origin' => ['https://shop.example.com', 'https://SHOP.EXAMPLE.COM'],
            'explicit port' => ['http://localhost:5174', 'http://localhost:5174'],
            'default https port in pattern' => ['https://shop.example.com:443', 'https://shop.example.com'],
            'default https port in origin' => ['https://shop.example.com', 'https://shop.example.com:443'],
            'default http port' => ['http://shop.example.com:80', 'http://shop.example.com'],
            'wildcard one level' => ['https://*.example.com', 'https://a.example.com'],
            'wildcard many levels' => ['https://*.example.com', 'https://a.b.example.com'],
            'wildcard with port' => ['http://*.example.com:8080', 'http://x.example.com:8080'],
        ];
    }

    #[DataProvider('allowedProvider')]
    public function test_it_allows_matching_origins(string $pattern, string $origin): void
    {
        $this->assertTrue(OriginPolicy::allows([$pattern], $origin));
    }

    /** @return array<string, array{string, string}> */
    public static function deniedProvider(): array
    {
        return [
            'other scheme' => ['https://shop.example.com', 'http://shop.example.com'],
            'other port' => ['http://localhost:5174', 'http://localhost:3000'],
            'port in origin only' => ['http://localhost', 'http://localhost:5174'],
            'port in pattern only' => ['http://localhost:5174', 'http://localhost'],
            'sibling host' => ['https://shop.example.com', 'https://evil.example.com'],
            'suffix trick' => ['https://example.com', 'https://evilexample.com'],
            'wildcard suffix trick' => ['https://*.example.com', 'https://evilexample.com'],
            'wildcard as a prefix of another domain' => ['https://*.example.com', 'https://example.com.evil.com'],
            'wildcard does not match the apex' => ['https://*.example.com', 'https://example.com'],
            'wildcard needs the same scheme' => ['https://*.example.com', 'http://a.example.com'],
            'origin with trailing slash' => ['https://shop.example.com', 'https://shop.example.com/'],
            'origin with a path' => ['https://shop.example.com', 'https://shop.example.com/page'],
            'origin with userinfo' => ['https://shop.example.com', 'https://user@shop.example.com'],
            'the literal null origin' => ['https://shop.example.com', 'null'],
            'empty origin' => ['https://shop.example.com', ''],
            'garbage origin' => ['https://shop.example.com', 'not an origin'],
            'other protocol' => ['https://shop.example.com', 'ftp://shop.example.com'],
            'origin that is itself a wildcard' => ['https://*.example.com', 'https://*.example.com'],
            'pattern with trailing slash never matches' => ['https://shop.example.com/', 'https://shop.example.com'],
            'wildcard on a bare TLD' => ['https://*.com', 'https://a.com'],
            'wildcard on an IP' => ['https://*.127.0.0.1', 'https://a.127.0.0.1'],
            'invalid port' => ['http://localhost:70000', 'http://localhost:70000'],
            'port zero' => ['http://localhost:0', 'http://localhost:0'],
        ];
    }

    #[DataProvider('deniedProvider')]
    public function test_it_denies_everything_else(string $pattern, string $origin): void
    {
        $this->assertFalse(OriginPolicy::allows([$pattern], $origin));
    }

    public function test_it_fails_closed_without_patterns_or_origin(): void
    {
        $this->assertFalse(OriginPolicy::allows(null, 'https://shop.example.com'));
        $this->assertFalse(OriginPolicy::allows([], 'https://shop.example.com'));
        $this->assertFalse(OriginPolicy::allows(['https://shop.example.com'], null));
    }

    public function test_it_ignores_malformed_patterns_but_still_honours_valid_ones(): void
    {
        $patterns = ['garbage', 42, null, 'https://shop.example.com/', 'https://shop.example.com'];

        $this->assertTrue(OriginPolicy::allows($patterns, 'https://shop.example.com'));
        $this->assertFalse(OriginPolicy::allows($patterns, 'https://other.example.com'));
    }

    public function test_it_matches_any_of_several_patterns(): void
    {
        $patterns = ['https://a.example.com', 'https://*.b.example.com'];

        $this->assertTrue(OriginPolicy::allows($patterns, 'https://a.example.com'));
        $this->assertTrue(OriginPolicy::allows($patterns, 'https://x.b.example.com'));
        $this->assertFalse(OriginPolicy::allows($patterns, 'https://c.example.com'));
    }

    public function test_it_validates_patterns(): void
    {
        $this->assertTrue(OriginPolicy::isValidPattern('https://shop.example.com'));
        $this->assertTrue(OriginPolicy::isValidPattern('https://*.example.com'));
        $this->assertTrue(OriginPolicy::isValidPattern('http://localhost:5174'));

        $this->assertFalse(OriginPolicy::isValidPattern('shop.example.com'));
        $this->assertFalse(OriginPolicy::isValidPattern('https://shop.example.com/'));
        $this->assertFalse(OriginPolicy::isValidPattern('https://*.com'));
        $this->assertFalse(OriginPolicy::isValidPattern('https://*'));
        $this->assertFalse(OriginPolicy::isValidPattern(''));
    }
}
