<?php

namespace Tests\Unit\Maps;

use App\Support\Maps\MapLink;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Coordinates read from the map link owners and admins paste. */
class MapLinkTest extends TestCase
{
    /** @return array<string, array{?string, ?array{float, float}}> */
    public static function links(): array
    {
        return [
            'q' => ['https://maps.google.com/?q=23.6705,58.1891', [23.6705, 58.1891]],
            'q with space' => ['https://maps.google.com/?q=23.6705,%2058.1891', [23.6705, 58.1891]],
            'll' => ['https://www.google.com/maps?ll=23.5,58.1', [23.5, 58.1]],
            'at' => ['https://www.google.com/maps/place/X/@23.58,58.38,15z', [23.58, 58.38]],
            'the pin, not the screen' => ['https://www.google.com/maps/place/X/@23.681122,58.0182255,16414m/data=!3m1!1e3!4m7!3m6!1s0x3e8d:0x779a!8m2!3d23.6909499!4d58.0741105!16s', [23.6909499, 58.0741105]],
            'negative' => ['https://www.google.com/maps/@-12.5,-45.25,10z', [-12.5, -45.25]],
            'a name' => ['https://maps.google.com/?q=Muscat+Stables', null],
            'out of range' => ['https://maps.google.com/?q=123,58', null],
            'empty' => ['', null],
            'null' => [null, null],
        ];
    }

    #[DataProvider('links')]
    public function test_reads_coordinates_from_a_link(?string $url, ?array $expected): void
    {
        Http::preventStrayRequests();

        $this->assertSame($expected, MapLink::coordinates($url));
    }

    public function test_follows_a_short_link_to_google(): void
    {
        Http::fake(['maps.app.goo.gl/*' => Http::response('', 302, ['Location' => 'https://www.google.com/maps/place/X/@23.6,58.2,15z'])]);
        Http::fake(['www.google.com/*' => Http::response('ok')]);

        $this->assertSame([23.6, 58.2], MapLink::coordinates('https://maps.app.goo.gl/Pne9k74HctuSuafA6'));
    }

    public function test_a_short_link_leaving_google_gives_nothing(): void
    {
        Http::fake([
            'maps.app.goo.gl/*' => Http::response('', 302, ['Location' => 'https://evil.test/@1,2']),
            'evil.test/*' => Http::response('ok'),
        ]);

        $this->assertNull(MapLink::coordinates('https://maps.app.goo.gl/abc'));
    }

    public function test_a_redirect_is_never_followed_off_google(): void
    {
        Http::fake([
            'maps.app.goo.gl/*' => Http::response('', 302, ['Location' => 'http://127.0.0.1/internal']),
            '127.0.0.1/*' => Http::response('', 302, ['Location' => 'https://www.google.com/maps/@23.6,58.2,15z']),
        ]);

        $this->assertNull(MapLink::coordinates('https://maps.app.goo.gl/abc'));
        // the internal address was never asked
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '127.0.0.1'));
    }

    public function test_a_slow_chain_of_redirects_gives_up_after_eight_seconds_in_all(): void
    {
        $this->travelTo(now());
        $hops = 0;
        // every answer takes 3 s and sends on to another Google page
        Http::fake(function () use (&$hops) {
            $hops++;
            $this->travel(3)->seconds();

            return Http::response('', 302, ['Location' => "https://www.google.com/hop{$hops}"]);
        });

        $this->assertNull(MapLink::coordinates('https://maps.app.goo.gl/slow'));
        $this->assertSame(3, $hops);
    }

    public function test_a_short_link_that_fails_gives_nothing(): void
    {
        Http::fake(fn () => throw new ConnectionException('timeout'));

        $this->assertNull(MapLink::coordinates('https://maps.app.goo.gl/abc'));
    }
}
