<?php

namespace Tests\Feature;

use App\Filament\Pages\MobileApp\MobileAppSettings;
use App\Filament\Resources\ContentReportResource;
use App\Filament\Resources\ContentReportResource\Pages\ListContentReports;
use App\Filament\Resources\MobileAnnouncementResource\Pages\CreateMobileAnnouncement;
use App\Filament\Resources\MobileAnnouncementResource\Pages\ListMobileAnnouncements;
use App\Models\ContentReport;
use App\Models\MobileAnnouncement;
use App\Models\SiteSetting;
use App\Support\MobileApp\AppClient;
use App\Support\MobileApp\AppLinks;
use App\Support\MobileApp\MobileAds;
use App\Support\MobileApp\MobileAutoPush;
use App\Support\MobileApp\MobileFeatures;
use App\Support\MobileApp\MobileHighlight;
use App\Support\MobileApp\MobileMaintenance;
use App\Support\MobileApp\MobileOnboarding;
use App\Support\MobileApp\MobilePages;
use App\Support\MobileApp\MobilePosting;
use App\Support\MobileApp\MobileUpdates;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/** Admin → Mobile app: the settings page (features, updates, maintenance, posting), the announcements and the reports. */
class MobileAppAdminTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('site_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('type')->default('text');
            $table->text('value')->nullable();
            $table->string('description')->nullable();
            $table->string('managed_by')->nullable();
            $table->timestamps();
        });
        SiteSetting::clearCache();

        foreach ([
            '2025_10_03_170348_create_activity_log_table',
            '2025_10_03_170349_add_event_column_to_activity_log_table',
            '2025_10_03_170350_add_batch_uuid_column_to_activity_log_table',
            '2026_10_13_120000_create_mobile_announcements_table',
            '2026_11_14_000002_create_app_events_table', // the announcements list shows their popup figures
            '2026_11_01_000002_create_content_reports_table',
            '2026_11_19_000001_add_install_id_to_content_reports',
            '2026_12_08_000001_add_phone_to_content_reports',
            '2026_09_15_100000_create_ad_zones_table',
            '2026_10_18_000001_create_youtube_channel_tables', // the highlighted video reads the watched channels
            '2026_10_23_000001_add_automation_to_youtube_channels',
            '2026_12_18_000001_add_highlight_live_to_youtube_channels',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        Gate::before(fn () => true);
        $this->actingAs(new class(['name' => 'Admin']) extends Authenticatable
        {
            protected $guarded = [];
        });
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_the_settings_page_saves_features_versions_and_maintenance_and_logs_the_change(): void
    {
        Livewire::test(MobileAppSettings::class)
            ->assertSuccessful()
            ->assertFormSet(['features.blog.enabled' => true, 'features.blog.platforms' => ['ios', 'android'], 'features.blog.when_off' => 'hidden'])
            ->fillForm([
                'features.blog.enabled' => false,
                'features.blog.when_off' => 'soon',
                'features.events.platforms' => ['android'],
                'features.events.min_version' => '1.2.0',
                'updates.ios.latest_version' => '1.3.0',
                'updates.ios.min_version' => '1.1.0',
                'updates.ios.app_store_id' => '6741234567',
                'maintenance.enabled' => true,
                'maintenance.messages.en' => 'Back soon',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $ios = new AppClient('ios', '1.0.0');
        $this->assertSame('soon', MobileFeatures::forClient($ios)['blog']);
        $this->assertSame('hidden', MobileFeatures::forClient($ios)['events']);
        $this->assertSame('on', MobileFeatures::forClient(new AppClient('android', '1.2.0'))['events']);
        $this->assertSame('required', MobileUpdates::forClient($ios)['status']);
        $this->assertSame('https://apps.apple.com/app/id6741234567', MobileUpdates::forClient($ios)['store_url']);
        $this->assertSame('Back soon', MobileMaintenance::forClient()['message']);

        $log = DB::table('activity_log')->where('log_name', 'mobile_app')->sole();
        $properties = json_decode($log->properties, true);
        $this->assertTrue($properties['old']['features']['blog']['enabled']);
        $this->assertFalse($properties['attributes']['features']['blog']['enabled']);
    }

    public function test_the_highlighted_video_needs_a_youtube_link_a_title_and_an_end_when_live(): void
    {
        $page = Livewire::test(MobileAppSettings::class)
            ->assertFormSet(['highlight.enabled' => false])
            ->fillForm(['highlight.enabled' => true, 'highlight.live' => true, 'highlight.youtube_url' => 'https://example.com/video'])
            ->call('save')
            ->assertHasFormErrors(['highlight.youtube_url', 'highlight.title.en', 'highlight.ends_at'])
            ->fillForm([
                'highlight.youtube_url' => 'https://www.youtube.com/live/dQw4w9WgXcQ?si=x',
                'highlight.title.en' => 'Race day',
                'highlight.starts_at' => '2026-12-20 16:00',
                'highlight.ends_at' => '2026-12-20 15:00',
            ])
            ->call('save')
            ->assertHasFormErrors(['highlight.ends_at'])
            ->fillForm(['highlight.ends_at' => '2026-12-20 20:00'])
            ->call('save')
            ->assertHasNoFormErrors();

        // typed in Muscat, kept in UTC
        $this->assertSame('2026-12-20 12:00:00', Carbon::parse(MobileHighlight::settings()['starts_at'])->toDateTimeString());
        $this->assertSame('2026-12-20 16:00:00', Carbon::parse(MobileHighlight::settings()['ends_at'])->toDateTimeString());

        // a replay needs no dates
        $page->fillForm(['highlight.live' => false, 'highlight.starts_at' => null, 'highlight.ends_at' => null])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame(['youtube_id' => 'dQw4w9WgXcQ', 'title' => 'Race day', 'live' => false], MobileHighlight::current());
    }

    public function test_a_minimum_above_the_latest_version_or_a_malformed_version_is_refused(): void
    {
        Livewire::test(MobileAppSettings::class)
            ->fillForm(['updates.android.latest_version' => '1.2.0', 'updates.android.min_version' => '1.3.0', 'features.blog.min_version' => 'v2'])
            ->call('save')
            ->assertHasFormErrors(['updates.android.min_version', 'features.blog.min_version']);

        $this->assertNull(SiteSetting::get('mobile.updates'));
    }

    public function test_the_automatic_notifications_tab_switches_sections_and_sets_the_limit(): void
    {
        Livewire::test(MobileAppSettings::class)
            ->assertFormSet(['auto_push.sections.farriers' => false, 'auto_push.daily_cap' => 3])
            ->fillForm(['auto_push.daily_cap' => 0])
            ->call('save')
            ->assertHasFormErrors(['auto_push.daily_cap'])
            ->fillForm(['auto_push.daily_cap' => 5, 'auto_push.sections.farriers' => true, 'auto_push.sections.videos' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(MobileAutoPush::enabled('farriers'));
        $this->assertTrue(MobileAutoPush::enabled('videos'));
        $this->assertFalse(MobileAutoPush::enabled('horses'));
        $this->assertSame(5, MobileAutoPush::dailyCap());
    }

    public function test_the_posting_tab_turns_on_review_and_sets_the_daily_limit(): void
    {
        Livewire::test(MobileAppSettings::class)
            ->assertFormSet(['posting.review' => false, 'posting.daily_limit' => 5])
            ->fillForm(['posting.daily_limit' => 0])
            ->call('save')
            ->assertHasFormErrors(['posting.daily_limit'])
            ->fillForm(['posting.daily_limit' => 3, 'posting.reviewer_phone' => '90000001'])
            ->call('save')
            ->assertHasFormErrors(['posting.reviewer_code' => 'required'])
            ->fillForm(['posting.reviewer_code' => '12ab'])
            ->call('save')
            ->assertHasFormErrors(['posting.reviewer_code'])
            ->fillForm(['posting.review' => true, 'posting.daily_limit' => 3, 'posting.reviewer_code' => '246810'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['review' => true, 'daily_limit' => 3, 'reviewer_phone' => '90000001', 'reviewer_code' => '246810'], MobilePosting::settings());
        $this->assertSame('246810', MobilePosting::reviewerCode('96890000001'));
        $this->assertNull(MobilePosting::reviewerCode('96899887766'));
        $this->assertSame('pending', MobilePosting::newPostStatus());

        $log = DB::table('activity_log')->where('log_name', 'mobile_app')->sole();
        $this->assertTrue(json_decode($log->properties, true)['attributes']['posting']['review']);
    }

    public function test_the_onboarding_tab_keeps_up_to_three_slides_with_a_title_in_the_default_language(): void
    {
        $slide = fn (string $en) => ['image' => null, 'title' => ['en' => $en, 'ar' => 'عنوان'], 'text' => ['en' => 'Text', 'ar' => 'نص']];

        Livewire::test(MobileAppSettings::class)
            ->fillForm(['onboarding.enabled' => true, 'onboarding.slides' => [$slide('')]])
            ->call('save')
            ->assertHasFormErrors()
            ->fillForm(['onboarding.slides' => [$slide('One'), $slide('Two')]])
            ->call('save')
            ->assertHasNoFormErrors();

        $settings = MobileOnboarding::settings();
        $this->assertTrue($settings['enabled']);
        $this->assertSame(['One', 'Two'], array_map(fn ($s) => $s['title']['en'], $settings['slides']));
        $this->assertSame('نص', $settings['slides'][1]['text']['ar']);
    }

    public function test_the_pages_tab_lists_published_pages_in_order_once_each(): void
    {
        Schema::create('cms_pages', function (Blueprint $table) {
            $table->id();
            $table->json('title')->nullable();
            $table->string('slug');
            $table->boolean('is_homepage')->default(false);
            $table->string('status')->default('published');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });
        $files = DB::table('cms_pages')->insertGetId(['title' => json_encode(['en' => 'Files', 'ar' => 'ملفات']), 'slug' => 'files']);
        $about = DB::table('cms_pages')->insertGetId(['title' => json_encode(['en' => 'About', 'ar' => 'من نحن']), 'slug' => 'about']);

        Livewire::test(MobileAppSettings::class)
            ->fillForm(['pages' => [['page_id' => $files, 'placement' => 'more'], ['page_id' => $files, 'placement' => 'services']]])
            ->call('save')
            ->assertHasFormErrors()
            ->fillForm(['pages' => [['page_id' => $about, 'placement' => 'both'], ['page_id' => $files, 'placement' => 'more']]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame([['page_id' => $about, 'placement' => 'both'], ['page_id' => $files, 'placement' => 'more']], MobilePages::settings());
    }

    public function test_the_ad_zones_tab_picks_a_zone_per_placement_from_the_active_ones(): void
    {
        $zone = DB::table('ad_zones')->insertGetId(['name' => json_encode(['en' => 'App banner', 'ar' => 'بانر التطبيق']), 'slug' => 'app']);
        DB::table('ad_zones')->insert(['name' => json_encode(['en' => 'Old', 'ar' => 'قديمة']), 'slug' => 'old', 'is_active' => false]);

        Livewire::test(MobileAppSettings::class)
            ->assertFormSet(['ads.home' => null, 'ads.horses' => null])
            ->assertFormFieldExists('ads.transfers', fn ($field) => $field->getOptions() === [$zone => 'App banner'])
            ->fillForm(['ads.horses' => $zone])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['home' => null, 'horses' => $zone, 'tools' => null, 'transfers' => null], MobileAds::settings());
    }

    public function test_reports_list_the_open_ones_and_can_be_marked_resolved(): void
    {
        $open = ContentReport::create(['section' => 'horses-for-sale', 'post_id' => 7, 'reason' => 'fraud', 'details' => 'Deposit first', 'status' => 'open']);
        $done = ContentReport::create(['section' => 'jockeys', 'post_id' => 3, 'reason' => 'spam', 'status' => 'resolved']);

        $this->assertSame('1', ContentReportResource::getNavigationBadge());
        $this->assertStringEndsWith('/horse-sale-posts/7', (string) $open->adminUrl());

        Livewire::test(ListContentReports::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$open])
            ->assertCanNotSeeTableRecords([$done])
            ->callTableAction('resolve', $open);

        $this->assertSame('resolved', $open->fresh()->status);
        $this->assertNull(ContentReportResource::getNavigationBadge());
    }

    public function test_the_website_links_tab_stores_the_apple_team_and_android_fingerprints(): void
    {
        $fingerprint = '14:6D:E9:83:C5:73:06:50:D8:EE:B9:95:2F:34:FC:64:16:A0:83:42:E6:1D:BE:A8:8A:04:96:B2:3F:CF:44:E5';

        Livewire::test(MobileAppSettings::class)
            ->fillForm(['links.apple_team_id' => 'ABC', 'links.android_fingerprints' => 'nope'])
            ->call('save')
            ->assertHasFormErrors(['links.apple_team_id', 'links.android_fingerprints'])
            ->fillForm(['links.apple_team_id' => ' abcde12345 ', 'links.android_fingerprints' => strtolower($fingerprint)])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['apple_team_id' => 'ABCDE12345', 'android_fingerprints' => [$fingerprint]], AppLinks::settings());

        Livewire::test(MobileAppSettings::class)->assertFormSet(['links.android_fingerprints' => $fingerprint]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_an_admin_can_create_an_announcement_and_one_that_cannot_be_closed_needs_a_button(): void
    {
        // the start below is in the future only before 20 October 2026
        Carbon::setTestNow('2026-10-10 08:00:00');

        $form = [
            'en_title' => 'New: tools', 'ar_title' => 'جديد: الأدوات',
            'action_type' => 'none', 'platforms' => ['ios', 'android'], 'frequency' => 'once', 'priority' => 1,
            'dismissible' => false, 'is_active' => true,
        ];

        Livewire::test(CreateMobileAnnouncement::class)
            ->fillForm($form)
            ->call('create')
            ->assertHasFormErrors(['dismissible']);

        Livewire::test(CreateMobileAnnouncement::class)
            ->fillForm(['action_type' => 'screen', 'action_screen' => 'tools_for_sale', 'starts_at' => '2026-10-20 09:00'] + $form)
            ->call('create')
            ->assertHasNoFormErrors();

        $announcement = MobileAnnouncement::query()->sole();
        $this->assertSame('tools_for_sale', $announcement->action_screen);
        // typed in Muscat time, stored in UTC
        $this->assertSame('2026-10-20 05:00:00', $announcement->starts_at->format('Y-m-d H:i:s'));
        $this->assertSame('scheduled', $announcement->status());

        Livewire::test(ListMobileAnnouncements::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$announcement]);
    }
}
