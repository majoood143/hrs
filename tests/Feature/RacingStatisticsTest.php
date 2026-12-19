<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\FakesRacingSource;
use Tests\TestCase;

/** The season statistics on the website and in the app's API, from the source's (faked) Statistics lists. */
class RacingStatisticsTest extends TestCase
{
    use FakesRacingSource;

    private const API = '/api/v1/racing/statistics';

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareRacingSite();
        $this->fakeRacingSource();
    }

    public function test_the_api_ranks_by_prize_money_wins_and_win_rate(): void
    {
        $this->getJson(self::API)->assertOk()
            ->assertJsonPath('data.0.name', 'Madhmoon (OM)')
            ->assertJsonPath('data.0.rank', 1)
            ->assertJsonPath('data.0.places', [6, 0, 0, 0, 0])
            ->assertJsonPath('data.0.win_rate', 100)
            ->assertJsonPath('data.0.prize_money.amount', '28800.000')
            ->assertJsonPath('data.1.name', 'Falaah (FR)')
            ->assertJsonPath('meta.total', 8)
            ->assertJsonPath('meta.totals.wins', 23)
            ->assertJsonPath('meta.totals.runs', 58)
            ->assertJsonPath('meta.totals.prize_money.amount', '107712.000')
            ->assertJsonPath('meta.season', '26/27');

        $this->getJson(self::API.'?sort=wins')->assertOk()
            ->assertJsonPath('data.0.name', 'Madhmoon (OM)') // as many wins as the next, more prize money
            ->assertJsonPath('data.1.name', 'Aloqab (GB)')
            ->assertJsonPath('data.2.name', 'Gilyan (FR)');

        // Falaah's one win from three runs is no 33% rank
        $this->getJson(self::API.'?sort=win_rate')->assertOk()
            ->assertJsonPath('data.1.name', 'Aloqab (GB)')
            ->assertJsonPath('data.7.name', 'Falaah (FR)')
            ->assertJsonPath('data.7.rank', null)
            ->assertJsonPath('meta.min_runs', 5);
    }

    public function test_prize_per_run_ranks_only_those_with_enough_runs(): void
    {
        $this->getJson(self::API.'?sort=prize_per_run')->assertOk()
            ->assertJsonPath('data.0.name', 'Madhmoon (OM)')
            ->assertJsonPath('data.0.prize_per_run.amount', '4800.000')
            ->assertJsonPath('data.1.name', 'Dawi (FR)') // 8,810 from 5 runs
            ->assertJsonPath('data.1.prize_per_run.amount', '1762.000')
            ->assertJsonPath('data.7.name', 'Falaah (FR)') // 5,617 a run, but from 3 runs
            ->assertJsonPath('data.7.rank', null);
    }

    public function test_the_highlights_name_the_unbeaten_the_consistent_the_waiting_and_the_busiest(): void
    {
        $highlights = collect($this->getJson(self::API)->assertOk()->json('meta.highlights'))->keyBy('key');

        $this->assertSame(['unbeaten', 'consistent', 'waiting', 'busiest'], $highlights->keys()->all());
        $this->assertSame(['Madhmoon (OM)', 'Won all 6 runs'], [$highlights['unbeaten']['name'], $highlights['unbeaten']['text']]);
        $this->assertSame('In the first three in 100% of 6 runs', $highlights['consistent']['text']);
        $this->assertSame(['Dawi (FR)', '2 second places and no win'], [$highlights['waiting']['name'], $highlights['waiting']['text']]);
        $this->assertSame(['Alshily S.B. (OM)', '10 runs'], [$highlights['busiest']['name'], $highlights['busiest']['text']]);

        // the same whatever the order or the name asked for
        $this->assertSame($highlights->values()->all(), $this->getJson(self::API.'?sort=wins&q=aloqab')->json('meta.highlights'));
    }

    public function test_milestones_are_the_closest_career_wins_in_the_current_season_only(): void
    {
        // career wins of the fixture: 300, 207, 199, 169
        $milestones = fn (string $query) => collect($this->getJson(self::API."?entity=jockey{$query}")->assertOk()->json('meta.highlights'))->where('key', 'milestone')->values();

        $this->assertCount(1, $milestones(''));
        $this->assertSame('Muanis bin Salim Al Siyabi', $milestones('')[0]['name']);
        $this->assertSame('199 wins since 2011, 1 away from 200', $milestones('')[0]['text']);
        $this->assertCount(0, $milestones('&season=25/26'));
        $this->assertCount(0, $milestones('&season=all'));
        $this->assertCount(0, $milestones('&breed=pa'));
    }

    public function test_a_name_is_found_in_either_language_and_keeps_its_rank(): void
    {
        $this->getJson(self::API.'?q='.urlencode('العقاب'))->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Aloqab (GB)')
            ->assertJsonPath('data.0.rank', 5)
            ->assertJsonPath('meta.totals.wins', 23);

        $this->getJson(self::API.'?q=aloqab', ['Accept-Language' => 'ar'])->assertOk()->assertJsonPath('data.0.name', 'العقاب(بريطانيا)');
    }

    public function test_only_known_seasons_and_breeds_reach_the_source(): void
    {
        $this->getJson(self::API.'?entity=trainer&season=25/26&breed=pa')->assertOk()->assertJsonPath('meta.season', '25/26');
        $this->assertSame(1, $this->sentCount('getTrainerStats&jqgrid=true&breed=PA&season=25/26'));

        $this->getJson(self::API.'?entity=owner&season=all')->assertOk()->assertJsonPath('meta.season', 'all');
        $this->assertSame(1, $this->sentCount('getOwnerStats&jqgrid=true&breed=TB,PA&season=&'));

        $this->getJson(self::API.'?season=DROP')->assertOk()->assertJsonPath('meta.season', '26/27');
        $this->assertSame(0, $this->sentCount('DROP'));

        $this->getJson(self::API.'?entity=xx&breed=xx&sort=xx')->assertUnprocessable()->assertJsonValidationErrors(['entity', 'breed', 'sort']);
    }

    public function test_a_season_without_runs_yet_opens_the_one_before(): void
    {
        $this->replaceRacingFake(fn (Request $r) => str_contains(urldecode($r->url()), 'season=26/27')
            ? Http::response('{"TOTAL":0,"RECORDS":0,"PAGE":0,"ROWS":""}')
            : null);
        $this->fakeRacingSource();

        $this->getJson(self::API)->assertOk()->assertJsonPath('meta.season', '25/26')->assertJsonCount(8, 'data');
        $this->getJson(self::API.'?season=26/27')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_the_leaders_are_the_first_of_each_list(): void
    {
        $this->getJson(self::API.'/leaders')->assertOk()
            ->assertJsonPath('data.season', '26/27')
            ->assertJsonPath('data.leaders.*.entity', ['horse', 'jockey', 'trainer', 'owner'])
            ->assertJsonPath('data.leaders.0.row.name', 'Madhmoon (OM)')
            ->assertJsonPath('data.leaders.1.row.name', 'Al Moatasem bin Said Al Balushi');
    }

    public function test_the_website_page(): void
    {
        $this->get('/racing/statistics')->assertOk()
            ->assertSee('Season Statistics')
            ->assertSee('Madhmoon (OM)')
            ->assertSee('/racing/horse/4553', false)
            ->assertSee('28,800')
            ->assertSee('Season highlights')
            ->assertSee('Won all 6 runs');

        $this->get('/racing/statistics?entity=jockey&sort=win_rate&season=all')->assertOk()
            ->assertSee('/racing/jockey/20', false)
            ->assertSee('at least 20 runs');

        $this->get('/racing/statistics?lang=ar')->assertOk()->assertSee('إحصائيات الموسم')->assertSee('مضمون (عمان)');
        $this->get('/racing/statistics?lang=en&entity[]=x&season[]=x&breed=zz&sort=zz&q[]=a&page=-5')->assertOk()->assertSee('Madhmoon (OM)');
        $this->get('/racing/statistics?lang=en&q=zzzz')->assertOk()->assertSee('No results found')->assertDontSee('Season highlights');
    }

    public function test_the_warm_command_means_no_visitor_waits(): void
    {
        $this->artisan('racing:warm')->expectsOutputToContain('Season statistics 26/27 (ar): cached.')->assertSuccessful();
        $sent = $this->sentCount('Stats&jqgrid');

        $this->getJson(self::API.'/leaders')->assertOk();
        $this->getJson(self::API.'?season=all', ['Accept-Language' => 'ar'])->assertOk();

        $this->assertSame($sent, $this->sentCount('Stats&jqgrid'));
    }

    public function test_an_outage_is_a_503_in_the_app_and_a_message_on_the_website(): void
    {
        $this->replaceRacingFake(fn () => Http::response('down', 500));

        $this->getJson(self::API)->assertStatus(503)->assertJsonPath('code', 'racing_unavailable');
        $this->getJson(self::API.'/leaders')->assertStatus(503);
        $this->get('/racing/statistics')->assertOk()->assertSee('temporarily unavailable');
    }
}
