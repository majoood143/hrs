<?php

namespace Tests\Feature;

use App\Enums\WhatsAppState;
use App\Filament\Pages\Maintenance;
use App\Mail\WhatsAppHealthMail;
use App\Models\NotificationLog;
use App\Models\User;
use App\Services\WhatsApp\WhatsAppHealth;
use App\Services\WhatsApp\WhatsAppNotifier;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\Concerns\PreparesStableBookings;
use Tests\TestCase;
use WallaceMartinss\FilamentEvolution\Enums\StatusConnectionEnum;
use WallaceMartinss\FilamentEvolution\Models\WhatsappInstance;
use WallaceMartinss\FilamentEvolution\Services\EvolutionClient;

/**
 * Is WhatsApp (the Evolution API) working? The check, its alerts to the super admins and the card on
 * admin → Maintenance. What the sign-in codes do meanwhile is in Api\V1\PostingTest.
 */
class WhatsAppHealthTest extends TestCase
{
    use PreparesStableBookings;

    private const STATE_URL = 'evo.test/instance/connectionState/*';

    private WhatsappInstance $instance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareStableBookings(['whatsapp.enabled' => true]);

        foreach ([
            '2026_09_26_140451_create_whatsapp_instances_table',
            '2026_09_26_140452_create_whatsapp_messages_table',
            '2026_11_19_000002_create_notifications_table',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        config(['filament-evolution.api.base_url' => 'https://evo.test', 'filament-evolution.api.api_key' => 'test-key']);
        app()->forgetInstance(EvolutionClient::class);

        $this->instance = WhatsappInstance::create(['name' => 'muhra', 'number' => '96890000001', 'status' => 'open']);
        $this->evolution();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** Evolution answers: its state page with this state or status, its home page with the version. */
    private function evolution(string $state = 'open', int $status = 200): void
    {
        $this->fakes([self::STATE_URL => Http::response(
            $status === 200 ? ['instance' => ['instanceName' => 'muhra', 'state' => $state]] : ['status' => $status, 'error' => 'x'],
            $status,
        )]);
    }

    /** @param  array<string, mixed>  $stubs  the first match wins, so a fresh factory each time */
    private function fakes(array $stubs): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($stubs + ['evo.test/' => Http::response(['version' => '2.3.8']), 'evo.test' => Http::response(['version' => '2.3.8'])]);
    }

    private function send(string $status, ?array $response, ?Carbon $at): void
    {
        NotificationLog::query()->forceCreate([
            'channel' => 'whatsapp', 'type' => 'test', 'recipient' => '96891234567', 'status' => $status,
            'error' => $status === 'failed' ? 'WhatsApp error: timed out' : null,
            'response' => $response, 'created_at' => $at ?? now(), 'updated_at' => $at ?? now(),
        ]);
    }

    /** @param  bool|null  $fault  Evolution's fault, or the number's; null = a row from before this was kept */
    private function failedSend(?bool $fault = true, ?Carbon $at = null): void
    {
        $this->send('failed', ['instance' => 'muhra'] + ($fault === null ? [] : ['fault' => $fault]), $at);
    }

    private function sentOk(?Carbon $at = null): void
    {
        $this->send('sent', ['key' => ['id' => 'x']], $at);
    }

    private function state(): string
    {
        return app(WhatsAppHealth::class)->check()['state'];
    }

    // ── The check ────────────────────────────────────────────────────────────

    public function test_an_open_session_is_ok(): void
    {
        $result = app(WhatsAppHealth::class)->check();

        $this->assertSame('ok', $result['state']);
        $this->assertSame('2.3.8', $result['version']);
        $this->assertSame('muhra', $result['instance']);
        $this->assertSame($result, app(WhatsAppHealth::class)->last());
        Http::assertSent(fn (Request $request) => $request->hasHeader('apikey', 'test-key'));
    }

    public function test_off_when_nothing_uses_whatsapp(): void
    {
        $this->seedSiteSettings(['whatsapp.enabled' => false, 'whatsapp.codes' => false]);

        $this->assertSame('off', $this->state());
        Http::assertNothingSent();

        // the codes alone are a use
        $this->seedSiteSettings(['whatsapp.enabled' => false, 'whatsapp.codes' => true]);
        $this->assertSame('ok', $this->state());
    }

    public function test_off_when_evolution_is_not_set_up(): void
    {
        config(['filament-evolution.api.base_url' => null, 'filament-evolution.api.api_key' => null]);
        app()->forgetInstance(EvolutionClient::class);

        $this->assertSame('off', $this->state());
    }

    public function test_no_instance(): void
    {
        $this->evolution(status: 404);
        $this->assertSame('no_instance', $this->state());

        $this->instance->delete();
        $this->assertSame('no_instance', $this->state());
    }

    public function test_unreachable(): void
    {
        $this->fakes([self::STATE_URL => fn () => throw new ConnectionException('timed out')]);
        $this->assertSame('unreachable', $this->state());

        $this->evolution(status: 500);
        $this->assertSame('unreachable', $this->state());

        // something else on Evolution's port
        $this->fakes([self::STATE_URL => Http::response('<html>Welcome to nginx</html>')]);
        $this->assertSame('unreachable', $this->state());
    }

    public function test_a_wrong_key(): void
    {
        foreach ([401, 403] as $status) {
            $this->evolution(status: $status);
            $this->assertSame('bad_key', $this->state());
        }
    }

    public function test_a_closed_session(): void
    {
        foreach (['close', 'connecting'] as $state) {
            $this->evolution($state);
            $this->assertSame('disconnected', $this->state());
        }

        $this->fakes([self::STATE_URL => Http::response(['instance' => ['instanceName' => 'muhra']])]);
        $this->assertSame('disconnected', $this->state());
    }

    public function test_two_failed_sends_in_a_row(): void
    {
        $this->sentOk();
        $this->failedSend();
        $this->assertSame('ok', $this->state(), 'one failed send is not enough');

        $this->failedSend();
        $this->assertSame('sending_fails', $this->state());
        $this->assertTrue(app(WhatsAppHealth::class)->isDown());

        $this->sentOk();
        $this->assertFalse(app(WhatsAppHealth::class)->isDown(), 'a message that went out counts before the next check');
    }

    public function test_a_refused_number_or_an_old_row_does_not_count(): void
    {
        foreach ([false, false, null, null, true] as $fault) {
            $this->failedSend($fault);
        }

        $this->assertSame('ok', $this->state());
    }

    public function test_a_success_after_the_failures_clears_them(): void
    {
        $this->failedSend();
        $this->failedSend();
        $this->sentOk();

        $this->assertSame('ok', $this->state());
    }

    public function test_time_alone_does_not_clear_failed_sends(): void
    {
        $this->failedSend(true, now()->subHours(3));
        $this->failedSend(true, now()->subHours(3));

        $this->assertSame('sending_fails', $this->state());
    }

    public function test_the_saved_status_of_the_instance_is_not_changed(): void
    {
        $this->evolution('close');
        $this->state();

        $this->assertSame(StatusConnectionEnum::OPEN, $this->instance->fresh()->status);
    }

    public function test_an_open_session_the_notifier_cannot_use_is_a_fault(): void
    {
        // saved as closed (a lost webhook): the notifier finds no instance to send from
        $this->instance->update(['status' => 'close']);
        $this->assertSame('no_instance', $this->state());

        // chosen in the settings, it is used whatever its saved status
        $this->seedSiteSettings(['whatsapp.enabled' => true, 'whatsapp.instance_id' => $this->instance->id]);
        $this->assertSame('ok', $this->state());
    }

    public function test_a_slow_version_page_changes_nothing(): void
    {
        $slow = fn () => throw new ConnectionException('timed out');
        $this->fakes([self::STATE_URL => Http::response(['instance' => ['state' => 'open']]), 'evo.test/' => $slow, 'evo.test' => $slow]);

        $result = app(WhatsAppHealth::class)->check();

        $this->assertSame('ok', $result['state']);
        $this->assertNull($result['version']);
    }

    public function test_the_instance_name_is_encoded(): void
    {
        $this->instance->update(['name' => 'my shop']);
        $this->state();

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/instance/connectionState/my%20shop'));
    }

    /** What the notifier writes for this answer to a send. */
    private function sendAnswered(mixed $answer): NotificationLog
    {
        $this->fakes(['evo.test/message/*' => $answer]);

        return app(WhatsAppNotifier::class)->send('91234567', 'Hello', 'test')->fresh();
    }

    /** @param  array<int, mixed>  $message  as Evolution 2.3 words a refused request */
    private function badRequest(array $message): mixed
    {
        return Http::response(['status' => 400, 'error' => 'Bad Request', 'response' => ['message' => $message]], 400);
    }

    public function test_a_failed_send_says_whether_evolution_was_at_fault(): void
    {
        $log = $this->sendAnswered(Http::response(['status' => 500, 'error' => 'Internal Server Error'], 500));
        $this->assertSame(['instance' => 'muhra', 'http_status' => 500, 'fault' => true], $log->response);

        $log = $this->sendAnswered(fn () => throw new ConnectionException('timed out'));
        $this->assertSame(['instance' => 'muhra', 'http_status' => 0, 'fault' => true], $log->response);

        $this->evolution();
        $this->assertSame('sending_fails', $this->state());
    }

    /** Evolution answers 400 both for a dead session and for a number that is not on WhatsApp. */
    public function test_a_dead_session_is_a_fault_and_a_number_without_whatsapp_is_not(): void
    {
        $log = $this->sendAnswered($this->badRequest([['exists' => false, 'jid' => '96891234567@s.whatsapp.net', 'number' => '96891234567']]));
        $this->assertFalse($log->response['fault']);

        $log = $this->sendAnswered($this->badRequest(['Error: Connection Closed']));
        $this->assertTrue($log->response['fault']);
        $this->assertStringContainsString('Connection Closed', $log->error);
    }

    // ── Restart ──────────────────────────────────────────────────────────────

    public function test_restart_uses_post(): void
    {
        $this->fakes(['evo.test/instance/restart/*' => Http::response(['instance' => ['status' => 'connecting']])]);

        $this->assertNull(app(WhatsAppHealth::class)->restart());
        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && str_ends_with($request->url(), '/instance/restart/muhra'));
    }

