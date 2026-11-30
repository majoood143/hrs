<?php

namespace Tests\Feature\Places;

use App\Models\Clinic;
use App\Models\Stable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\PreparesMobileApi;
use Tests\Concerns\PreparesMobileApiDirectory;
use Tests\TestCase;

/** A place's map pin comes from the map link pasted on it; an admin can type it instead. */
class PlaceCoordinatesTest extends TestCase
{
    use PreparesMobileApi;
    use PreparesMobileApiDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareMobileApi();
        $this->prepareDirectoryTables();
        Http::preventStrayRequests();
        activity()->disableLogging(); // the stable's activity log is not what is tested here
    }

    public function test_the_pin_follows_the_map_link(): void
    {
        $stable = $this->stable('https://maps.google.com/?q=23.6705,58.1891');
        $this->assertSame([23.6705, 58.1891], [$stable->latitude, $stable->longitude]);

        // a new link that cannot be read: the old pin would be wrong, so it goes
        $stable->update(['map_link' => 'https://maps.google.com/?q=Somewhere']);
        $this->assertNull($stable->fresh()->latitude);
        $this->assertNull($stable->fresh()->longitude);
    }

    public function test_typed_numbers_win_and_stay_while_the_link_is_unchanged(): void
    {
        $stable = $this->stable('https://maps.google.com/?q=Somewhere');
        $stable->update(['latitude' => 20.5, 'longitude' => 57.25]);
        $stable->update(['en_name' => 'Renamed']);
        $this->assertSame([20.5, 57.25], [$stable->fresh()->latitude, $stable->fresh()->longitude]);

        // link and numbers changed together (the admin form): the numbers typed are kept
        $stable->update(['map_link' => 'https://maps.google.com/?q=23.1,58.1', 'latitude' => 21.0, 'longitude' => 57.0]);
        $this->assertSame([21.0, 57.0], [$stable->fresh()->latitude, $stable->fresh()->longitude]);
    }

    public function test_a_short_link_that_fails_still_saves(): void
    {
        Http::fake(fn () => throw new ConnectionException('timeout'));

        $clinic = Clinic::query()->create(['en_name' => 'Vet', 'slug' => 'vet', 'map_link' => 'https://maps.app.goo.gl/abc']);
        $this->assertTrue($clinic->exists);
        $this->assertNull($clinic->latitude);
    }

    public function test_the_command_fills_places_without_a_pin(): void
    {
        $missing = $this->stable(null);
        Stable::query()->whereKey($missing->id)->update(['map_link' => 'https://maps.google.com/?q=23.5,58.5']);
        $set = $this->stable('https://maps.google.com/?q=22,57');
        Stable::query()->whereKey($set->id)->update(['latitude' => 1, 'longitude' => 1]);

        $this->artisan('places:locate')->expectsOutputToContain('stables: 1')->assertSuccessful();
        $this->assertSame(23.5, $missing->fresh()->latitude);
        $this->assertSame(1.0, $set->fresh()->latitude);

        $this->artisan('places:locate', ['--force' => true])->assertSuccessful();
        $this->assertSame(22.0, $set->fresh()->latitude);
    }

    public function test_the_command_reaches_every_place_past_a_page(): void
    {
        // more than one chunk (1000) of places without a pin: each one located leaves the "no pin" set
        $rows = collect(range(1, 1005))->map(fn (int $n) => [
            'en_name' => "Bulk {$n}", 'slug' => "bulk-{$n}", 'map_link' => 'https://maps.google.com/?q=23.5,58.5',
            'is_active' => true, 'approval_status' => 'approved',
        ])->all();
        foreach (array_chunk($rows, 200) as $chunk) {
            Stable::query()->insert($chunk);
        }

        $this->artisan('places:locate')->assertSuccessful();
        $this->assertSame(0, Stable::query()->whereNull('latitude')->count());
    }

    private function stable(?string $link): Stable
    {
        static $n = 0;
        $n++;

        return Stable::query()->create(['en_name' => "Stable {$n}", 'slug' => "stable-{$n}", 'map_link' => $link]);
    }
}
