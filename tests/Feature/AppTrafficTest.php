<?php

namespace Tests\Feature;

use App\Filament\Insights\AppTraffic\TrafficChart;
use App\Filament\Insights\AppTraffic\TrafficPlatforms;
use App\Filament\Insights\AppTraffic\TrafficSections;
use App\Filament\Insights\AppTraffic\TrafficStats;
use App\Filament\Insights\AppTraffic\TrafficVersions;
use App\Filament\Pages\MobileApp\AppTraffic as AppTrafficPage;
use App\Models\AppEvent;
use App\Support\MobileApp\AppTraffic;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Livewire\Livewire;
use Tests\Concerns\PreparesStableBookings;
use Tests\TestCase;

/** Admin → Mobile app → App traffic. */
class AppTrafficTest extends TestCase
{
    use PreparesStableBookings;

    protected function setUp(): void
    {
        parent::setUp();

        config(['cache.default' => 'array']);
        $this->prepareStableBookings();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->travelTo('2026-12-07 10:00:00');
    }

    private function event(string $install, string $name, string $at, ?string $screen = null, ?string $platform = 'ios', ?string $version = null): void
    {
        AppEvent::query()->create(['install_id' => $install, 'name' => $name, 'screen' => $screen, 'platform' => $platform, 'app_version' => $version, 'occurred_at' => $at]);
    }

    public function test_the_report_counts_phones_by_oman_day(): void
    {
        $this->event('a', 'first_open', '2026-12-06 19:00:00');
        $this->event('a', 'screen_viewed', '2026-12-06 19:00:00', '/');            // 23:00 on the 6th in Oman
        $this->event('a', 'screen_viewed', '2026-12-06 20:30:00', '/horses/12');   // 00:30 on the 7th
        $this->event('a', 'screen_viewed', '2026-12-07 09:00:00', '/horses/13');   // the same phone, the same day
        $this->event('b', 'screen_viewed', '2026-12-07 09:00:00', '/directory/places/stables', 'android');
        $this->event('b', 'screen_viewed', '2026-10-20 09:00:00', '/', 'android'); // the 30 days before
        $this->event('preview', 'screen_viewed', '2026-12-07 09:00:00', '/', null); // the web preview is not a phone

        $r = AppTraffic::report();

        $this->assertSame(['2026-11-08', '2026-12-07'], [$r['days'][0], $r['days'][29]]);
        $this->assertSame([1, 2], array_slice($r['active'], -2));
        $this->assertSame([1, 0], array_slice($r['installs'], -2));
        $this->assertSame([2, 1, 1, 0, 4, 1], [$r['phones'], $r['phones_before'], $r['installs_total'], $r['installs_before'], $r['views'], $r['views_before']]);
        $this->assertSame(['ios' => 1, 'android' => 1], $r['platforms']);
        $this->assertSame(2, $r['sections']['admin_mobile_app.features.horses_for_sale']);
        $this->assertSame('admin_mobile_app.features.horses_for_sale', array_key_first($r['sections']));
        $this->assertSame(1, $r['sections']['admin_mobile_app.features.stables']);
    }

    public function test_each_phone_counts_once_under_its_newest_version(): void
    {
        $this->event('a', 'first_open', '2026-12-05 09:00:00', version: '1.9.0');
        $this->event('a', 'screen_viewed', '2026-12-05 09:00:00', '/', version: '1.9.0');
        $this->event('a', 'screen_viewed', '2026-12-06 09:00:00', '/', version: '1.10.0');            // updated: 1.10 is newer than 1.9
        $this->event('b', 'screen_viewed', '2026-12-06 09:00:00', '/', 'android', '1.10.0');
        $this->event('c', 'screen_viewed', '2026-12-06 09:00:00', '/', 'android');                    // no version sent
        $this->event('d', 'screen_viewed', '2026-10-01 09:00:00', '/', 'android', '1.0.0');           // before the period
        $this->event('preview', 'screen_viewed', '2026-12-06 09:00:00', '/', null, '1.10.0');         // not a phone

        $r = AppTraffic::report();

        $this->assertSame([
            ['version' => '1.10.0', 'phones' => 2, 'ios' => 1, 'android' => 1, 'installs' => 0],
            ['version' => '1.9.0', 'phones' => 0, 'ios' => 0, 'android' => 0, 'installs' => 1],
            ['version' => null, 'phones' => 1, 'ios' => 0, 'android' => 1, 'installs' => 0],
        ], $r['versions']);
        $this->assertSame($r['phones'], array_sum(array_column($r['versions'], 'phones')));
    }

    public function test_periods_follow_google_analytics_presets(): void
    {
        $range = fn (string $period, ?string $from = null, ?string $to = null) => array_map(fn ($day) => $day->toDateString(), AppTraffic::range($period, $from, $to));

        $this->assertSame(['2026-12-07', '2026-12-07'], $range('today'));
        $this->assertSame(['2026-12-06', '2026-12-06'], $range('yesterday'));
        $this->assertSame(['2026-12-01', '2026-12-07'], $range('last_7'));
        $this->assertSame(['2026-11-01', '2026-11-30'], $range('last_month'));
        $this->assertSame(['2026-01-01', '2026-12-07'], $range('this_year'));
        $this->assertSame(['2026-11-08', '2026-12-07'], $range('nonsense'));
        // a custom range is put in order, ends today at the latest and keeps its last MAX_DAYS days
        $this->assertSame(['2026-09-01', '2026-12-06'], $range('custom', '2026-12-06', '2026-09-01'));
        $this->assertSame(['2026-12-01', '2026-12-07'], $range('custom', '2026-12-01', '2027-03-01'));
        $this->assertSame(['2025-12-07', '2026-12-07'], $range('custom', '2020-01-01', '2026-12-07'));
        $this->assertSame(['2026-11-08', '2026-12-07'], $range('custom', 'not a date', null));
        foreach (AppTraffic::PERIODS as $period) {
            $this->assertTrue(Lang::hasForLocale('admin_widgets.traffic.periods.'.$period, 'ar'), $period);
        }
    }