    public function test_a_restart_evolution_refuses_is_an_error(): void
    {
        $this->fakes(['evo.test/instance/restart/*' => Http::response(['error' => true, 'message' => 'not connected'])]);

        $this->assertSame('not connected', app(WhatsAppHealth::class)->restart());
    }

    public function test_a_restart_that_cannot_connect_is_an_error(): void
    {
        $this->fakes(['evo.test/instance/restart/*' => fn () => throw new ConnectionException('timed out')]);
        $this->assertSame('timed out', app(WhatsAppHealth::class)->restart());

        $this->fakes(['evo.test/instance/restart/*' => Http::response(['status' => 500, 'error' => 'Internal Server Error', 'response' => ['message' => 'x']], 500)]);
        $this->assertSame('Internal Server Error (500)', app(WhatsAppHealth::class)->restart());
    }

    // ── The alerts ───────────────────────────────────────────────────────────

    private function superAdmin(string $email = 'super@example.com', string $locale = 'en'): User
    {
        $user = $this->makeAdminUser($email);
        $user->forceFill(['locale' => $locale])->save();
        $user->assignRole(Role::findOrCreate('super_admin', 'web'));

        return $user;
    }

    private function scheduledCheck(): void
    {
        $this->artisan('whatsapp:check')->assertSuccessful();
    }

