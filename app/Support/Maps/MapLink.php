<?php

namespace App\Support\Maps;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The coordinates in a Google Maps link, as owners and admins paste them on a place (`map_link`):
 * `?q=lat,lng`, `?ll=lat,lng`, `/@lat,lng,zoom`. Short links (maps.app.goo.gl) are followed once,
 * and only to Google. Anything else gives null: a name instead of numbers, junk, a failed request.
 */
class MapLink
{
    private const SHORT_HOSTS = ['maps.app.goo.gl', 'goo.gl'];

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

        foreach (['/[?&](?:q|ll|query)='.self::PAIR.'(?:&|$)/', '/@'.self::PAIR.'/'] as $pattern) {
            if (preg_match($pattern, $decoded, $m)) {
                [$lat, $lng] = [(float) $m[1], (float) $m[2]];

                return abs($lat) <= 90 && abs($lng) <= 180 ? [$lat, $lng] : null;
            }
        }

        return null;
    }

    /** Where a short link lands (up to 5 redirects, read one by one), when that is a Google page. */
    private static function follow(string $url): ?string
    {
        try {
            for ($hop = 0; $hop < 5; $hop++) {
                $location = Http::timeout(5)->withoutRedirecting()->head($url)->header('Location');

                if ($location === '') {
                    break;
                }

                $url = $location;
            }
        } catch (Throwable) {
            return null;
        }

        $host = (string) parse_url($url, PHP_URL_HOST);

        return $host === 'google.com' || str_ends_with($host, '.google.com') ? $url : null;
    }
}
