<?php

namespace App\Domain\Navigation;

/**
 * Where the user came from, carried in the `back` URL parameter of the page they went on
 * to (a bet opened from the bets list or from Statistics). Only a relative URL of one of
 * the pages the user can come back from is accepted, so the parameter can't be used to
 * send anyone to another site.
 */
final class ReturnTo
{
    public const PARAM = 'back';

    /**
     * The pages one can come back from: a bets list (with its tab, search, filters, order
     * and page) or Statistics (with its range and filters).
     */
    private const PATHS = ['/bets', '/statistics'];

    private const MAX_LENGTH = 2000;

    /**
     * The URL if it is a relative URL of a page one can come back to, else null.
     */
    public static function sanitize(mixed $url): ?string
    {
        if (! is_string($url) || $url === '' || strlen($url) > self::MAX_LENGTH) {
            return null;
        }

        if (preg_match('/[\x00-\x20\x7f\\\\]/', $url) === 1 || ! str_starts_with($url, '/') || str_starts_with($url, '//')) {
            return null;
        }

        $parts = parse_url($url);

        if ($parts === false || array_keys(array_diff_key($parts, ['path' => 1, 'query' => 1])) !== []) {
            return null;
        }

        return in_array($parts['path'] ?? '', self::PATHS, true) ? $url : null;
    }

    /**
     * Whether the URL is one of Statistics.
     */
    public static function isStatistics(?string $url): bool
    {
        return self::sanitize($url) !== null && parse_url((string) $url, PHP_URL_PATH) === '/statistics';
    }
}