    public function test_the_second_bad_check_alerts_the_super_admins_once(): void
    {
        Mail::fake();
        $super = $this->superAdmin();
        $other = $this->makeAdminUser('editor@example.com');
        $this->evolution(status: 500);

        $this->scheduledCheck();
        Mail::assertNothingSent();

        $this->scheduledCheck();
        $this->scheduledCheck();

        Mail::assertSentCount(1);
        Mail::assertSent(WhatsAppHealthMail::class, fn (WhatsAppHealthMail $mail) => $mail->hasTo($super->email) && $mail->state === WhatsAppState::Unreachable);
        $this->assertSame(1, $super->notifications()->count());
        $this->assertSame(0, $other->notifications()->count());
        $this->assertSame(__('admin_whatsapp.health.alert.down_title'), $super->notifications()->first()->data['title']);
    }

    public function test_the_email_says_what_is_wrong_and_what_to_do(): void
    {
        $html = (new WhatsAppHealthMail(WhatsAppState::Disconnected))->render();

        $this->assertStringContainsString('WhatsApp disconnected', $html);
        $this->assertStringContainsString('scan the QR code again', $html);
        $this->assertStringContainsString(Maintenance::getUrl(panel: 'admin'), $html);
    }

    public function test_a_different_fault_does_not_alert_again(): void
    {
        Mail::fake();
        $this->superAdmin();
        $this->evolution(status: 500);
        $this->scheduledCheck();
        $this->scheduledCheck();

        $this->evolution('close');
        $this->scheduledCheck();

        Mail::assertSentCount(1);
    }

    public function test_recovery_is_told_once(): void
    {
        Mail::fake();
        $super = $this->superAdmin();
        $this->evolution(status: 500);
        $this->scheduledCheck();
        $this->scheduledCheck();

        $this->evolution();
        $this->scheduledCheck();
        $this->scheduledCheck();

        Mail::assertSentCount(2);
        Mail::assertSent(WhatsAppHealthMail::class, fn (WhatsAppHealthMail $mail) => $mail->state === WhatsAppState::Ok);
        $this->assertSame(2, $super->notifications()->count());
    }

