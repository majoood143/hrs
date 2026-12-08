<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Country;
use App\Models\Region;
use App\Models\Stable;
use Database\Seeders\CitySeeder;
use Database\Seeders\OmanStablesSeeder;
use Database\Seeders\RegionSeeder;
use Database\Seeders\StableServiceSeeder;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\PreparesStableBookings;
use Tests\TestCase;

/** The stables of Oman: added once, what is already there is kept. */
class OmanStablesSeederTest extends TestCase
{
    use PreparesStableBookings;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareStableBookings();
        Http::preventStrayRequests();
        Country::query()->firstOrCreate(['en_name' => 'Oman'], ['ar_name' => 'عمان']);
        (new RegionSeeder)->run();
        (new CitySeeder)->run();
        (new StableServiceSeeder)->run();
    }

    public function test_it_adds_the_stables_once_and_keeps_what_is_there(): void
    {
        $mutamez = $this->existing('almutamez', ['phone' => '96896124508', 'ar_description' => 'نص المالك']);
        // registered by its owner under another slug, with the phone typed without the country code
        $mojo = $this->existing('mojo', ['phone' => '77741333']);
        $before = Stable::count();

        (new OmanStablesSeeder)->run();

        $this->assertSame($before + 42, Stable::count());
        $this->assertSame(3, Stable::where('is_active', false)->count());
        $this->assertSame('نص المالك', $mutamez->refresh()->ar_description);
        $this->assertNotNull($mutamez->en_description);
        $this->assertSame(23.6909499, $mutamez->latitude);
        $this->assertNull($mojo->refresh()->en_description);

        $sabqi = Stable::active()->where('slug', 'al-sabqi-equestrian')->sole();
        $this->assertSame('Bawshar', $sabqi->city->en_name);
        $this->assertSame('Muscat', $sabqi->region->en_name);
        $this->assertEqualsCanonicalizing(['Riding Lessons', 'Beach & Trail Rides'], $sabqi->services->pluck('en_name')->all());
        $this->assertFalse($sabqi->acceptsBookings());

        $sabqi->update(['phone' => null]);
        (new OmanStablesSeeder)->run();

        $this->assertSame($before + 42, Stable::count());
        $this->assertNull($sabqi->refresh()->phone);
    }

    public function test_the_page_shows_opening_hours_only_when_known(): void
    {
        (new OmanStablesSeeder)->run();

        $this->get(route('stables.show', 'al-mahir-equestrian-stable'))->assertOk()->assertSee(__('stables.opening_hours'))->assertSee('10:00');
        $this->get(route('stables.show', 'sand-ranch'))->assertOk()->assertDontSee(__('stables.opening_hours'));
    }

    private function existing(string $slug, array $attributes): Stable
    {
        $city = City::query()->where('en_name', 'Seeb')->firstOrFail();

        return Stable::query()->create($attributes + [
            'slug' => $slug, 'en_name' => $slug, 'ar_name' => $slug, 'city_id' => $city->id, 'region_id' => $city->region_id,
            'country_id' => Region::query()->whereKey($city->region_id)->value('country_id'),
        ]);
    }
}
