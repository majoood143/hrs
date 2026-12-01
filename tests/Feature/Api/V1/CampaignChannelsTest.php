<?php

namespace Tests\Feature\Api\V1;

use App\Filament\Resources\PushCampaignResource\Pages\CreatePushCampaign;
use App\Jobs\SendCampaignMessage;
use App\Jobs\SendPushCampaign;
use App\Mail\CampaignMail;
use App\Models\Customer;
use App\Models\MobileDevice;
use App\Models\NotificationLog;
use App\Models\PushCampaign;
use App\Services\Push\ExpoPush;
use App\Services\WhatsApp\BilingualMessage;
use Filament\Facades\Filament;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Concerns\PreparesStableBookings;
use Tests\TestCase;

/**
 * A campaign sent by WhatsApp / SMS / email beside push: only customers who allow offers, only those
 * push cannot reach, and each person on the first channel that works.
 */
class CampaignChannelsTest extends TestCase
{
    use PreparesStableBookings;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareStableBookings(['sms.driver' => 'demo']);

        foreach ([
            '2026_09_11_145142_create_personal_access_tokens_table',
            '2026_11_04_000002_create_push_campaigns_tables',
            '2026_11_07_000002_add_source_to_push_campaigns',
            '2026_11_12_000001_add_controls_to_push_campaigns',
            '2026_12_01_000002_add_delivery_channels_to_push_campaigns',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        Http::fake(['exp.host/*' => fn (Request $request) => Http::response(['data' => array_map(fn () => ['status' => 'ok'], $request->data())])]);
    }

    private function customer(string $phone, bool $optIn = true, array $attributes = []): Customer
    {
        return Customer::create($attributes + ['phone' => $phone, 'marketing_opt_in' => $optIn]);
    }

    private function signIn(Customer $customer): MobileDevice
    {
        return MobileDevice::create([
            'expo_token' => "ExponentPushToken[{$customer->phone}]",
            'platform' => 'ios', 'app_version' => '1.3.0', 'locale' => 'en', 'last_seen_at' => now(),
            'customer_id' => $customer->id,
            'customer_token_id' => DB::table('personal_access_tokens')->insertGetId([
                'tokenable_type' => 'customer', 'tokenable_id' => $customer->id, 'name' => 'app', 'token' => bin2hex(random_bytes(16)), 'abilities' => '["*"]',
            ]),
        ]);
    }

    private function campaign(array $attributes = []): PushCampaign
    {
        return PushCampaign::create($attributes + ['en_title' => 'Open day', 'ar_title' => 'يوم مفتوح', 'en_body' => 'Come Friday', 'ar_body' => 'تعالوا الجمعة', 'scheduled_at' => now()->subMinute()]);
    }

    public function test_messages_go_only_to_consenting_customers_push_cannot_reach(): void
    {
        Queue::fake([SendCampaignMessage::class]);
        $inApp = $this->customer('96890000001');
        $device = $this->signIn($inApp);
        $noApp = $this->customer('96890000002');
        $this->customer('96890000003', optIn: false);

        $campaign = $this->campaign(['delivery_channels' => ['push', 'whatsapp', 'sms']]);
        (new SendPushCampaign($campaign->id))->handle(app(ExpoPush::class));

        $this->assertSame([$device->id], $campaign->deliveries()->pluck('mobile_device_id')->all());
        Queue::assertPushed(SendCampaignMessage::class, 1);
        Queue::assertPushed(SendCampaignMessage::class, fn (SendCampaignMessage $job) => $job->customerId === $noApp->id);
    }

    public function test_without_push_every_consenting_customer_gets_a_message_and_no_phone_a_push(): void
    {
        $inApp = $this->customer('96890000001');
        $this->signIn($inApp);
        $other = $this->customer('96890000002');

        $campaign = $this->campaign(['delivery_channels' => ['sms']]);

        $this->assertCount(0, $campaign->devices());
        $this->assertEqualsCanonicalizing([$inApp->id, $other->id], $campaign->messageCustomers()->pluck('id')->all());
        $this->assertSame(0, $this->campaign(['delivery_channels' => ['sms'], 'audience' => 'owners'])->messageCustomers()->count());
    }

    public function test_whatsapp_off_falls_back_to_sms_once(): void
    {
        $customer = $this->customer('96890000002', attributes: ['email' => 'c@example.com']);
        $campaign = $this->campaign(['delivery_channels' => ['whatsapp', 'sms', 'email'], 'action_type' => 'url', 'action_url' => 'https://example.com/open-day']);
        Mail::fake();

        app()->call([new SendCampaignMessage($campaign->id, $customer->id), 'handle']);

        $logs = NotificationLog::query()->where('type', $campaign->logType())->get();
        $this->assertSame(['sms'], $logs->pluck('channel')->all());
        $this->assertSame("Open day\nCome Friday\nhttps://example.com/open-day", $logs->first()->message);
        Mail::assertNothingSent();
    }

    public function test_email_in_the_customers_language(): void
    {
        $customer = $this->customer('96890000002', attributes: ['email' => 'c@example.com', 'locale' => 'ar']);
        $campaign = $this->campaign(['delivery_channels' => ['email']]);
        Mail::fake();

        app()->call([new SendCampaignMessage($campaign->id, $customer->id), 'handle']);

        Mail::assertSent(CampaignMail::class, fn (CampaignMail $mail) => $mail->hasTo('c@example.com') && $mail->locale === 'ar');
        $this->assertSame('sent', NotificationLog::query()->where('type', $campaign->logType())->value('status'));
    }

    public function test_whatsapp_text_is_english_then_arabic(): void
    {
        $campaign = $this->campaign();

        [$en, $ar] = explode(BilingualMessage::DIVIDER, BilingualMessage::make(fn () => SendCampaignMessage::text($campaign, bold: true)));

        $this->assertSame("*Open day*\nCome Friday", trim($en));
        $this->assertSame("*يوم مفتوح*\nتعالوا الجمعة", trim($ar));
    }

    public function test_send_a_test_goes_on_every_chosen_channel_outside_the_counts(): void
    {
        Gate::before(fn () => true);
        $this->actingAs($admin = $this->makeAdminUser());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Mail::fake();

        Livewire::test(CreatePushCampaign::class)
            ->fillForm(['en_title' => 'Open day', 'ar_title' => 'يوم مفتوح', 'delivery_channels' => ['whatsapp', 'sms', 'email']])
            ->callAction('send_test', ['test_phone' => '9222 3333'])
            // one popup per channel (Filament's assertNotified reads them once: the logs below show the other two)
            ->assertNotified(__('admin_mobile_app.campaigns.test_channel_failed', ['channel' => 'WhatsApp']));

        // no customer with that number: the email goes to the admin; nothing is counted for a campaign
        Mail::assertSent(CampaignMail::class, fn (CampaignMail $mail) => $mail->hasTo($admin->email));
        $this->assertSame(['email', 'sms'], NotificationLog::query()->where('type', 'campaign_test')->orderBy('channel')->pluck('channel')->all());
        $this->assertSame('96892223333', NotificationLog::query()->where('channel', 'sms')->value('recipient'));
        Http::assertNothingSent();
    }
}
