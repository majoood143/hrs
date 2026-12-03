<?php

namespace Tests\Feature;

use App\Events\PublicPostSubmitted;
use App\Filament\Pages\Settings\GeneralSettings;
use App\Jobs\SendWhatsAppMessage;
use App\Models\City;
use App\Models\HorseSalePost;
use App\Models\Jockey;
use App\Models\NotificationLog;
use App\Models\SiteSetting;
use App\Models\Trainer;
use App\Models\TransferPost;
use App\Services\WhatsApp\BilingualMessage;
use App\Services\WhatsApp\NewPostAlert;
use App\Services\WhatsApp\WhatsAppNotifier;
use App\Support\WhatsAppSettings;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Concerns\PreparesOrderSite;
use Tests\TestCase;
use WallaceMartinss\FilamentEvolution\Models\WhatsappInstance;
use WallaceMartinss\FilamentEvolution\Models\WhatsappMessage;
use WallaceMartinss\FilamentEvolution\Services\EvolutionClient;

class WhatsAppAdminAlertsTest extends TestCase
{
    use PreparesOrderSite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareSiteLayout();

        foreach ([
            '2026_09_23_000002_create_notification_logs_table',
            '2026_09_26_140451_create_whatsapp_instances_table',
            '2026_09_26_140452_create_whatsapp_messages_table',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        config([
            'filament-evolution.api.base_url' => 'https://evo.test',
            'filament-evolution.api.api_key' => 'test-key',
        ]);
        app()->forgetInstance(EvolutionClient::class);
    }

    private function alertsOn(array $overrides = []): void
    {
        $this->seedSiteSettings(array_merge([
            'site_name_en' => 'HRS',
            'site_name_ar' => 'اتش ار اس',
            'whatsapp.enabled' => true,
            'whatsapp.recipients' => [
                ['name' => 'Majid', 'phone' => '9123 4567'],
                ['name' => 'Office', 'phone' => '+968 9876 5432'],
                ['name' => 'Same again', 'phone' => '0096891234567'],
            ],
        ], $overrides));
    }

    private function horsePost(): HorseSalePost
    {
        return (new HorseSalePost)->forceFill([
            'id' => 7,
            'en_name' => 'Desert Wind',
            'ar_name' => 'ريح الصحراء',
            'price' => '1500.000',
            'price_negotiable' => true,
            'contact_number' => '9111 2222',
            'status' => 'active',
        ]);
    }

    // ── Which posts send an alert, and to whom ────────────────────────────────

    public function test_a_new_post_queues_one_alert_per_admin_number(): void
    {
        Queue::fake();
        $this->alertsOn();

        PublicPostSubmitted::dispatch($this->horsePost());

        // three rows, but the first and third are the same number
        Queue::assertPushed(SendWhatsAppMessage::class, 2);
        Queue::assertPushed(SendWhatsAppMessage::class, fn (SendWhatsAppMessage $job) => $job->to === '96891234567' && $job->type === 'new_horse_sale_post');
        Queue::assertPushed(SendWhatsAppMessage::class, fn (SendWhatsAppMessage $job) => $job->to === '96898765432');
    }

    public function test_nothing_is_sent_while_the_alerts_are_off(): void
    {
        Queue::fake();
        $this->alertsOn(['whatsapp.enabled' => false]);

        PublicPostSubmitted::dispatch($this->horsePost());

        Queue::assertNothingPushed();
    }

    public function test_a_post_type_can_be_switched_off_on_its_own(): void
    {
        Queue::fake();
        $this->alertsOn(['whatsapp.alerts' => ['horse_sale_post' => false, 'transfer_post' => true]]);

        PublicPostSubmitted::dispatch($this->horsePost());

        Queue::assertNothingPushed();
    }

    public function test_nothing_is_sent_without_admin_numbers(): void
    {
        Queue::fake();
        $this->alertsOn(['whatsapp.recipients' => []]);

        PublicPostSubmitted::dispatch($this->horsePost());

        Queue::assertNothingPushed();
    }

    // ── The message ──────────────────────────────────────────────────────────

    public function test_the_message_is_in_english_then_arabic_with_both_links(): void
    {
        $this->alertsOn();
        app()->setLocale('ar');

        $message = NewPostAlert::message($this->horsePost());
        [$en, $ar] = explode(BilingualMessage::DIVIDER, $message);

        $this->assertStringContainsString('New post on HRS', $en);
        $this->assertStringContainsString('Horses for sale', $en);
        $this->assertStringContainsString('Desert Wind', $en);
        $this->assertStringContainsString('(negotiable)', $en);
        $this->assertStringContainsString('1,500.000', $en);
        $this->assertStringContainsString('wa.me/96891112222', $en);

        $this->assertStringContainsString('إعلان جديد على', $ar);
        $this->assertStringContainsString('خيول للبيع', $ar);
        $this->assertStringContainsString('ريح الصحراء', $ar);

        $this->assertStringContainsString(route('horses-for-sale.show', 7), $en);
        $this->assertStringContainsString(route('horses-for-sale.show', 7), $ar);
        $this->assertStringContainsString('/admin/horse-sale-posts/7', $message);

        // the viewer's language is put back
        $this->assertSame('ar', app()->getLocale());
    }

    public function test_a_post_waiting_for_approval_says_so_and_has_no_public_link_yet(): void
    {
        $this->alertsOn();

        $message = NewPostAlert::message($this->horsePost()->forceFill(['status' => 'pending']));
        [$en, $ar] = explode(BilingualMessage::DIVIDER, $message);

        $this->assertStringContainsString('waiting for your approval', $en);
        $this->assertStringContainsString('Approve it in the admin', $en);
        $this->assertStringContainsString('بانتظار موافقتك', $ar);
        $this->assertStringContainsString('/admin/horse-sale-posts/7', $message);
        $this->assertStringNotContainsString(route('horses-for-sale.show', 7), $message);
    }

    public function test_a_transfer_post_names_its_cities_in_each_language(): void
    {
        $this->alertsOn();

        $post = (new TransferPost)->forceFill([
            'id' => 3, 'type' => 'offer', 'capacity' => 2, 'price' => '40.000',
            'transfer_date' => '2026-10-01', 'contact_number' => '91112222', 'status' => 'active',
        ]);
        $post->setRelation('fromCity', new City(['en_name' => 'Muscat', 'ar_name' => 'مسقط']));
        $post->setRelation('toCity', new City(['en_name' => 'Sohar', 'ar_name' => 'صحار']));

        [$en, $ar] = explode(BilingualMessage::DIVIDER, NewPostAlert::message($post));

        $this->assertStringContainsString('From Muscat to Sohar', $en);
        $this->assertStringContainsString('Offering transport', $en);
        $this->assertStringContainsString('2026-10-01', $en);
        $this->assertStringContainsString('من مسقط إلى صحار', $ar);
        $this->assertStringContainsString(route('transfer-board.show', 3), $en);
    }

    public function test_a_jockey_alert_lists_their_riding_types_in_each_language(): void
    {
        $this->alertsOn();

        $post = (new Jockey)->forceFill([
            'id' => 4, 'en_name' => 'Hamed', 'ar_name' => 'حامد', 'types' => ['flat_racing', 'endurance'],
            'contact_number' => '91112222', 'status' => 'active',
        ]);

        [$en, $ar] = explode(BilingualMessage::DIVIDER, NewPostAlert::message($post));

        $this->assertStringContainsString('Riding types: Flat racing, Endurance', $en);
        $this->assertStringContainsString('أنواع الفروسية: سباقات السرعة، القدرة والتحمل', $ar);
        $this->assertStringContainsString(route('jockeys.show', 4), $en);
    }

    public function test_a_trainer_alert_lists_their_disciplines_in_each_language(): void
    {
        $this->alertsOn();

        $post = (new Trainer)->forceFill([
            'id' => 5, 'en_name' => 'Nasser', 'ar_name' => 'ناصر', 'types' => ['flat_racing', 'endurance'],
            'contact_number' => '91112222', 'status' => 'active',
        ]);

        [$en, $ar] = explode(BilingualMessage::DIVIDER, NewPostAlert::message($post));

        $this->assertStringContainsString('Trainers', $en);
        $this->assertStringContainsString('Disciplines: Flat racing, Endurance', $en);
        $this->assertStringContainsString('التخصصات: سباقات السرعة، القدرة والتحمل', $ar);
        $this->assertStringContainsString(route('trainers.show', 5), $en);
    }

    // ── WhatsApp groups ──────────────────────────────────────────────────────

    private const GROUP = '120363418989202241@g.us';

    private function groupsOn(array $alerts = ['horse_sale_post'], array $overrides = []): void
    {
        $this->alertsOn(array_merge(['whatsapp.groups' => [['name' => 'Horse lovers', 'jid' => self::GROUP, 'alerts' => $alerts]]], $overrides));
    }

    public function test_a_group_gets_the_post_without_the_admin_link(): void
    {
        Queue::fake();
        $this->groupsOn();

        PublicPostSubmitted::dispatch($this->horsePost());

        Queue::assertPushed(SendWhatsAppMessage::class, 3);
        Queue::assertPushed(SendWhatsAppMessage::class, function (SendWhatsAppMessage $job) {
            if ($job->to !== self::GROUP) {
                return false;
            }
            [$en, $ar] = explode(BilingualMessage::DIVIDER, $job->message);

            return $job->type === 'new_horse_sale_post'
                && str_contains($en, 'Desert Wind') && str_contains($ar, 'ريح الصحراء')
                && str_contains($job->message, route('horses-for-sale.show', 7))
                && ! str_contains($job->message, '/admin/');
        });
        // the admins still get theirs with the admin link
        Queue::assertPushed(SendWhatsAppMessage::class, fn (SendWhatsAppMessage $job) => $job->to === '96891234567' && str_contains($job->message, '/admin/horse-sale-posts/7'));
    }

    public function test_a_group_gets_only_the_alerts_it_ticked_and_works_without_admin_numbers(): void
    {
        Queue::fake();
        $this->groupsOn(['tool_sale_post'], ['whatsapp.recipients' => []]);

        PublicPostSubmitted::dispatch($this->horsePost());
        Queue::assertNothingPushed();

        $this->groupsOn(['horse_sale_post'], ['whatsapp.recipients' => []]);
        PublicPostSubmitted::dispatch($this->horsePost());
        Queue::assertPushed(SendWhatsAppMessage::class, 1);
        Queue::assertPushed(SendWhatsAppMessage::class, fn (SendWhatsAppMessage $job) => $job->to === self::GROUP);
    }

    public function test_a_post_waiting_for_approval_is_not_sent_to_groups(): void
    {
        Queue::fake();
        $this->groupsOn();

        PublicPostSubmitted::dispatch($this->horsePost()->forceFill(['status' => 'pending']));

        Queue::assertPushed(SendWhatsAppMessage::class, 2);
        Queue::assertNotPushed(SendWhatsAppMessage::class, fn (SendWhatsAppMessage $job) => $job->to === self::GROUP);
    }

    public function test_only_public_alerts_and_real_group_ids_are_saved(): void
    {
        $this->admin();
        WhatsAppSettings::save([
            'groups' => [
                ['name' => 'Horse lovers', 'jid' => self::GROUP, 'alerts' => ['race_result', 'refund_due', 'stable_registration'], 'language' => 'fr'],
                ['name' => 'Not a group', 'jid' => '96891234567', 'alerts' => ['race_result']],
            ],
        ]);

        SiteSetting::resetMemo();
        $this->assertSame([['name' => 'Horse lovers', 'jid' => self::GROUP, 'alerts' => ['race_result'], 'language' => 'both']], WhatsAppSettings::groupRows());
        $this->assertSame([self::GROUP], WhatsAppSettings::groups('race_result'));
        $this->assertSame([], WhatsAppSettings::groups('refund_due'));
    }

    public function test_a_group_id_reaches_evolution_unchanged(): void
    {
        $this->alertsOn();
        WhatsappInstance::create(['name' => 'online', 'number' => '96890000002', 'status' => 'open']);
        Http::fake(['evo.test/*' => Http::response(['key' => ['id' => 'MSG-G']], 201)]);

        $log = app(WhatsAppNotifier::class)->send(self::GROUP, 'Hello group', 'test');

        Http::assertSent(fn (Request $request) => $request['number'] === self::GROUP && $request['text'] === 'Hello group');
        $this->assertSame('sent', $log->status);
        $this->assertSame(self::GROUP, $log->recipient);
        $this->assertSame(self::GROUP, WhatsappMessage::first()->remote_jid);
    }

    public function test_a_group_gets_only_the_language_it_chose(): void
    {
        $this->alertsOn(['whatsapp.groups' => [
            ['name' => 'Arabic', 'jid' => self::GROUP, 'alerts' => ['race_result'], 'language' => 'ar'],
            ['name' => 'English', 'jid' => '120363000000000002@g.us', 'alerts' => ['race_result'], 'language' => 'en'],
            ['name' => 'Both', 'jid' => '120363000000000003@g.us', 'alerts' => ['race_result']],
        ]]);
        WhatsappInstance::create(['name' => 'online', 'number' => '96890000002', 'status' => 'open']);
        Http::fake(['evo.test/*' => Http::response(['key' => ['id' => 'MSG-G']], 201)]);
        $message = BilingualMessage::make(fn (string $locale) => $locale === 'ar' ? 'مرحبا' : 'Hello');

        foreach ([self::GROUP, '120363000000000002@g.us', '120363000000000003@g.us', '96891234567'] as $to) {
            app(WhatsAppNotifier::class)->send($to, $message, 'test');
        }
        app(WhatsAppNotifier::class)->send(self::GROUP, 'نتائج السباق', 'test');

        $texts = Http::recorded()->map(fn (array $pair) => $pair[0]['text'])->all();
        $this->assertSame(['مرحبا', 'Hello', $message, $message, 'نتائج السباق'], $texts);
    }

    public function test_the_groups_are_read_from_evolution(): void
    {
        $this->alertsOn();
        WhatsappInstance::create(['name' => 'online', 'number' => '96890000002', 'status' => 'open']);
        Http::fake(['evo.test/group/fetchAllGroups/online*' => Http::response([
            ['id' => self::GROUP, 'subject' => 'Horse lovers'],
            ['id' => 'not-a-group', 'subject' => 'Junk'],
        ])]);

        $this->assertSame([self::GROUP => 'Horse lovers'], app(WhatsAppNotifier::class)->fetchGroups());
        Http::assertSent(fn (Request $request) => $request['getParticipants'] === 'false' && $request->header('apikey') === ['test-key']);
    }

    // ── Sending through Evolution API ────────────────────────────────────────

    public function test_it_sends_through_the_chosen_instance_without_the_plugins_brazilian_prefix(): void
    {
        $this->alertsOn();
        WhatsappInstance::create(['name' => 'first-open', 'number' => '96890000001', 'status' => 'open']);
        $chosen = WhatsappInstance::create(['name' => 'hrs-alerts', 'number' => '96890000002', 'status' => 'open']);
        $this->alertsOn(['whatsapp.instance_id' => $chosen->id]);

        Http::fake(['evo.test/*' => Http::response(['key' => ['id' => 'MSG-1']], 201)]);

        $log = app(WhatsAppNotifier::class)->send('9123 4567', 'Hello', 'test');

        Http::assertSent(fn (Request $request) => $request->url() === 'https://evo.test/message/sendText/hrs-alerts'
            && $request->header('apikey') === ['test-key']
            // an 11-digit Omani number: the plugin's own formatter would have made it 5596891234567
            && $request['number'] === '96891234567'
            && $request['text'] === 'Hello');

        $this->assertSame('sent', $log->status);
        $this->assertSame('whatsapp', $log->channel);
        $this->assertSame('MSG-1', $log->provider_reference);
    }

    public function test_a_sent_text_is_kept_in_the_whatsapp_messages_page(): void
    {
        $this->alertsOn();
        $instance = WhatsappInstance::create(['name' => 'online', 'number' => '96890000002', 'status' => 'open']);
        Http::fake(['evo.test/*' => Http::response(['key' => ['id' => 'MSG-9', 'remoteJid' => '96891234567@s.whatsapp.net']], 201)]);

        app(WhatsAppNotifier::class)->send('9123 4567', 'Hello', 'test');
        app(WhatsAppNotifier::class)->send('9123 4567', 'Your code is 123456', 'verification_code', sensitive: true);

        $messages = WhatsappMessage::orderBy('created_at')->get();
        $this->assertCount(2, $messages);
        $this->assertSame($instance->id, $messages[0]->instance_id);
        $this->assertSame('MSG-9', $messages[0]->message_id);
        $this->assertSame('96891234567', $messages[0]->phone);
        $this->assertSame('outgoing', $messages[0]->direction->value);
        $this->assertSame('Hello', $messages[0]->content['text']);
        // a one-time code stays out of the admin, like in notification_logs
        $this->assertNull($messages[1]->content['text']);
        $this->assertNull($messages[1]->raw_payload);
    }

    public function test_a_failed_send_is_not_kept_as_a_message(): void
    {
        $this->alertsOn();
        WhatsappInstance::create(['name' => 'online', 'number' => '96890000002', 'status' => 'open']);
        Http::fake(['evo.test/*' => Http::response(['message' => 'instance not connected'], 400)]);

        app(WhatsAppNotifier::class)->send('91234567', 'Hi', 'test');

        $this->assertSame(0, WhatsappMessage::count());
    }

    public function test_the_webhook_command_sets_the_url_events_and_secret_header(): void
    {
        WhatsappInstance::create(['name' => 'hrs-alerts', 'number' => '96890000002', 'status' => 'open']);
        config([
            'filament-evolution.webhook.url' => 'https://hrs.test/api/webhooks/evolution',
            'filament-evolution.webhook.secret' => 's3cret',
        ]);
        Http::fake(['evo.test/*' => Http::response(['id' => 'x'], 201)]);

        $this->artisan('whatsapp:webhook')->assertSuccessful();

        Http::assertSent(fn (Request $request) => $request->url() === 'https://evo.test/webhook/set/hrs-alerts'
            && $request->header('apikey') === ['test-key']
            && $request['webhook']['enabled'] === true
            && $request['webhook']['url'] === 'https://hrs.test/api/webhooks/evolution'
            && $request['webhook']['headers'] === ['X-Webhook-Secret' => 's3cret']
            && in_array('MESSAGES_UPSERT', $request['webhook']['events'], true));
    }

    public function test_the_webhook_command_reports_an_api_error(): void
    {
        config(['filament-evolution.webhook.url' => 'https://hrs.test/api/webhooks/evolution']);
        Http::fake(['evo.test/*' => Http::response(['response' => ['message' => ['Instance not found']]], 404)]);

        $this->artisan('whatsapp:webhook', ['instance' => 'missing'])->assertFailed();
    }

    public function test_without_a_chosen_instance_the_first_connected_one_is_used(): void
    {
        $this->alertsOn();
        WhatsappInstance::create(['name' => 'offline', 'number' => '96890000001', 'status' => 'close']);
        WhatsappInstance::create(['name' => 'online', 'number' => '96890000002', 'status' => 'open']);
        Http::fake(['evo.test/*' => Http::response(['key' => ['id' => 'x']], 201)]);

        app(WhatsAppNotifier::class)->send('91234567', 'Hi', 'test');

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/message/sendText/online'));
    }

    public function test_an_api_error_is_logged_not_thrown(): void
    {
        $this->alertsOn();
        WhatsappInstance::create(['name' => 'online', 'number' => '96890000002', 'status' => 'open']);
        Http::fake(['evo.test/*' => Http::response(['message' => 'instance not connected'], 400)]);

        $log = app(WhatsAppNotifier::class)->send('91234567', 'Hi', 'new_farrier');

        $this->assertSame('failed', $log->status);
        $this->assertStringContainsString('instance not connected', $log->error);
        $this->assertSame(1, NotificationLog::where('channel', 'whatsapp')->count());
    }

    public function test_nothing_is_called_when_the_api_or_an_instance_is_missing(): void
    {
        $this->alertsOn();
        Http::fake();

        $noInstance = app(WhatsAppNotifier::class)->send('91234567', 'Hi', 'test');

        config(['filament-evolution.api.base_url' => '']);
        app()->forgetInstance(EvolutionClient::class);
        WhatsappInstance::create(['name' => 'online', 'number' => '96890000002', 'status' => 'open']);
        $noApi = app(WhatsAppNotifier::class)->send('91234567', 'Hi', 'test');

        Http::assertNothingSent();
        $this->assertSame('failed', $noInstance->status);
        $this->assertStringContainsString('No WhatsApp instance', $noInstance->error);
        $this->assertStringContainsString('EVOLUTION_URL', $noApi->error);
    }

    public function test_the_queued_job_sends_and_logs(): void
    {
        $this->alertsOn();
        WhatsappInstance::create(['name' => 'online', 'number' => '96890000002', 'status' => 'open']);
        Http::fake(['evo.test/*' => Http::response(['key' => ['id' => 'x']], 201)]);

        PublicPostSubmitted::dispatch($this->horsePost());

        // the test queue driver is sync: both admin numbers were messaged
        Http::assertSentCount(2);
        $this->assertSame(2, NotificationLog::where(['channel' => 'whatsapp', 'type' => 'new_horse_sale_post', 'status' => 'sent'])->count());
    }

    // ── General Settings → WhatsApp ──────────────────────────────────────────

    private function admin(): void
    {
        Gate::before(fn () => true);
        $this->actingAs(new class(['name' => 'Admin']) extends Authenticatable
        {
            protected $guarded = [];
        });
        Filament::setCurrentPanel(Filament::getPanel('admin'));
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
    }

    public function test_the_settings_page_shows_the_whatsapp_tab_with_every_post_type_on(): void
    {
        $this->admin();
        $instance = WhatsappInstance::create(['name' => 'hrs-alerts', 'number' => '96890000002', 'status' => 'open']);

        Livewire::test(GeneralSettings::class)
            ->assertSuccessful()
            ->assertSee(__('admin_whatsapp.sections.alerts'))
            ->assertSee('hrs-alerts')
            ->assertSee(__('admin_whatsapp.sections.codes'))
            ->assertFormSet([
                'whatsapp.enabled' => false,
                'whatsapp.codes' => 1,
                'whatsapp.alerts.horse_sale_post' => true,
                'whatsapp.alerts.farrier' => true,
            ]);
    }

    public function test_saving_stores_the_numbers_and_switches(): void
    {
        $this->admin();
        $instance = WhatsappInstance::create(['name' => 'hrs-alerts', 'number' => '96890000002', 'status' => 'open']);

        Livewire::test(GeneralSettings::class)
            ->fillForm([
                'site_name_ar' => 'اتش ار اس',
                'whatsapp.enabled' => true,
                'whatsapp.instance_id' => $instance->id,
                'whatsapp.recipients' => [['name' => 'Majid', 'phone' => '9123 4567']],
                'whatsapp.alerts.tool_sale_post' => false,
                'whatsapp.groups' => [['name' => 'Horse lovers', 'jid' => self::GROUP, 'alerts' => ['race_result']]],
                'whatsapp.codes' => 0,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        SiteSetting::resetMemo();
        $this->assertFalse(WhatsAppSettings::codesEnabled());
        $this->assertTrue(WhatsAppSettings::enabled());
        $this->assertSame($instance->id, WhatsAppSettings::instanceId());
        $this->assertSame(['96891234567'], WhatsAppSettings::recipients());
        $this->assertFalse(WhatsAppSettings::alertEnabled('tool_sale_post'));
        $this->assertTrue(WhatsAppSettings::alertEnabled('horse_sale_post'));
        $this->assertSame([self::GROUP], WhatsAppSettings::groups('race_result'));
    }

    public function test_a_number_that_is_too_short_is_refused(): void
    {
        $this->admin();

        Livewire::test(GeneralSettings::class)
            ->fillForm(['site_name_ar' => 'اتش ار اس', 'whatsapp.recipients' => [['name' => 'x', 'phone' => '123']]])
            ->call('save')
            ->assertHasFormErrors()
            ->assertHasNoFormErrors(['site_name_ar']);

        $this->assertNull(SiteSetting::query()->where('key', 'whatsapp.recipients')->value('value'));
    }

    public function test_the_test_button_sends_a_text_and_logs_it(): void
    {
        $this->admin();
        WhatsappInstance::create(['name' => 'hrs-alerts', 'number' => '96890000002', 'status' => 'open']);
        Http::fake(['evo.test/*' => Http::response(['key' => ['id' => 'x']], 201)]);

        Livewire::test(GeneralSettings::class)
            ->callAction(TestAction::make('sendWhatsAppTest')->schemaComponent('whatsappTestActions'), ['phone' => '91234567'])
            ->assertNotified(__('admin_whatsapp.notifications.test_sent'));

        Http::assertSent(fn (Request $request) => $request['number'] === '96891234567');
        $this->assertSame(1, NotificationLog::where(['channel' => 'whatsapp', 'type' => 'test', 'status' => 'sent'])->count());
    }
}