    public function test_a_single_bad_check_then_ok_says_nothing(): void
    {
        Mail::fake();
        $this->superAdmin();
        $this->evolution(status: 500);
        $this->scheduledCheck();
        $this->evolution();
        $this->scheduledCheck();
        $this->evolution(status: 500);
        $this->scheduledCheck();

        Mail::assertNothingSent();
    }

    public function test_check_now_does_not_count_and_does_not_swallow_the_recovery(): void
    {
        Mail::fake();
        $this->superAdmin();
        $this->evolution(status: 500);
        $this->state();
        $this->state();
        $this->state();
        $this->scheduledCheck();
        Mail::assertNothingSent();

        $this->scheduledCheck();
        $this->evolution();
        $this->state();
        $this->scheduledCheck();
        Mail::assertSentCount(2);
    }

    public function test_failed_sends_recover_only_after_a_real_send(): void
    {
        Mail::fake();
        $this->superAdmin();
        $this->failedSend(at: now()->subMinutes(6));
        $this->failedSend();
        $this->scheduledCheck();
        $this->scheduledCheck();
        Mail::assertSentCount(1);

        Carbon::setTestNow(now()->addHours(2));
        $this->scheduledCheck();
        Mail::assertSentCount(1);

        $this->sentOk();
        $this->scheduledCheck();
        Mail::assertSentCount(2);
    }

    public function test_one_short_interruption_shows_on_the_card_but_alerts_nobody(): void
    {
        Mail::fake();
        $this->superAdmin();
        // one post, two admin numbers, Evolution restarting
        $this->failedSend();
        $this->failedSend();
        $this->scheduledCheck();
        $this->scheduledCheck();
        $this->scheduledCheck();

        Mail::assertNothingSent();
        $this->assertSame('sending_fails', app(WhatsAppHealth::class)->last()['state']);

        // it goes on: another message fails later
        Carbon::setTestNow(now()->addMinutes(20));
        $this->failedSend();
        $this->scheduledCheck();
        $this->scheduledCheck();
        Mail::assertSentCount(1);
    }

    public function test_off_never_alerts(): void
    {
        Mail::fake();
        $this->superAdmin();
        $this->evolution(status: 500);
        $this->scheduledCheck();
        $this->scheduledCheck();

        $this->seedSiteSettings(['whatsapp.enabled' => false, 'whatsapp.codes' => false]);
        Cache::forever(WhatsAppHealth::CACHE_KEY, ['alerted' => true, 'bad_checks' => 2, 'state' => 'unreachable', 'checked_at' => now()->toIso8601String()]);
        $this->scheduledCheck();
        $this->scheduledCheck();

        Mail::assertSentCount(1);
        $this->assertFalse(app(WhatsAppHealth::class)->last()['alerted']);
    }

    public function test_the_bell_arrives_when_email_fails(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP is down'));
        $super = $this->superAdmin();
        $this->evolution(status: 500);

        $this->scheduledCheck();
        $this->scheduledCheck();

        $this->assertSame(1, $super->notifications()->count());
    }

    public function test_nothing_waits_for_a_queue_worker(): void
    {
        Queue::fake();
        Mail::fake();
        $super = $this->superAdmin();
        $this->evolution(status: 500);

        $this->scheduledCheck();
        $this->scheduledCheck();

        Queue::assertNothingPushed();
        Mail::assertNothingQueued();
        $this->assertSame(1, $super->notifications()->count());
    }

    public function test_the_alert_is_in_the_admins_language(): void
    {
        Mail::fake();
        $super = $this->superAdmin(locale: 'ar');
        $this->evolution('close');
        $this->scheduledCheck();
        $this->scheduledCheck();

        $data = $super->notifications()->first()->data;
        $this->assertSame('توقف واتساب عن العمل', $data['title']);
        $this->assertStringContainsString('لمسح رمز QR', $data['body']);
        Mail::assertSent(WhatsAppHealthMail::class, fn (WhatsAppHealthMail $mail) => $mail->locale === 'ar');
        $this->assertSame('en', app()->getLocale());
    }