    public function test_a_custom_period_is_compared_with_the_days_before_it(): void
    {
        $this->event('a', 'screen_viewed', '2026-12-02 09:00:00', '/');
        $this->event('a', 'screen_viewed', '2026-12-04 09:00:00', '/horses/1'); // after the period
        $this->event('b', 'screen_viewed', '2026-11-30 09:00:00', '/', 'android'); // the 2 days before

        $r = AppTraffic::report('custom', '2026-12-02', '2026-12-03');

        $this->assertSame(['2026-12-02', '2026-12-03'], $r['days']);
        $this->assertSame(['2026-11-30', '2026-12-01'], [$r['previous_first'], $r['previous_last']]);
        $this->assertSame([1, 0], $r['active']);
        $this->assertSame([1, 0], $r['screens']);
        $this->assertSame([1, 1, 1], [$r['phones'], $r['phones_before'], $r['views']]);
        $this->assertSame(['admin_widgets.traffic.home' => 1], $r['sections']);
    }

    public function test_a_period_can_be_compared_with_the_same_days_last_year(): void
    {
        $this->event('a', 'screen_viewed', '2026-12-02 09:00:00', '/');
        $this->event('b', 'screen_viewed', '2025-12-03 09:00:00', '/', 'android'); // a year earlier
        $this->event('c', 'screen_viewed', '2026-11-30 09:00:00', '/');            // the days just before: not counted

        $r = AppTraffic::report('custom', '2026-12-02', '2026-12-03', 'last_year');

        $this->assertSame(['last_year', '2025-12-02', '2025-12-03'], [$r['compare'], $r['previous_first'], $r['previous_last']]);
        $this->assertSame([1, 1, 1], [$r['phones'], $r['phones_before'], $r['views_before']]);
        $this->assertSame('previous', AppTraffic::report('last_7', compare: 'nonsense')['compare']);
        $this->assertSame('2023-02-28', AppTraffic::report('custom', '2024-02-29', '2024-02-29', 'last_year')['previous_first']); // a leap day
    }

    public function test_the_period_exports_as_csv_and_pdf(): void
    {
        $this->actingAs($this->makeAdminUser());
        Gate::before(fn () => true);
        $this->event('a', 'screen_viewed', '2026-12-07 09:00:00', '/horses/13');

        $page = Livewire::test(AppTrafficPage::class)->set('filters.period', 'last_7')->set('filters.compare', 'last_year');
        $page->assertSee(__('admin_widgets.traffic.range', ['period' => '1 Dec 2026 – 7 Dec 2026', 'previous' => '1 Dec 2025 – 7 Dec 2025']));
        $page->callAction('exportDaysCsv')->assertFileDownloaded('app-traffic-days-2026-12-01_2026-12-07.csv');
        $page->callAction('exportSectionsCsv')->assertFileDownloaded('app-traffic-sections-2026-12-01_2026-12-07.csv');
        $page->callAction('exportVersionsCsv')->assertFileDownloaded('app-traffic-versions-2026-12-01_2026-12-07.csv');
        $page->callAction('exportVersionsPdf')->assertFileDownloaded('app-traffic-versions-2026-12-01_2026-12-07.pdf');
        $page->callAction('exportDaysPdf')->assertFileDownloaded('app-traffic-days-2026-12-01_2026-12-07.pdf');
    }

    public function test_routes_map_to_labelled_sections(): void
    {
        $section = fn (?string $screen) => AppTraffic::section($screen);

        $this->assertSame('admin_widgets.traffic.home', $section('/'));
        $this->assertSame('admin_mobile_app.groups.directory', $section('/directory'));
        $this->assertSame($section('/racing/horse/5'), $section('/directory/racing/calendar'));
        $this->assertSame('admin_mobile_app.features.clinics', $section('/places/clinics/some-clinic'));
        $this->assertSame('admin_mobile_app.groups.other', $section('/filters/horses'));
        $this->assertSame('admin_mobile_app.groups.other', $section(null));

        foreach (AppTraffic::SECTIONS as $label) {
            $this->assertTrue(Lang::hasForLocale($label, 'en') && Lang::hasForLocale($label, 'ar'), $label);
        }
    }

    public function test_the_page_is_for_permitted_admins_only(): void
    {
        $this->actingAs($this->makeAdminUser());
        $this->assertFalse(AppTrafficPage::canAccess());

        Gate::before(fn () => true);
        $this->event('a', 'screen_viewed', '2026-12-07 09:00:00', '/horses/13', version: '1.3.0');

        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);
            Livewire::test(AppTrafficPage::class)->assertSuccessful()->assertSeeLivewire(TrafficStats::class);
            Livewire::test(TrafficStats::class)->assertSee(__('admin_widgets.traffic.today'));
            Livewire::test(TrafficChart::class)->assertSuccessful();
            Livewire::test(TrafficPlatforms::class)->assertSee(__('admin_widgets.traffic.ios'));
            Livewire::test(TrafficSections::class)->assertSee(__('admin_mobile_app.features.horses_for_sale'));
            Livewire::test(TrafficVersions::class)->assertSee(__('admin_widgets.traffic.versions_heading'))->assertSee('1.3.0')->assertSee('100%');
            Livewire::test(TrafficVersions::class, ['pageFilters' => ['period' => 'yesterday']])->assertDontSee('1.3.0')->assertSee(__('admin_widgets.traffic.versions_empty'));
        }
    }
}
