<?php

namespace Tests\Feature;

use App\Filament\Insights\AppTraffic\TrafficChart;
use App\Filament\Insights\AppTraffic\TrafficPlatforms;
use App\Filament\Insights\AppTraffic\TrafficSections;
use App\Filament\Insights\AppTraffic\TrafficStats;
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

    private function event(string $install, string $name, string $at, ?string $screen = null, ?string $platform = 'ios'): void
    {
        AppEvent::query()->create(['install_id' => $install, 'name' => $name, 'screen' => $screen, 'platform' => $platform, 'occurred_at' => $at]);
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
        $this->event('a', 'screen_viewed', '2026-12-07 09:00:00', '/horses/13');

        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);
            Livewire::test(AppTrafficPage::class)->assertSuccessful()->assertSeeLivewire(TrafficStats::class);
            Livewire::test(TrafficStats::class)->assertSee(__('admin_widgets.traffic.today'));
            Livewire::test(TrafficChart::class)->assertSuccessful();
            Livewire::test(TrafficPlatforms::class)->assertSee(__('admin_widgets.traffic.ios'));
            Livewire::test(TrafficSections::class)->assertSee(__('admin_mobile_app.features.horses_for_sale'));
        }
    }
}