    public function test_the_check_is_scheduled(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'whatsapp:check'));

        $this->assertSame('*/5 * * * *', $event?->expression);
    }

    // ── The card on admin → Maintenance ──────────────────────────────────────

    private function admin(): void
    {
        Gate::before(fn () => true);
        $this->actingAs(new class(['name' => 'Admin']) extends Authenticatable
        {
            protected $guarded = [];
        });
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function saved(string $state, ?Carbon $at = null): void
    {
        Cache::forever(WhatsAppHealth::CACHE_KEY, [
            'state' => $state, 'checked_at' => ($at ?? now())->toIso8601String(), 'instance' => 'muhra', 'version' => '2.3.8',
            'bad_checks' => 0, 'alerted' => false,
        ]);
    }

    public function test_the_page_opens_without_calling_evolution(): void
    {
        $this->admin();
        $this->saved('ok');

        Livewire::test(Maintenance::class)
            ->assertSuccessful()
            ->assertSee(__('admin_whatsapp.health.states.ok'))
            ->assertSee('2.3.8')
            ->assertSee(__('maintenance.whatsapp.restart'))
            ->assertDontSee(__('maintenance.whatsapp.stale'));

        Http::assertNothingSent();
    }

    public function test_without_a_recent_check_the_card_says_so(): void
    {
        $this->admin();
        Livewire::test(Maintenance::class)->assertSee(__('maintenance.whatsapp.stale'));

        $this->saved('ok', now()->subMinutes(16));
        Livewire::test(Maintenance::class)
            ->assertSee(__('maintenance.whatsapp.stale'))
            ->assertDontSee(__('admin_whatsapp.health.states.ok'));
    }

    public function test_the_card_shows_the_fault_and_the_advice(): void
    {
        $this->admin();
        $this->saved('disconnected');

        Livewire::test(Maintenance::class)
            ->assertSee(__('admin_whatsapp.health.states.disconnected'))
            ->assertSee(__('admin_whatsapp.health.advice.disconnected'))
            ->assertSee(__('maintenance.whatsapp.scan'))
            ->assertDontSee(__('maintenance.whatsapp.restart'));
    }

    public function test_the_card_counts_the_last_day(): void
    {
        $this->admin();
        $this->sentOk(now()->subHours(25));
        $this->sentOk(now()->subHours(2));
        $this->sentOk(now()->subHour());
        $this->failedSend();

        $card = Livewire::test(Maintenance::class)
            ->assertSee(__('maintenance.whatsapp.last_day_value', ['sent' => 2, 'failed' => 1]))
            ->assertSee('timed out')
            ->instance()->whatsAppCard();

        $this->assertSame([2, 1], [$card['sent'], $card['failed']]);
    }

    public function test_check_now_updates_the_card(): void
    {
        $this->admin();

        Livewire::test(Maintenance::class)
            ->call('checkWhatsApp')
            ->assertNotified(__('maintenance.whatsapp.checked_now', ['state' => __('admin_whatsapp.health.states.ok')]))
            ->assertDontSee(__('maintenance.whatsapp.stale'));
    }

    public function test_restart_shows_evolutions_refusal(): void
    {
        $this->admin();
        $this->saved('sending_fails');
        $open = Http::response(['instance' => ['state' => 'open']]);
        $this->fakes([self::STATE_URL => $open, 'evo.test/instance/restart/*' => Http::response(['error' => true, 'message' => 'not connected'])]);

        Livewire::test(Maintenance::class)
            ->call('restartWhatsApp')
            ->assertNotified(Notification::make()->title(__('maintenance.whatsapp.restart_failed'))->body('not connected')->danger());

        $this->fakes([self::STATE_URL => $open, 'evo.test/instance/restart/*' => Http::response(['instance' => ['status' => 'connecting']])]);
        Livewire::test(Maintenance::class)->call('restartWhatsApp')->assertNotified(__('maintenance.whatsapp.restarted'));
    }

    public function test_send_test_checks_again(): void
    {
        $this->admin();
        $this->saved('ok', now()->subHour());
        $this->fakes([
            self::STATE_URL => Http::response(['instance' => ['state' => 'open']]),
            'evo.test/message/*' => Http::response(['key' => ['id' => 'x']], 201),
        ]);

        Livewire::test(Maintenance::class)
            ->callAction('sendWhatsAppTest', ['phone' => '91234567'])
            ->assertNotified(__('admin_whatsapp.notifications.test_sent'))
            ->assertDontSee(__('maintenance.whatsapp.stale'));

        $this->assertSame(1, NotificationLog::where(['type' => 'test', 'status' => 'sent'])->count());
    }

    public function test_the_page_is_refused_without_its_permission(): void
    {
        $this->actingAs($this->makeAdminUser());
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->assertFalse(Maintenance::canAccess());
    }
}
