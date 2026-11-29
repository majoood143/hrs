<?php

namespace Tests\Feature\Auctions;

use App\Enums\PaymentGateway;
use App\Jobs\SendAuctionMessage;
use App\Jobs\SendWhatsAppMessage;
use App\Models\AuctionApplication;
use App\Models\Customer;
use App\Models\NotificationLog;
use App\Services\Auctions\Applications;
use App\Services\Auctions\Bidding;
use App\Services\Auctions\Registration;
use App\Services\Payments\OrderPaymentService;
use App\Services\Sms\SmsManager;
use App\Services\WhatsApp\BilingualMessage;
use App\Services\WhatsApp\WhatsAppNotifier;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\MakesAuctions;
use Tests\Concerns\PreparesStableBookings;
use Tests\TestCase;

/** Auctions on WhatsApp: the bidders' and sellers' messages, and the staff's alerts (WhatsApp + the admin bell). */
class AuctionWhatsAppTest extends TestCase
{
    use MakesAuctions;
    use PreparesStableBookings;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareStableBookings();
        $this->prepareAuctions();
        (require database_path('migrations/2026_11_19_000002_create_notifications_table.php'))->up();
        Storage::fake('public');
        Storage::fake('local');
        $this->travelTo($this->opensAt->copy()->addHour());
        $this->whatsApp();
    }

    public function test_a_bidder_gets_their_message_on_whatsapp_in_english_then_arabic(): void
    {
        $lot = $this->lot(['en_name' => 'Bahar', 'ar_name' => 'بحر']);
        $bidder = $this->bidder(['locale' => 'ar']);
        app(Bidding::class)->place($lot, $bidder, 1_000_000);

        $sent = [];
        $notifier = $this->mock(WhatsAppNotifier::class);
        $notifier->shouldReceive('send')->andReturnUsing(function (string $to, string $message, string $type) use (&$sent) {
            $sent[] = compact('to', 'message', 'type');

            return new NotificationLog;
        });

        (new SendAuctionMessage(SendAuctionMessage::OUTBID, $bidder->id, $lot->id))->handle(app(SmsManager::class), null, $notifier);

        $this->assertCount(1, $sent);
        [$en, $ar] = explode(BilingualMessage::DIVIDER, $sent[0]['message']);
        $this->assertSame(['auction_outbid', $bidder->customer->phone], [$sent[0]['type'], $sent[0]['to']]);
        $this->assertStringContainsString('you were outbid on lot 1 Bahar', $en);
        $this->assertStringContainsString('تمت المزايدة عليك في الحصان 1 بحر', $ar);

        // switched off in General Settings → WhatsApp: SMS and push only
        $this->whatsApp(['whatsapp.alerts' => ['auction_messages' => false]]);
        (new SendAuctionMessage(SendAuctionMessage::OUTBID, $bidder->id, $lot->id))->handle(app(SmsManager::class), null, $notifier);
        $this->assertCount(1, $sent);
    }

    public function test_a_new_seller_application_alerts_the_staff(): void
    {
        Queue::fake();
        $staff = $this->makeAdminUser();
        $staff->givePermissionTo(Permission::findOrCreate('ViewAny:AuctionApplication', 'web'));
        $this->makeAdminUser('other@example.com');
        $seller = Customer::query()->create(['phone' => '96891234567', 'name' => 'Salim']);

        $application = app(Applications::class)->submit($seller, [
            'horse_name' => 'Najm', 'gender' => 'mare', 'sire' => 'Amer (SA)', 'dam' => 'Reem (OM)', 'owner_name' => 'Salim', 'asking_reserve' => '3000',
        ], [UploadedFile::fake()->image('side.jpg')], []);

        Queue::assertPushed(SendWhatsAppMessage::class, function (SendWhatsAppMessage $job) use ($application) {
            [$en, $ar] = explode(BilingualMessage::DIVIDER, $job->message);

            return $job->type === 'auction_application' && $job->to === '96898765432'
                && str_contains($en, 'a seller wants to put a horse in an auction') && str_contains($en, 'Najm') && str_contains($en, 'wa.me/96891234567')
                && str_contains($en, (string) $application->id) && str_contains($ar, 'بائع يريد عرض حصان في مزاد');
        });

        $panel = Queue::pushed(SendQueuedNotifications::class);
        $this->assertSame([$staff->id], $panel->flatMap(fn ($job) => $job->notifiables->pluck('id'))->all());
    }

    public function test_a_bidder_waiting_for_approval_alerts_the_staff_once_nothing_is_left_to_pay(): void
    {
        Queue::fake();
        $this->lot();
        $auction = $this->defaultAuction;
        $customer = fn (string $phone) => Customer::query()->create(['phone' => $phone, 'name' => 'Bidder '.$phone]);
        $alerts = fn () => Queue::pushed(SendWhatsAppMessage::class, fn ($job) => $job->type === 'auction_registration')->count();

        // auto-approve: nothing waits
        $auction->update(['auto_approve' => true]);
        app(Registration::class)->register($auction, $customer('96890000001'));
        $this->assertSame(0, $alerts());

        // no auto-approve, no deposit: waits now
        $auction->update(['auto_approve' => false]);
        $waiting = app(Registration::class)->register($auction, $customer('96890000002'));
        $this->assertSame(1, $alerts());
        app(Registration::class)->register($auction, $waiting->customer); // registering again does not alert again
        $this->assertSame(1, $alerts());

        // with a deposit: only once it is paid
        $auction->update(['deposit_amount' => 50]);
        $bidder = app(Registration::class)->register($auction, $customer('96890000003'));
        $this->assertSame(1, $alerts());
        app(OrderPaymentService::class)->applyPaid($bidder->fresh()->depositOrder, PaymentGateway::Demo, 'D-1');
        $this->assertSame(2, $alerts());
        Queue::assertPushed(SendWhatsAppMessage::class, fn ($job) => $job->type === 'auction_registration' && str_contains($job->message, 'Deposit: paid'));
    }

    public function test_the_staff_alerts_follow_their_switches(): void
    {
        Queue::fake();
        $this->whatsApp(['whatsapp.alerts' => ['auction_application' => false]]);

        app(Applications::class)->submit(Customer::query()->create(['phone' => '96891234567', 'name' => 'Salim']), [
            'horse_name' => 'Najm', 'gender' => 'mare', 'owner_name' => 'Salim',
        ], [UploadedFile::fake()->image('side.jpg')], []);

        Queue::assertNotPushed(SendWhatsAppMessage::class);
        $this->assertSame(1, AuctionApplication::query()->count());
    }

    /** @param  array<string, mixed>  $overrides */
    private function whatsApp(array $overrides = []): void
    {
        $this->seedSiteSettings($overrides + [
            'enabled_gateways' => ['demo'],
            'sms.driver' => 'demo',
            'site_name_en' => 'Muhra',
            'site_name_ar' => 'مهرة',
            'whatsapp.enabled' => true,
            'whatsapp.recipients' => [['name' => 'Office', 'phone' => '9876 5432']],
        ]);
    }
}
