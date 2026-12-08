<?php

namespace App\Support\Maps;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The coordinates in a Google Maps link, as owners and admins paste them on a place (`map_link`):
 * `?q=lat,lng`, `?ll=lat,lng`, a place's `!3dlat!4dlng` pin, `/@lat,lng,zoom`. Short links (maps.app.goo.gl) are followed once,
 * and only to Google. Anything else gives null: a name instead of numbers, junk, a failed request.
 */
class MapLink
{
    private const SHORT_HOSTS = ['maps.app.goo.gl', 'goo.gl'];

    private const BUDGET_SECONDS = 8;

    private const PAIR = '(-?\d{1,3}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)';

    /** @return array{float, float}|null [latitude, longitude] */
    public static function coordinates(?string $url): ?array
    {
        $url = trim((string) $url);

        if ($url === '') {
            return null;
        }

        if (in_array(parse_url($url, PHP_URL_HOST), self::SHORT_HOSTS, true)) {
            $url = self::follow($url);

            if ($url === null) {
                return null;
            }
        }

        return self::parse($url);
    }

    /** @return array{float, float}|null */
    private static function parse(string $url): ?array
    {
        $decoded = urldecode($url);

        // a place link carries its pin as !3d<lat>!4d<lng>; its @lat,lng is only the middle of the sender's screen
        foreach (['/[?&](?:q|ll|query)='.self::PAIR.'(?:&|$)/', '/!3d(-?\d{1,3}(?:\.\d+)?)!4d(-?\d{1,3}(?:\.\d+)?)/', '/@'.self::PAIR.'/'] as $pattern) {
            if (preg_match($pattern, $decoded, $m)) {
                [$lat, $lng] = [(float) $m[1], (float) $m[2]];

                return abs($lat) <= 90 && abs($lng) <= 180 ? [$lat, $lng] : null;
            }
        }

        return null;
    }

    /**
     * Where a short link lands (up to 5 redirects, read one by one), when every hop stays on Google:
     * a hop elsewhere (an internal address, another site) is never requested.
     */
    private static function follow(string $url): ?string
    {
        // one budget for the whole chain: this runs inside a save, which must not hang on Google
        $deadline = now()->addSeconds(self::BUDGET_SECONDS);

        try {
            for ($hop = 0; $hop < 5; $hop++) {
                $left = (int) ceil(now()->diffInSeconds($deadline, false));

                if (! self::onGoogle($url) || $left <= 0) {
                    return null;
                }

                $location = Http::timeout(min(5, $left))->withoutRedirecting()->head($url)->header('Location');

                if ($location === '') {
                    break;
                }

                $url = $location;
            }
        } catch (Throwable) {
            return null;
        }

        return self::onGoogle($url) ? $url : null;
    }

    private static function onGoogle(string $url): bool
    {
        $host = (string) parse_url($url, PHP_URL_HOST);

        return parse_url($url, PHP_URL_SCHEME) === 'https'
            && (in_array($host, [...self::SHORT_HOSTS, 'google.com'], true) || str_ends_with($host, '.google.com'));
    }
}
