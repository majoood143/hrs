<?php

namespace Tests\Unit\Maps;

use App\Support\Maps\Distance;
use Illuminate\Http\Request;
use Tests\TestCase;

class DistanceTest extends TestCase
{
    public function test_haversine_between_muscat_and_salalah(): void
    {
        $this->assertEqualsWithDelta(856, Distance::km(23.5880, 58.3829, 17.0194, 54.0897), 5);
        $this->assertSame(0.0, Distance::km(23.5, 58.4, 23.5, 58.4));
    }

    public function test_labels_in_both_languages(): void
    {
        app()->setLocale('en');
        $this->assertSame('4.2 km', Distance::label(4.23));
        $this->assertSame('350 m', Distance::label(0.33));
        $this->assertSame('50 m', Distance::label(0.001));

        app()->setLocale('ar');
        $this->assertSame('4.2 كم', Distance::label(4.23));
        $this->assertSame('350 م', Distance::label(0.33));
    }

    public function test_reads_the_point_from_the_request(): void
    {
        $this->assertSame([23.588, 58.383], Distance::fromRequest(Request::create('/', 'GET', ['lat' => '23.588', 'lng' => '58.383'])));
        $this->assertNull(Distance::fromRequest(Request::create('/', 'GET', ['lat' => '23.588'])));
        $this->assertNull(Distance::fromRequest(Request::create('/', 'GET', ['lat' => '99', 'lng' => '58'])));
        $this->assertNull(Distance::fromRequest(Request::create('/', 'GET', ['lat' => 'x', 'lng' => '58'])));
    }
}
