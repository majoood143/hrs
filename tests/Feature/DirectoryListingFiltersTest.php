<?php

namespace Tests\Feature;

use App\Models\TransferPost;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\PreparesMobileApi;
use Tests\Concerns\PreparesMobileApiDirectory;
use Tests\Concerns\PreparesSiteLayout;
use Tests\TestCase;

/**
 * The website's directory boards filter through the same model scopes as the mobile API
 * (filteredBy()/sortedBy() on Farrier, TransferPost and FiltersDirectoryPlaces).
 */
class DirectoryListingFiltersTest extends TestCase
{
    use PreparesMobileApi;
    use PreparesMobileApiDirectory;
    use PreparesSiteLayout;

    /** @var array<string, int> */
    private array $ids;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareSiteLayout();
        $this->prepareMobileApi();
        $this->prepareDirectoryTables();
        $this->ids = $this->seedLocations();
    }

    public function test_the_farriers_board_filters_by_specialty_and_sorts_by_price(): void
    {
        $this->row('farriers', ['en_name' => 'Hoof Hero', 'specialty' => 'Corrective', 'price' => 50, 'status' => 'active']);
        $this->row('farriers', ['en_name' => 'Trim Master', 'specialty' => 'Barefoot', 'price' => 20, 'status' => 'active']);

        $this->get(route('farriers.index', ['specialty' => 'corrective']))->assertOk()->assertSee('Hoof Hero')->assertDontSee('Trim Master');
        $this->get(route('farriers.index', ['sort' => 'price_asc']))->assertOk()->assertSeeInOrder(['Trim Master', 'Hoof Hero']);
    }

    public function test_the_transfer_board_filters_by_type_and_hides_past_dates(): void
    {
        $this->row('transfer_posts', ['type' => 'offer', 'transfer_date' => now()->addDay()->toDateString(), 'capacity' => 7, 'from_city_id' => $this->ids['seeb'], 'to_city_id' => $this->ids['bawshar'], 'status' => 'active']);
        $this->row('transfer_posts', ['type' => 'request', 'transfer_date' => now()->addDays(2)->toDateString(), 'capacity' => 9, 'from_city_id' => $this->ids['bawshar'], 'to_city_id' => $this->ids['seeb'], 'status' => 'active']);

        $page = $this->get(route('transfer-board.index', ['type' => 'request']))->assertOk();

        $this->assertSame(1, substr_count($page->getContent(), route('transfer-board.show', 2)));
        $this->assertSame(0, substr_count($page->getContent(), route('transfer-board.show', 1)));
    }

    public function test_a_transfer_is_gone_once_its_day_has_passed_in_oman_not_in_utc(): void
    {
        // 22:00 UTC on the 12th is 02:00 on the 13th in Muscat
        $this->travelTo(CarbonImmutable::parse('2026-11-12 22:00:00', 'UTC'));
        $this->row('transfer_posts', ['type' => 'offer', 'transfer_date' => '2026-11-12', 'capacity' => 1, 'from_city_id' => $this->ids['seeb'], 'to_city_id' => $this->ids['bawshar'], 'status' => 'active']);
        $this->row('transfer_posts', ['type' => 'offer', 'transfer_date' => '2026-11-13', 'capacity' => 1, 'from_city_id' => $this->ids['seeb'], 'to_city_id' => $this->ids['bawshar'], 'status' => 'active']);

        $this->assertSame(['2026-11-13'], TransferPost::query()->visible()->get()->map(fn (TransferPost $post) => $post->transfer_date->toDateString())->all());
    }

    public function test_the_place_boards_filter_by_type_and_service(): void
    {
        foreach (['clinics' => ['clinic', 'pharmacy'], 'centers' => ['training', 'breeding'], 'shops' => ['tack', 'equipment']] as $board => [$typeA, $typeB]) {
            $singular = substr($board, 0, -1);
            $service = $this->row("{$singular}_services", ['en_name' => "Service of {$board}", 'applies_to' => null]);
            $a = $this->row($board, ['en_name' => "Alpha {$board}", 'slug' => "alpha-{$board}", 'type' => $typeA, 'is_active' => true]);
            $this->row($board, ['en_name' => "Beta {$board}", 'slug' => "beta-{$board}", 'type' => $typeB, 'is_active' => true]);
            $this->row("{$singular}_{$singular}_service", ["{$singular}_id" => $a, "{$singular}_service_id" => $service]);

            $this->get(route("{$board}.index", ['type' => $typeB]))->assertOk()->assertSee("Beta {$board}")->assertDontSee("Alpha {$board}");
            $this->get(route("{$board}.index", ['service_id' => $service]))->assertOk()->assertSee("Alpha {$board}")->assertDontSee("Beta {$board}");
        }

        $this->row('stables', ['en_name' => 'Zed Stables', 'slug' => 'zed', 'is_active' => true]);
        $this->row('stables', ['en_name' => 'Ace Stables', 'slug' => 'ace', 'is_active' => true]);
        $this->row('stables', ['en_name' => 'Waiting Stables', 'slug' => 'waiting', 'is_active' => true, 'approval_status' => 'pending']);

        $this->get(route('stables.index'))->assertOk()->assertSeeInOrder(['Ace Stables', 'Zed Stables'])->assertDontSee('Waiting Stables');
    }

    public function test_the_place_boards_show_a_map_and_sort_nearest_first(): void
    {
        $place = fn (string $name, ?float $lat, ?float $lng) => $this->row('stables', [
            'en_name' => $name, 'ar_name' => $name, 'slug' => strtolower(str_replace(' ', '-', $name)),
            'latitude' => $lat, 'longitude' => $lng, 'is_active' => true, 'city_id' => $this->ids['seeb'], 'country_id' => $this->ids['oman'],
        ]);
        $place('Alpha Far', 17.0194, 54.0897);
        $place('Bravo Nowhere', null, null);
        $place('Charlie Near', 23.60, 58.40);

        $map = $this->get(route('stables.index', ['view' => 'map']))->assertOk()
            ->assertSee('data-places-map', false)
            ->assertSee(trans_choice('places.no_location', 1, ['count' => 1]));
        $points = json_decode(html_entity_decode((string) str($map->getContent())->between("data-places='", "'")), true);
        $this->assertEqualsCanonicalizing(['Alpha Far', 'Charlie Near'], array_column($points, 'name'));
        $this->assertSame(route('stables.show', 'charlie-near'), collect($points)->firstWhere('name', 'Charlie Near')['url']);

        $this->get(route('stables.index', ['sort' => 'nearest', 'lat' => 23.588, 'lng' => 58.383]))->assertOk()
            ->assertSeeInOrder(['Charlie Near', '2.2 km', 'Alpha Far', 'Bravo Nowhere'])
            ->assertSee(__('places.sort_nearest'));

        // the app's WebView: the map alone, without the board around it
        $this->get(route('stables.index', ['view' => 'map']), ['User-Agent' => 'Mozilla/5.0 MuhraApp/1.3.0'])->assertOk()
            ->assertSee('data-places-map', false)
            ->assertDontSee('data-board-filters', false);

        $this->get(route('clinics.index', ['view' => 'map']))->assertOk()->assertSee('data-places-map', false);

        // a new filter keeps the map and the position
        $page = $this->get(route('clinics.index', ['view' => 'map', 'sort' => 'nearest', 'lat' => 23.588, 'lng' => 58.383]))->getContent();
        $form = (string) str($page)->between('data-board-filters', '</form>');
        foreach (['view' => 'map', 'sort' => 'nearest', 'lat' => '23.588', 'lng' => '58.383'] as $name => $value) {
            $this->assertStringContainsString("name=\"{$name}\" value=\"{$value}\"", $form);
        }
    }

    public function test_the_map_says_when_places_are_left_off_and_skips_online_shops(): void
    {
        // more located places than the map draws: the note says how many are not shown
        $rows = collect(range(1, 502))->map(fn (int $n) => [
            'en_name' => "Clinic {$n}", 'ar_name' => "عيادة {$n}", 'slug' => "clinic-{$n}",
            'latitude' => 23 + $n / 1000, 'longitude' => 58, 'is_active' => true,
        ])->all();
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('clinics')->insert($chunk);
        }

        $this->get(route('clinics.index', ['view' => 'map']))->assertOk()
            ->assertSee(trans_choice('places.over_limit', 2, ['count' => 2, 'shown' => 500]));

        // an online-only shop has no place to pin: it is not "missing" from the map
        $this->row('shops', ['en_name' => 'Web Shop', 'ar_name' => 'متجر', 'slug' => 'web-shop', 'is_online' => true, 'is_active' => true]);
        $this->row('shops', ['en_name' => 'Souq Shop', 'ar_name' => 'سوق', 'slug' => 'souq-shop', 'is_active' => true]);

        $this->get(route('shops.index', ['view' => 'map']))->assertOk()
            ->assertSee(trans_choice('places.no_location', 1, ['count' => 1]));
    }
}
