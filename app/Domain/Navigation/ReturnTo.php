<?php

namespace App\Domain\Navigation;

/**
 * Where the user came from, carried in the `back` URL parameter of the page they went on
 * to (a bet opened from the bets list, Statistics or Charts). Only a relative URL of one of
 * the pages the user can come back from is accepted, so the parameter can't be used to
 * send anyone to another site.
 */
final class ReturnTo
{
    public const PARAM = 'back';

    private const BETS = '/bets';

    /**
     * The pages one can come back from, with what a link back to them says: a bets list
     * (with its tab, search, filters, order and page), Statistics or Charts (with their
     * range and filters).
     */
    private const LABELS = [
        self::BETS => 'Back to bets',
        '/statistics' => 'Back to statistics',
        '/charts' => 'Back to charts',
    ];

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

        return isset(self::LABELS[$parts['path'] ?? '']) ? $url : null;
    }

    /**
     * What a link back to the URL says, "Back to bets" for one that can't be returned to.
     */
    public static function label(?string $url): string
    {
        return self::LABELS[self::path($url) ?? self::BETS];
    }

    /**
     * Whether the URL is one of a page about the bets (Statistics, Charts), not a bets list.
     */
    public static function isReport(?string $url): bool
    {
        return ! in_array(self::path($url), [null, self::BETS], true);
    }

    private static function path(?string $url): ?string
    {
        $url = self::sanitize($url);

        return $url === null ? null : (string) parse_url($url, PHP_URL_PATH);
    }
}
