<?php

namespace Tests\Feature;

use App\Filament\Resources\ShopResource\Pages\CreateShop;
use App\Jobs\AnnounceLiveContent;
use App\Jobs\SendWhatsAppMessage;
use App\Models\CmsPost;
use App\Models\Event;
use App\Models\Farrier;
use App\Models\Shop;
use App\Models\ShopService;
use App\Models\Video;
use App\Services\WhatsApp\BilingualMessage;
use App\Services\WhatsApp\NewPostAlert;
use App\Support\MobileApp\MobileAutoPush;
use App\Support\WhatsAppSettings;
use Filament\Facades\Filament;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\Concerns\PreparesMobileApi;
use Tests\Concerns\PreparesMobileApiDirectory;
use Tests\TestCase;

/** What an admin puts live goes to the admins' WhatsApp and to the groups that ticked it, once. */
class AnnounceLiveContentTest extends TestCase
{
    use PreparesMobileApi;
    use PreparesMobileApiDirectory;

    private const ADMIN = '96891234567';

    private const GROUP = '120363418989202241@g.us';

    /** @var array<string, int> */
    private array $ids;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareMobileApi();
        $this->prepareDirectoryTables();
        $this->withoutVite();
        $this->ids = $this->seedLocations();
        $this->settings();

        Gate::before(fn () => true);
        $this->actingAs(new class(['name' => 'Admin']) extends Authenticatable
        {
            protected $guarded = [];
        });
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        // AnnounceLiveContent itself runs (sync), the messages are only recorded
        Bus::fake([SendWhatsAppMessage::class]);
    }

    private function settings(array $alerts = []): void
    {
        $this->seedApiSettings([
            'site_name_en' => 'HRS', 'site_name_ar' => 'اتش ار اس', 'whatsapp.enabled' => true,
            'whatsapp.recipients' => json_encode([['name' => 'Majid', 'phone' => self::ADMIN]]),
            'whatsapp.groups' => json_encode([['name' => 'Horse lovers', 'jid' => self::GROUP, 'alerts' => WhatsAppSettings::GROUP_ALERTS]]),
            'whatsapp.alerts' => json_encode($alerts),
        ]);
    }

    private function shop(array $attributes = []): Shop
    {
        return Shop::query()->forceCreate($attributes + [
            'en_name' => 'Tack Shop', 'ar_name' => 'متجر العدة', 'slug' => 'tack-shop', 'type' => 'tack', 'phone' => '91112222',
            'country_id' => $this->ids['oman'], 'region_id' => $this->ids['muscat'], 'city_id' => $this->ids['seeb'], 'is_active' => true,
        ]);
    }

    /** @return list<string> */
    private function sentTo(): array
    {
        return Bus::dispatched(SendWhatsAppMessage::class)->pluck('to')->all();
    }

    public function test_a_shop_added_in_the_admin_form_is_announced_in_both_languages(): void
    {
        $category = ShopService::create(['en_name' => 'Saddles', 'ar_name' => 'سروج', 'applies_to' => 'tack']);

        Livewire::test(CreateShop::class)
            ->fillForm([
                'en_name' => 'Tack Shop', 'ar_name' => 'متجر العدة', 'slug' => 'tack-shop', 'type' => 'tack', 'phone' => '91112222',
                'country_id' => $this->ids['oman'], 'region_id' => $this->ids['muscat'], 'city_id' => $this->ids['seeb'], 'is_active' => true,
                'services' => [$category->id],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame([self::ADMIN, self::GROUP], $this->sentTo());
        [$admin, $group] = Bus::dispatched(SendWhatsAppMessage::class)->all();
        [$en, $ar] = explode(BilingualMessage::DIVIDER, $admin->message);

        $this->assertSame('new_shop', $admin->type);
        $this->assertStringContainsString('New on HRS', $en);
        $this->assertStringContainsString('Section: Shops', $en);
        $this->assertStringContainsString('Tack Shop', $en);
        $this->assertStringContainsString('متجر العدة', $ar);
        $this->assertStringContainsString('السيب', $ar);
        $this->assertStringContainsString('/admin/shops/', $en);
        $this->assertStringContainsString(route('shops.show', 'tack-shop'), $group->message);
        $this->assertStringNotContainsString('/admin/', $group->message);
    }

    public function test_every_section_has_its_switch_label_and_message(): void
    {
        foreach (MobileAutoPush::SECTIONS as $section => [$model]) {
            $item = (new $model)->forceFill(['id' => 7]);
            $type = NewPostAlert::typeOf($item);

            $this->assertContains($type, WhatsAppSettings::ALERTS, $section);
            $this->assertContains($type, WhatsAppSettings::GROUP_ALERTS, $section);
            $this->assertNotSame('whatsapp.post_types.'.$type, __('whatsapp.post_types.'.$type, [], 'en'), $section);
            $this->assertNotSame('whatsapp.post_types.'.$type, __('whatsapp.post_types.'.$type, [], 'ar'), $section);

            if (! NewPostAlert::isVisitorPost($item)) {
                $names = $item instanceof Event || $item instanceof CmsPost || $item instanceof Video
                    ? ['title' => ['en' => 'Desert', 'ar' => 'الصحراء']]
                    : ['en_name' => 'Desert', 'ar_name' => 'الصحراء', 'en_title' => 'Desert', 'ar_title' => 'الصحراء'];
                [$en, $ar] = explode(BilingualMessage::DIVIDER, NewPostAlert::message($item->forceFill($names + ['slug' => 'desert'])));

                $this->assertStringContainsString('Desert', $en, $section);
                $this->assertStringContainsString('الصحراء', $ar, $section);
                $this->assertStringContainsString('/admin/', $en, $section);
            }
        }
    }

    public function test_a_hidden_shop_is_announced_when_shown_and_only_once(): void
    {
        $shop = $this->shop(['is_active' => false]);
        $this->assertSame([], $this->sentTo());

        $shop->update(['is_active' => true]);
        $shop->update(['phone' => '93334444']);
        $shop->update(['is_active' => false]);
        $shop->update(['is_active' => true]);

        $this->assertSame([self::ADMIN, self::GROUP], $this->sentTo());
    }

    public function test_an_older_shop_hidden_and_shown_again_is_not_new(): void
    {
        $shop = Shop::withoutEvents(fn () => $this->shop());

        $shop->update(['is_active' => false]);
        $shop->update(['is_active' => true]);

        $this->assertSame([], $this->sentTo());
    }

    public function test_nothing_is_sent_outside_the_admin_panel_or_with_the_switch_off(): void
    {
        Filament::setCurrentPanel(null);
        $this->shop();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->settings(['shop' => false]);
        $this->shop(['slug' => 'second']);

        $this->assertSame([], $this->sentTo());
    }

    public function test_an_approved_visitor_post_goes_to_the_groups_only_and_one_switched_back_on_to_nobody(): void
    {
        $post = fn (string $status) => Farrier::query()->forceCreate(['en_name' => 'Said', 'ar_name' => 'سعيد', 'contact_number' => '91112222', 'status' => $status]);

        $post('cancelled')->update(['status' => 'active']);
        $this->assertSame([], $this->sentTo());

        $post('pending')->update(['status' => 'active']);
        $this->assertSame([self::GROUP], $this->sentTo());

        $post('active');
        $this->assertSame([self::GROUP, self::ADMIN, self::GROUP], $this->sentTo());
    }

    public function test_a_blog_post_published_for_later_waits_for_its_time(): void
    {
        Bus::fake();

        $at = now()->addDay()->startOfMinute();
        $post = CmsPost::create(['title' => ['en' => 'Hoof care', 'ar' => 'العناية بالحافر'], 'slug' => 'hoof-care', 'status' => 'published', 'published_at' => $at]);

        $job = Bus::dispatched(AnnounceLiveContent::class)->sole();
        $this->assertTrue($at->equalTo($job->delay));
        $job->handle();
        $this->assertSame([], $this->sentTo());

        $this->travelTo($at->copy()->addMinute());
        $job->handle();
        $this->assertSame([self::ADMIN, self::GROUP], $this->sentTo());
        $this->assertStringContainsString(route('blog.show', $post->slug), Bus::dispatched(SendWhatsAppMessage::class)->first()->message);
    }
}
